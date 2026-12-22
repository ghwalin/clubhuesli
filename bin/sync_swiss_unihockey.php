<?php
/**
 * Compares the player export of the swiss unihockey portal with the database.
 *
 * Expected columns (CSV, separator `;`): Lizenznr.;Anrede;Nachname;Vorname;Geburtsdatum;Lizenz;E-Mail;
 * Erziehungsberechtigte;Strasse;Adresszusatz;PLZ;Ort;Land;Stammdatenvalidierung
 * «Erziehungsberechtigte» holds «Name (E-Mail)».
 *
 * For every player the differences and the proposed changes are shown (create missing persons, correct
 * address, e-mail, licence number, link guardians). EVERY single change (a field, the address as a whole,
 * each guardian) is confirmed with ja/nein before it is written. Nothing is ever deleted; empty values of
 * the export never overwrite data.
 *
 * Usage:
 *   php bin/sync_swiss_unihockey.php <export.csv> [--dry-run] [--yes] [--verbose]
 *
 *   --dry-run  show the proposals only, write nothing
 *   --yes      accept every proposal without asking
 *   --verbose  also list players without differences
 *
 * Answers: j = ja, n = nein, a = ja für alle weiteren Änderungen, s = Rest dieser Person überspringen,
 * q = abbrechen.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Clubhuesli\Dao\Database;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Import\SwissUnihockeyReconciler as Reconciler;
use Clubhuesli\Model\License;

$file    = null;
$dryRun  = false;
$yes     = false;
$verbose = false;
foreach (array_slice($argv, 1) as $argument) {
    match (true) {
        $argument === '--dry-run' => $dryRun = true,
        $argument === '--yes'     => $yes = true,
        $argument === '--verbose' => $verbose = true,
        !str_starts_with($argument, '--') && $file === null => $file = $argument,
        default => (function () use ($argument): never {
            fwrite(STDERR, "Unbekannte Option: {$argument}\n");
            exit(2);
        })(),
    };
}
if ($file === null || !is_readable($file)) {
    fwrite(STDERR, "Usage: php bin/sync_swiss_unihockey.php <export.csv> [--dry-run] [--yes] [--verbose]\n");
    exit(2);
}

try {
    $rows = Reconciler::readFile($file);
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}

/**
 * Formats a value for the display.
 *
 * @param string $field Field name.
 * @param mixed  $value Value.
 *
 * @return string Text.
 */
$show = static function (string $field, mixed $value): string {
    if ($value === null || $value === '') {
        return '(leer)';
    }
    if ($field === 'license') {
        return License::from((string) $value)->label();
    }

    return str_replace("\n", ' / ', (string) $value);
};

$reconciler = new Reconciler(new PersonDao());
$counts     = ['rows' => count($rows), 'same' => 0, 'applied' => 0, 'skipped' => 0, 'errors' => 0, 'created' => 0, 'changes' => 0, 'declined' => 0];
$all        = $yes;
$quit       = false;

/**
 * Asks about one change.
 *
 * @param bool $all  Set to true when the answer «a» is given.
 * @param bool $skip Set to true when the answer «s» is given (rest of this person).
 * @param bool $quit Set to true when the answer «q» is given.
 *
 * @return bool True when the change is accepted.
 */
$ask = static function (bool &$all, bool &$skip, bool &$quit): bool {
    if ($all) {
        return true;
    }
    while (true) {
        echo '      Übernehmen? [j]a / [n]ein / [a] ja für alle weiteren / [s] Rest dieser Person überspringen / [q]uit: ';
        $input  = fgets(STDIN);
        $answer = $input === false ? 'q' : strtolower(trim($input));
        switch ($answer) {
            case 'j':
            case 'ja':
                return true;
            case 'n':
            case 'nein':
                return false;
            case 'a':
                $all = true;

                return true;
            case 's':
                $skip = true;

                return false;
            case 'q':
                $quit = true;

                return false;
        }
    }
};

foreach ($rows as $row) {
    $plan = $reconciler->plan($row);
    if ($plan['empty'] && $plan['warnings'] === [] && $plan['errors'] === []) {
        $counts['same']++;
        if ($verbose) {
            echo "= {$plan['label']}: keine Abweichung\n";
        }
        continue;
    }

    echo "\n" . ($plan['create'] ? '+ NEU ' : '~ ') . "{$plan['label']} (Zeile {$plan['line']})\n";
    foreach ($plan['notes'] as $note) {
        echo "    Hinweis: {$note}\n";
    }
    foreach ($plan['warnings'] as $warning) {
        echo "    Warnung: {$warning}\n";
    }
    foreach ($plan['errors'] as $error) {
        echo "    FEHLER: {$error}\n";
    }
    if ($plan['errors'] !== []) {
        $counts['errors']++;
        continue;
    }

    // One unit per confirmation: the new person as a whole, the address as a whole, every other field, every guardian.
    $units   = [];
    $lines   = [];
    $addressFields = ['address', 'zip', 'city', 'country'];
    foreach ($plan['changes'] as $change) {
        $label = Reconciler::label($change['field']);
        $line  = $plan['create']
            ? sprintf("%-13s %s", $label . ':', $show($change['field'], $change['to']))
            : sprintf("%-13s %s  →  %s", $label . ':', $show($change['field'], $change['from']), $show($change['field'], $change['to']));
        if ($plan['create']) {
            $lines[] = $line;
        } elseif (in_array($change['field'], $addressFields, true)) {
            $units['address']['lines'][]  = $line;
            $units['address']['fields'][] = $change['field'];
        } else {
            $units[$change['field']] = ['lines' => [$line], 'fields' => [$change['field']]];
        }
    }
    if ($plan['create']) {
        $units = ['person' => ['lines' => $lines, 'fields' => array_keys($plan['fields']), 'title' => 'Person NEU anlegen']];
    }
    foreach ($plan['guardians'] as $index => $guardian) {
        $text = match ($guardian['action']) {
            'create' => "Erziehungsberechtigte/r NEU anlegen und verknüpfen: {$guardian['name']} <{$guardian['email']}>",
            'link'   => "Erziehungsberechtigte/r verknüpfen: {$guardian['name']}"
                . ($guardian['email'] !== null && $guardian['from'] === null ? " (E-Mail setzen: {$guardian['email']})" : ''),
            'email'  => "Erziehungsberechtigte/r {$guardian['name']}: E-Mail {$show('email', $guardian['from'])} → {$guardian['email']}",
        };
        $units['guardian' . $index] = ['lines' => [$text], 'fields' => [], 'guardian' => $index];
    }
    if ($units === []) {
        continue;
    }

    $acceptedFields    = [];
    $acceptedGuardians = [];
    $skip              = false;
    $accepted          = 0;
    $declined          = 0;
    foreach ($units as $unit) {
        if (isset($unit['title'])) {
            echo "    {$unit['title']}\n";
        }
        foreach ($unit['lines'] as $line) {
            echo "    {$line}\n";
        }
        if ($dryRun) {
            continue;
        }
        if ($skip || $quit) {
            $declined++;
            continue;
        }
        if ($ask($all, $skip, $quit)) {
            $accepted++;
            $acceptedFields = array_merge($acceptedFields, $unit['fields']);
            if (isset($unit['guardian'])) {
                $acceptedGuardians[] = $unit['guardian'];
            }
            // A new person is created first; its guardians are asked afterwards.
        } else {
            $declined++;
            if (isset($unit['title']) && $plan['create']) {
                $skip = true; // Without the person there is nothing to link.
            }
        }
    }
    if ($dryRun) {
        continue;
    }
    if ($quit && $accepted === 0) {
        echo "Abgebrochen.\n";
        break;
    }
    $counts['declined'] += $declined;
    if ($accepted === 0) {
        if ($quit) {
            echo "Abgebrochen.\n";
            break;
        }
        continue;
    }

    $selected              = $plan;
    $selected['fields']    = array_intersect_key($plan['fields'], array_flip($acceptedFields));
    $selected['changes']   = array_values(array_filter($plan['changes'], static fn (array $c): bool => in_array($c['field'], $acceptedFields, true)));
    $selected['guardians'] = array_values(array_intersect_key($plan['guardians'], array_flip($acceptedGuardians)));

    $connection = Database::connection();
    $connection->beginTransaction();
    try {
        $reconciler->apply($selected);
        $connection->commit();
        $counts['applied']++;
        $counts['changes'] += $accepted;
        $counts['created'] += $plan['create'] ? 1 : 0;
        echo "    gespeichert ({$accepted} Änderung" . ($accepted === 1 ? '' : 'en') . ")\n";
    } catch (Throwable $exception) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        $counts['errors']++;
        echo '    FEHLER beim Speichern, nichts geändert: ' . $exception->getMessage() . "\n";
    }
    if ($quit) {
        echo "Abgebrochen.\n";
        break;
    }
}

echo sprintf(
    "\nZeilen: %d, ohne Abweichung: %d, Personen geändert: %d (davon neu: %d), Änderungen übernommen: %d, abgelehnt: %d, Fehler: %d%s\n",
    $counts['rows'],
    $counts['same'],
    $counts['applied'],
    $counts['created'],
    $counts['changes'],
    $counts['declined'],
    $counts['errors'],
    $dryRun ? ' (Probelauf, nichts gespeichert)' : ''
);
exit($counts['errors'] > 0 ? 1 : 0);
