<?php
/**
 * Imports active members («Aktivmitglied») from a CSV file.
 *
 * Expected columns (header row, UTF-8, comma separated):
 *   Nr., Nachname, Vorname, Geburtstag (dd.mm.yyyy), Straße, PLZ, Ort, E-Mail, E-Mail Eltern
 *
 * Each row becomes a natural person with a membership in the group «Aktivmitglied» for the
 * season of the reference day. The data is written through the same importer as the Admidio
 * import (validation, duplicate detection by name and birth date), so the import can be
 * repeated. The file never leaves this machine.
 *
 * Usage:
 *   php bin/import_csv.php <file.csv> [--dry-run] [--date=YYYY-MM-DD]
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Clubhuesli\Dao\Database;
use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Import\AdmidioImporter;
use Clubhuesli\Import\ChilisGroups;

const GROUP = 'Aktivmitglied';

$file   = null;
$dryRun = false;
$date   = 'today';
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--dry-run') {
        $dryRun = true;
    } elseif (preg_match('/^--date=(.+)$/', $argument, $matches) === 1) {
        $date = $matches[1];
    } elseif (!str_starts_with($argument, '--') && $file === null) {
        $file = $argument;
    } else {
        fwrite(STDERR, "Unbekannte Option: {$argument}\n");
        exit(2);
    }
}
if ($file === null || !is_readable($file)) {
    fwrite(STDERR, "Usage: php bin/import_csv.php <file.csv> [--dry-run] [--date=YYYY-MM-DD]\n");
    exit(2);
}

$today = new DateTimeImmutable($date);
$year  = (int) $today->format('Y') - ((int) $today->format('n') < 5 ? 1 : 0);
$season = [
    'name'  => sprintf('%d/%02d', $year, ($year + 1) % 100),
    'start' => sprintf('%d-05-01', $year),
    'end'   => sprintf('%d-04-30', $year + 1),
];

$handle = fopen($file, 'rb');
$header = fgetcsv($handle, 0, ',', '"', '');
if ($header === false) {
    fwrite(STDERR, "Die Datei ist leer.\n");
    exit(1);
}
$header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]); // BOM
$columns   = array_flip($header);
foreach (['Nachname', 'Vorname'] as $required) {
    if (!isset($columns[$required])) {
        fwrite(STDERR, "Spalte «{$required}» fehlt.\n");
        exit(1);
    }
}

$value = static function (array $row, string $name) use ($columns): ?string {
    $text = isset($columns[$name]) ? trim((string) ($row[$columns[$name]] ?? '')) : '';

    return $text === '' ? null : $text;
};

$persons = [];
$skipped = [];
$line    = 1;
while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
    $line++;
    if ($row === [null] || $row === []) {
        continue;
    }
    $first = $value($row, 'Vorname');
    $last  = $value($row, 'Nachname');
    if ($first === null || $last === null) {
        $skipped[] = ['id' => $line, 'name' => trim("{$first} {$last}") ?: "Zeile {$line}", 'reason' => 'Vor- oder Nachname fehlt'];
        continue;
    }

    $warnings = [];
    $notes    = [];

    $birth = null;
    if (($text = $value($row, 'Geburtstag')) !== null) {
        $parsed = DateTimeImmutable::createFromFormat('!d.m.Y', $text);
        if ($parsed !== false && $parsed->format('d.m.Y') === $text) {
            $birth = $parsed->format('Y-m-d');
        } else {
            $warnings[] = "Geburtstag «{$text}» ungültig: nicht übernommen";
        }
    }

    $street = $value($row, 'Straße');
    $zip    = $value($row, 'PLZ');
    $city   = $value($row, 'Ort');
    $house  = null;
    if ($street !== null && $zip !== null && $city !== null) {
        if (preg_match('/^(.*?)\s+(\d+\s*[a-zA-Z]?(?:\s*[-\/]\s*\d+\s*[a-zA-Z]?)?)$/u', $street, $m) === 1) {
            $street = trim($m[1]);
            $house  = preg_replace('/\s+/', '', $m[2]);
        }
    } elseif ($street !== null || $zip !== null || $city !== null) {
        $notes[]    = 'Adresse: ' . implode(', ', array_filter([$street, trim(($zip ?? '') . ' ' . ($city ?? ''))]));
        $warnings[] = 'Adresse unvollständig: in die Notiz übernommen';
        $street     = $zip = $city = null;
    }

    $email  = $value($row, 'E-Mail');
    $parent = $value($row, 'E-Mail Eltern');
    if ($parent !== null && $parent !== $email) {
        $notes[] = 'E-Mail Eltern: ' . $parent;
        $email ??= $parent;
    }

    $persons[] = [
        'userId'      => $line,
        'displayName' => "{$first} {$last}",
        'active'      => true,
        'payload'     => [
            'personType'  => 'NATURAL',
            'personNumber' => $value($row, 'Nr.'),
            'firstName'   => $first,
            'lastName'    => $last,
            'birthDate'   => $birth,
            'teamMember'  => false,
            'email'       => $email,
            'phone'       => null,
            'street'      => $street,
            'houseNumber' => $house,
            'zip'         => $zip,
            'city'        => $city,
            'country'     => 'CH',
            'note'        => $notes === [] ? null : implode("\n", $notes),
        ],
        'guardian'    => null,
        'warnings'    => $warnings,
        'memberships' => [[
            'season'      => $season['name'],
            'group'       => GROUP,
            'groupType'   => ChilisGroups::groups()[GROUP],
            'role'        => 'MEMBER',
            'function'    => null,
            'shirtNumber' => null,
            'exitDate'    => null,
        ]],
    ];
}
fclose($handle);

$links = [];
foreach (ChilisGroups::HIERARCHY as $parent => $children) {
    foreach ($children as $child) {
        $links[] = [$parent, $child];
    }
}
$plan = [
    'seasons'        => [$season],
    'currentSeason'  => $season['name'],
    'groups'         => ChilisGroups::groups(),
    'inactiveGroups' => [],
    'links'          => $links,
    'persons'        => $persons,
    'skipped'        => $skipped,
    'unmapped'       => [],
];

$connection = Database::connection();
$connection->beginTransaction();
try {
    $result = (new AdmidioImporter(new PersonDao(), new SeasonDao(), new GroupDao(), new MembershipDao()))->import($plan);
    $dryRun ? $connection->rollBack() : $connection->commit();
} catch (Throwable $exception) {
    if ($connection->inTransaction()) {
        $connection->rollBack();
    }
    fwrite(STDERR, 'Import abgebrochen, nichts wurde gespeichert: ' . $exception->getMessage() . "\n");
    exit(1);
}

echo 'Zeilen: ' . count($persons) . ", Saison {$season['name']}, Gruppe " . GROUP . "\n";
echo 'Ergebnis' . ($dryRun ? ' (Probelauf, nichts gespeichert)' : '') . ":\n";
foreach ($result['counts'] as $name => $count) {
    echo "  {$name}: {$count}\n";
}
foreach (['failures' => 'Nicht importiert', 'warnings' => 'Hinweise'] as $key => $title) {
    if ($result[$key] !== []) {
        echo "\n{$title}:\n";
        foreach ($result[$key] as $text) {
            echo "  - {$text}\n";
        }
    }
}
exit($result['failures'] === [] ? 0 : 3);
