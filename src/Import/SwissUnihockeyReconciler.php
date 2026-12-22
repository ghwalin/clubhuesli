<?php

declare(strict_types=1);

namespace Clubhuesli\Import;

use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Model\AbstractPerson;
use Clubhuesli\Model\License;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\PersonType;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Validation\ValidationException;
use DateTimeImmutable;

/**
 * Compares the player export of the swiss unihockey portal with the persons of the database.
 *
 * The export is a CSV file (separator `;`) with the columns Lizenznr., Anrede, Nachname, Vorname,
 * Geburtsdatum, Lizenz, E-Mail, Erziehungsberechtigte, Strasse, Adresszusatz, PLZ, Ort, Land. The
 * column «Erziehungsberechtigte» holds «Name (E-Mail)», several guardians separated by `;`, `,`,
 * `/` or a line break.
 *
 * Per row {@see plan()} builds a proposal (what differs, what would be created); {@see apply()}
 * writes it. Nothing is ever deleted, and an empty value of the export never overwrites data.
 * The licence number is stored in the licence number of the team member.
 */
final class SwissUnihockeyReconciler
{
    /** Order in which fields are applied: the country must be set before the postal code. */
    private const FIELD_ORDER = ['country', 'licenseNumber', 'birthDate', 'email', 'address', 'zip', 'city', 'license'];

    /** Labels of the fields for the display. */
    private const LABELS = [
        'licenseNumber' => 'Lizenznr.',
        'birthDate'    => 'Geburtsdatum',
        'email'        => 'E-Mail',
        'address'      => 'Adresse',
        'zip'          => 'PLZ',
        'city'         => 'Ort',
        'country'      => 'Land',
        'license'      => 'Lizenz',
    ];

    /** Country names of the export and their ISO codes. */
    private const COUNTRIES = [
        'schweiz' => 'CH', 'switzerland' => 'CH', 'suisse' => 'CH', 'svizzera' => 'CH',
        'liechtenstein' => 'LI', 'deutschland' => 'DE', 'germany' => 'DE', 'osterreich' => 'AT', 'austria' => 'AT',
        'frankreich' => 'FR', 'france' => 'FR', 'italien' => 'IT', 'italy' => 'IT',
    ];

    /** @var array<string, array<int, string>> Ids of the natural persons by normalised name (first + last name). */
    private array $byName = [];

    /** @var array<string, array<int, string>> Ids of the natural persons by the sorted words of their name. */
    private array $byWords = [];

    /** @var array<string, string> Id of the person by person number. */
    private array $byNumber = [];

    /** @var DateTimeImmutable Reference day for the age. */
    private DateTimeImmutable $today;

    /**
     * @param PersonDao              $personDao Data access for persons.
     * @param DateTimeImmutable|null $today     Reference day for the age; defaults to today.
     */
    public function __construct(private readonly PersonDao $personDao, ?DateTimeImmutable $today = null)
    {
        $this->today = $today ?? new DateTimeImmutable('today');
        foreach ($this->personDao->findAll(null, PersonType::NATURAL) as $person) {
            $this->index($person);
        }
    }

    /**
     * Reads the export.
     *
     * @param string $path Path of the CSV file (UTF-8 or Windows-1252, with or without BOM).
     *
     * @return array<int, array<string, string>> One entry per row with the column names as keys and the trimmed
     *                                           values; the key `_line` holds the line number.
     *
     * @throws \RuntimeException When the file cannot be read or required columns are missing.
     */
    public static function readFile(string $path): array
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException("Die Datei {$path} kann nicht gelesen werden.");
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        return self::parseCsv($content);
    }

    /**
     * Parses the text of the export.
     *
     * @param string $content The CSV text (UTF-8).
     *
     * @return array<int, array<string, string>> The rows, see {@see readFile()}.
     *
     * @throws \RuntimeException When required columns are missing.
     */
    public static function parseCsv(string $content): array
    {
        $handle = fopen('php://memory', 'r+b');
        fwrite($handle, $content);
        rewind($handle);
        $header = fgetcsv($handle, 0, ';', '"', '');
        if ($header === false) {
            throw new \RuntimeException('Die Datei ist leer.');
        }
        $header = array_map(static fn ($name): string => trim((string) $name), $header);
        foreach (['Nachname', 'Vorname'] as $required) {
            if (!in_array($required, $header, true)) {
                throw new \RuntimeException("Spalte «{$required}» fehlt.");
            }
        }

        $rows = [];
        $line = 1;
        while (($values = fgetcsv($handle, 0, ';', '"', '')) !== false) {
            $line++;
            if ($values === [null] || $values === []) {
                continue;
            }
            $row = ['_line' => (string) $line];
            foreach ($header as $index => $name) {
                $row[$name] = trim((string) ($values[$index] ?? ''));
            }
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    /**
     * Splits the column «Erziehungsberechtigte» into guardians.
     *
     * @param string $text Text like «Eva Muster (eva@example.ch); Hans Muster (hans@example.ch)».
     *
     * @return array<int, array{name: string, email: string|null}> The guardians; the e-mail is null when missing.
     */
    public static function parseGuardians(string $text): array
    {
        $guardians = [];
        foreach (preg_split('/[;\/\r\n]+|,(?![^()]*\))/u', $text) ?: [] as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $email = null;
            if (preg_match('/\(([^()]*)\)/u', $part, $matches) === 1) {
                $email = trim($matches[1]) === '' ? null : trim($matches[1]);
                $part  = trim(str_replace($matches[0], ' ', $part));
            }
            $name = trim((string) preg_replace('/\s+/u', ' ', $part));
            if ($name !== '') {
                $guardians[] = ['name' => $name, 'email' => $email];
            }
        }

        return $guardians;
    }

    /**
     * Maps the text of the column «Lizenz» to a licence.
     *
     * @param string $text Text of the export.
     *
     * @return License|null The licence, or null when the text is empty or unknown.
     */
    public static function parseLicense(string $text): ?License
    {
        $text = self::normalise($text);

        return match (true) {
            $text === ''                      => null,
            str_contains($text, 'transfer')   => License::TRANSFER,
            str_contains($text, 'doppel')     => License::DOUBLE,
            str_contains($text, 'keine')      => License::NONE,
            str_contains($text, 'neu')        => License::NEW_LICENSE,
            default                           => null,
        };
    }

    /**
     * Builds the proposal for one row of the export.
     *
     * @param array<string, string> $row A row as returned by {@see readFile()}.
     *
     * @return array<string, mixed> The proposal with the keys `label`, `line`, `create` (bool), `personId`
     *                              (string|null), `changes` (list of field, from, to), `fields` (new values),
     *                              `guardians` (list of actions), `notes` (info), `warnings`, `errors`, `empty` (bool).
     */
    public function plan(array $row): array
    {
        $first = $row['Vorname'] ?? '';
        $last  = $row['Nachname'] ?? '';
        $plan  = [
            'label' => trim("{$first} {$last}"), 'line' => (int) ($row['_line'] ?? 0), 'create' => false,
            'personId' => null, 'changes' => [], 'fields' => [], 'guardians' => [], 'notes' => [],
            'warnings' => [], 'errors' => [], 'empty' => false,
        ];
        if ($first === '' || $last === '') {
            $plan['errors'][] = 'Vor- oder Nachname fehlt';

            return $plan;
        }

        $fields = $this->exportedFields($row, $plan['warnings']);
        $person = $this->findPlayer($row, $fields, $plan);
        if ($plan['errors'] !== []) {
            return $plan;
        }

        if ($person === null) {
            $plan['create']  = true;
            $plan['changes'] = array_map(
                static fn (string $field, mixed $value): array => ['field' => $field, 'from' => null, 'to' => $value],
                array_keys($fields),
                array_values($fields)
            );
            $plan['fields'] = $fields;
        } else {
            $plan['personId'] = $person->getId();
            foreach ($fields as $field => $value) {
                $current = $this->currentValue($person, $field);
                if ($field === 'license' && $current !== null) {
                    if ($current !== $value) {
                        $plan['notes'][] = 'Lizenz in der Datenbank «' . License::from($current)->label() . '» bleibt, Export: «' . License::from($value)->label() . '»';
                    }
                    continue;
                }
                if (!$this->same($field, $current, $value)) {
                    $plan['changes'][] = ['field' => $field, 'from' => $current, 'to' => $value];
                    $plan['fields'][$field] = $value;
                }
            }
            if (!$person instanceof TeamMember) {
                $plan['warnings'][] = 'Ist in der Datenbank kein Teammitglied; Lizenz und Erziehungsberechtigte werden nicht abgeglichen';
                foreach (['license', 'licenseNumber'] as $dropped) {
                    unset($plan['fields'][$dropped]);
                }
                $plan['changes'] = array_values(array_filter($plan['changes'], static fn (array $c): bool => !in_array($c['field'], ['license', 'licenseNumber'], true)));
            }
        }

        if (isset($plan['fields']['licenseNumber'])) {
            $holder = $this->byNumber[$plan['fields']['licenseNumber']] ?? null;
            if ($holder !== null && $holder !== $plan['personId']) {
                $plan['warnings'][] = 'Lizenznr. ' . $plan['fields']['licenseNumber'] . ' gehört bereits einer anderen Person: nicht übernommen';
                unset($plan['fields']['licenseNumber']);
                $plan['changes'] = array_values(array_filter($plan['changes'], static fn (array $c): bool => $c['field'] !== 'licenseNumber'));
            }
        }

        $birth    = $plan['fields']['birthDate'] ?? $person?->getBirthDate()?->format('Y-m-d') ?? $fields['birthDate'] ?? null;
        $isMinor  = $birth !== null && (new DateTimeImmutable($birth))->diff($this->today)->y < 18;
        $exported = self::parseGuardians($row['Erziehungsberechtigte'] ?? '');
        if ($exported !== [] && !$isMinor) {
            $plan['warnings'][] = 'Erziehungsberechtigte im Export, die Spielerin ist aber volljährig oder ohne Geburtsdatum: nicht abgeglichen';
        } elseif ($exported !== [] && ($person === null || $person instanceof TeamMember)) {
            $this->planGuardians($exported, $person, $plan);
        }

        $this->validate($row, $person, $plan);
        $plan['empty'] = $plan['changes'] === [] && $plan['guardians'] === [] && !$plan['create'];

        return $plan;
    }

    /**
     * Writes a proposal to the database.
     *
     * @param array<string, mixed> $plan A proposal from {@see plan()}.
     *
     * @return string Id of the stored player.
     *
     * @throws ValidationException When a value is invalid.
     */
    public function apply(array $plan): string
    {
        $player = $plan['create'] ? new TeamMember() : $this->personDao->find((string) $plan['personId']);
        if ($plan['create']) {
            $player->setFirstName($plan['first']);
            $player->setLastName($plan['last']);
        }
        $this->applyFields($player, $plan['fields']);

        if ($player instanceof TeamMember) {
            foreach ($plan['guardians'] as $action) {
                $guardian = $this->resolveGuardian($action, $plan);
                if ($guardian !== null && $guardian->getId() !== $player->getId()) {
                    $player->addGuardian($guardian);
                }
            }
        }
        $player->assertValid();
        $this->personDao->save($player);
        $this->index($player);

        return (string) $player->getId();
    }

    /**
     * Reads the values of the export that can be written.
     *
     * @param array<string, string> $row      The row.
     * @param array<int, string>    $warnings Receives warnings about unusable values.
     *
     * @return array<string, mixed> New values by field; empty values are left out.
     */
    private function exportedFields(array $row, array &$warnings): array
    {
        $fields = [];
        if (($number = $row['Lizenznr.'] ?? '') !== '') {
            $fields['licenseNumber'] = $number;
        }
        if (($text = $row['Geburtsdatum'] ?? '') !== '') {
            $date = DateTimeImmutable::createFromFormat('!d.m.Y', $text) ?: DateTimeImmutable::createFromFormat('!Y-m-d', $text);
            if ($date === false) {
                $warnings[] = "Geburtsdatum «{$text}» ungültig: nicht übernommen";
            } else {
                $fields['birthDate'] = $date->format('Y-m-d');
            }
        }
        if (($email = $row['E-Mail'] ?? '') !== '') {
            $fields['email'] = $email;
        }

        $street = $row['Strasse'] ?? '';
        $extra  = $row['Adresszusatz'] ?? '';
        $zip    = $row['PLZ'] ?? '';
        $city   = $row['Ort'] ?? '';
        if ($street !== '' && $zip !== '' && $city !== '') {
            $fields['address'] = $extra === '' ? $street : "{$street}\n{$extra}";
            $fields['zip']     = $zip;
            $fields['city']    = $city;
        } elseif ($street !== '' || $zip !== '' || $city !== '') {
            $warnings[] = 'Adresse im Export unvollständig: nicht übernommen';
        }

        if (($land = $row['Land'] ?? '') !== '') {
            $code = strlen($land) === 2 ? strtoupper($land) : (self::COUNTRIES[self::normalise($land)] ?? null);
            if ($code === null) {
                $warnings[] = "Land «{$land}» unbekannt: nicht übernommen";
            } elseif (isset($fields['address'])) {
                $fields['country'] = $code;
            }
        }
        if (($text = $row['Lizenz'] ?? '') !== '') {
            $license = self::parseLicense($text);
            if ($license === null) {
                $warnings[] = "Lizenz «{$text}» unbekannt: nicht übernommen";
            } else {
                $fields['license'] = $license->value;
            }
        }

        return $fields;
    }

    /**
     * Finds the player of a row: by licence number, otherwise by name (and birth date).
     *
     * @param array<string, string> $row    The row.
     * @param array<string, mixed>  $fields Exported values.
     * @param array<string, mixed>  $plan   The proposal; receives errors and the names.
     *
     * @return AbstractPerson|null The person, or null when there is none.
     */
    private function findPlayer(array $row, array $fields, array &$plan): ?AbstractPerson
    {
        $plan['first'] = $row['Vorname'];
        $plan['last']  = $row['Nachname'];

        $id = isset($fields['licenseNumber']) ? ($this->byNumber[$fields['licenseNumber']] ?? null) : null;
        if ($id !== null) {
            return $this->personDao->find($id);
        }

        $ids = $this->byName[self::normalise($row['Vorname'] . ' ' . $row['Nachname'])] ?? [];
        if (count($ids) > 1 && isset($fields['birthDate'])) {
            $ids = array_values(array_filter($ids, fn (string $candidate): bool => $this->personDao->find($candidate)?->getBirthDate()?->format('Y-m-d') === $fields['birthDate']));
        }
        if (count($ids) > 1) {
            $plan['errors'][] = 'Mehrere Personen mit diesem Namen in der Datenbank: bitte zuerst bereinigen';

            return null;
        }
        if ($ids === []) {
            return null;
        }
        $person = $this->personDao->find($ids[0]);
        if ($person instanceof TeamMember && $person->getLicenseNumber() !== null && isset($fields['licenseNumber'])
            && $person->getLicenseNumber() !== $fields['licenseNumber']) {
            $plan['notes'][] = 'Per Name gefunden; die Lizenznr. weicht ab';
        }

        return $person;
    }

    /**
     * Compares the guardians of the export with those of the player.
     *
     * @param array<int, array{name: string, email: string|null}> $exported Guardians of the export.
     * @param AbstractPerson|null                                 $player   The player, or null for a new one.
     * @param array<string, mixed>                                $plan     The proposal; receives the actions.
     */
    private function planGuardians(array $exported, ?AbstractPerson $player, array &$plan): void
    {
        $linked = $player === null ? [] : $this->personDao->findGuardiansOf((string) $player->getId());
        $seen   = [];
        foreach ($exported as $item) {
            $words = self::words($item['name']);
            $match = null;
            foreach ($linked as $guardian) {
                if (self::words($guardian->getDisplayName()) === $words) {
                    $match = $guardian;
                    $seen[$guardian->getId()] = true;
                }
            }
            if ($match !== null) {
                if ($item['email'] !== null && !$this->same('email', $match->getEmail(), $item['email'])) {
                    $plan['guardians'][] = ['action' => 'email', 'name' => $item['name'], 'personId' => $match->getId(),
                        'from' => $match->getEmail(), 'email' => $item['email']];
                }
                continue;
            }

            $ids = $this->byWords[$words] ?? [];
            if (count($ids) > 1) {
                $plan['warnings'][] = "Erziehungsberechtigte/r «{$item['name']}» ist in der Datenbank mehrfach vorhanden: übersprungen";
                continue;
            }
            if ($ids !== []) {
                $existing = $this->personDao->find($ids[0]);
                $plan['guardians'][] = ['action' => 'link', 'name' => $item['name'], 'personId' => $ids[0],
                    'from' => $existing?->getEmail(), 'email' => $item['email']];
                continue;
            }
            if ($item['email'] === null) {
                $plan['warnings'][] = "Erziehungsberechtigte/r «{$item['name']}» ist neu, aber ohne E-Mail-Adresse: übersprungen";
                continue;
            }
            $parts = explode(' ', $item['name']);
            $plan['guardians'][] = ['action' => 'create', 'name' => $item['name'], 'personId' => null,
                'last' => array_pop($parts), 'first' => implode(' ', $parts), 'email' => $item['email']];
        }
        foreach ($linked as $guardian) {
            if (!isset($seen[$guardian->getId()])) {
                $plan['notes'][] = 'Erziehungsberechtigte/r «' . $guardian->getDisplayName() . '» steht nur in der Datenbank (bleibt bestehen)';
            }
        }
    }

    /**
     * Checks the proposed values by applying them to a copy of the person.
     *
     * @param array<string, string> $row    The row.
     * @param AbstractPerson|null   $person Existing person, or null when one is created.
     * @param array<string, mixed>  $plan   The proposal; receives errors.
     */
    private function validate(array $row, ?AbstractPerson $person, array &$plan): void
    {
        try {
            $copy = $person === null ? new TeamMember() : clone $person;
            if ($person === null) {
                $copy->setFirstName($plan['first']);
                $copy->setLastName($plan['last']);
            }
            $this->applyFields($copy, $plan['fields']);
            if ($copy instanceof TeamMember && $copy->isMinor()) {
                // Guardians make the e-mail address of a minor optional; only their existence matters here.
                $withEmail = array_filter($plan['guardians'], static fn (array $a): bool => in_array($a['action'], ['create', 'link'], true));
                $linked    = $person === null ? [] : $this->personDao->findGuardiansOf((string) $person->getId());
                if ($withEmail !== [] || $linked !== []) {
                    $dummy = new NaturalPerson();
                    $dummy->setId('00000000-0000-7000-8000-000000000000');
                    $copy->addGuardian($dummy);
                }
            }
            $copy->assertValid();
        } catch (ValidationException $exception) {
            $plan['errors'][] = $exception->getMessage();
        }
    }

    /**
     * Sets exported values on a person.
     *
     * @param AbstractPerson       $person The person.
     * @param array<string, mixed> $fields New values by field.
     */
    private function applyFields(AbstractPerson $person, array $fields): void
    {
        foreach (self::FIELD_ORDER as $field) {
            if (!array_key_exists($field, $fields)) {
                continue;
            }
            match ($field) {
                'country'      => $person->setCountry($fields[$field]),
                'licenseNumber' => $person instanceof TeamMember ? $person->setLicenseNumber($fields[$field]) : null,
                'birthDate'    => $person instanceof NaturalPerson ? $person->setBirthDate($fields[$field]) : null,
                'email'        => $person->setEmail($fields[$field]),
                'address'      => $person->setAddress($fields[$field]),
                'zip'          => $person->setZip($fields[$field]),
                'city'         => $person->setCity($fields[$field]),
                'license'      => $person instanceof TeamMember ? $person->setLicense($fields[$field]) : null,
            };
        }
    }

    /**
     * Creates, links or corrects a guardian.
     *
     * @param array<string, mixed> $action One entry of the proposal `guardians`.
     * @param array<string, mixed> $plan   The proposal.
     *
     * @return NaturalPerson|null The guardian to link, or null when nothing has to be linked.
     */
    private function resolveGuardian(array $action, array $plan): ?NaturalPerson
    {
        if ($action['action'] === 'create') {
            $guardian = new NaturalPerson();
            $guardian->setFirstName($action['first'] === '' ? $action['last'] : $action['first']);
            $guardian->setLastName($action['last']);
            $guardian->setEmail($action['email']);
            $guardian->assertValid();
            $this->personDao->save($guardian);
            $this->index($guardian);

            return $guardian;
        }

        $guardian = $this->personDao->find((string) $action['personId']);
        if (!$guardian instanceof NaturalPerson) {
            return null;
        }
        if ($action['action'] === 'email' || ($action['action'] === 'link' && $guardian->getEmail() === null && $action['email'] !== null)) {
            $guardian->setEmail($action['email']);
            $guardian->assertValid();
            $this->personDao->save($guardian);
        }

        return $action['action'] === 'link' ? $guardian : null;
    }

    /**
     * Returns the stored value of a field in the format of the export values.
     *
     * @param AbstractPerson $person The person.
     * @param string         $field  The field.
     *
     * @return string|null The value.
     */
    private function currentValue(AbstractPerson $person, string $field): ?string
    {
        return match ($field) {
            'licenseNumber' => $person instanceof TeamMember ? $person->getLicenseNumber() : null,
            'birthDate'    => $person instanceof NaturalPerson ? $person->getBirthDate()?->format('Y-m-d') : null,
            'email'        => $person->getEmail(),
            'address'      => $person->getAddress(),
            'zip'          => $person->getZip(),
            'city'         => $person->getCity(),
            'country'      => $person->getCountry(),
            'license'      => $person instanceof TeamMember ? $person->getLicense()?->value : null,
            default        => null,
        };
    }

    /**
     * Compares two values of a field leniently (case, white space, e-mail case).
     *
     * @param string      $field The field.
     * @param string|null $a     First value.
     * @param string|null $b     Second value.
     *
     * @return bool True when both mean the same.
     */
    private function same(string $field, ?string $a, ?string $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }
        if ($field === 'address' || $field === 'city') {
            return self::normalise($a) === self::normalise($b);
        }

        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    /**
     * Adds a natural person to the name indexes.
     *
     * @param AbstractPerson $person The person.
     */
    private function index(AbstractPerson $person): void
    {
        if (!$person instanceof NaturalPerson || $person->getId() === null) {
            return;
        }
        $id    = $person->getId();
        $name  = self::normalise($person->getDisplayName());
        $words = self::words($person->getDisplayName());
        if (!in_array($id, $this->byName[$name] ?? [], true)) {
            $this->byName[$name][] = $id;
        }
        if (!in_array($id, $this->byWords[$words] ?? [], true)) {
            $this->byWords[$words][] = $id;
        }
        if ($person instanceof TeamMember && $person->getLicenseNumber() !== null) {
            $this->byNumber[$person->getLicenseNumber()] = $id;
        }
    }

    /**
     * Returns the sorted words of a name, so that «Muster Eva» and «Eva Muster» match.
     *
     * @param string $name The name.
     *
     * @return string The words, sorted and joined by a space.
     */
    private static function words(string $name): string
    {
        $words = array_filter(explode(' ', self::normalise($name)));
        sort($words);

        return implode(' ', $words);
    }

    /**
     * Lower-cases a text, removes accents and unifies white space.
     *
     * @param string $text The text.
     *
     * @return string The normalised text.
     */
    private static function normalise(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a',
            'ç' => 'c', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'û' => 'u', 'ß' => 'ss']);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    /**
     * Returns the label of a field.
     *
     * @param string $field The field.
     *
     * @return string The label for the display.
     */
    public static function label(string $field): string
    {
        return self::LABELS[$field] ?? $field;
    }
}
