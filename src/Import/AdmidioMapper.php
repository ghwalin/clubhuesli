<?php

declare(strict_types=1);

namespace Clubhuesli\Import;

use DateTimeImmutable;

/**
 * Turns the tables of an Admidio dump into an import plan for Clubadmin
 * (rules: `specifications/admidio.md`).
 *
 * The mapper only does the thinking and touches no database: it decides which
 * persons are imported, of which kind, which groups and memberships they get
 * and which data had to be dropped. {@see AdmidioImporter} writes the plan.
 *
 * Rules:
 *  - Seasons run from 1 May to 30 April, from 2006/07 to 2026/27 (or the current
 *    season, if it is later). A membership of Admidio (begin and end date) becomes
 *    one membership per season it overlaps; a season is only planned when at
 *    least one membership falls into it. An end date inside a season becomes the
 *    exit date; a begin date before the first season counts from the first season.
 *  - The roles of Admidio are mapped to the groups described in
 *    {@see ChilisGroups} (see ROLE_GROUPS); the members of a sub-group belong to
 *    the parent groups through the hierarchy. A role that fits no group goes to
 *    the group «Sonstige», the name of the Admidio role is kept as function. This
 *    includes the system roles (category `COMMON`, e.g. Administrator). Everybody in a
 *    team also belongs to the group «Spielerin» (players) or «Coach» (team
 *    leaders). The checkbox «beitragsbefreit» puts a person into «Freimitglied»,
 *    the referee fields into «Sonstige» (both only for the current season, since
 *    Admidio holds no dates for them).
 *  - Persons without an active membership (current season, exit date empty or not
 *    reached) are marked as inactive in the plan; this is derived from the
 *    memberships, nothing is stored. Archived persons are imported (with a note
 *    about the archive date); their memberships end on that date, so they are
 *    inactive. Invalid accounts are skipped.
 *  - Members of «Sponsor», «Persönliche Sponsoren» and «Gemeindepräsidenten» are
 *    always legal persons (the name of the person is used when no company is
 *    known); they cannot be team members. A «Gönner» with a company name is a
 *    legal person, too. Everybody else is a natural person; persons in a team or
 *    in «Aktivmitglied» become team members when they have a birth date.
 */
final class AdmidioMapper
{
    /** Role category names (intern) that are not imported. The system roles (`COMMON`) go to «Sonstige». */
    private const EXCLUDED_CATEGORIES = ['EVENTS'];

    /** Name of the role that marks active members. */
    private const ACTIVE_ROLE = 'Aktivmitglied';

    /** Roles whose members are always legal persons. */
    private const ALWAYS_LEGAL_ROLES = ['Gemeindepräsidenten', 'Sponsor', 'Persönliche Sponsoren'];

    /** Roles whose members are legal persons when a company is known (and they are no active member). */
    private const LEGAL_WITH_COMPANY_ROLES = ['Gönner'];

    /** First and last season of the import, as the year in which the season starts. */
    private const FIRST_SEASON_YEAR = 2006;
    private const LAST_SEASON_YEAR  = 2026;

    /** Admidio role => group. Roles that are not listed go to the group «Sonstige». */
    private const ROLE_GROUPS = [
        'NLB'                   => 'NLB',
        '1. Liga KF'            => '1. Liga KF',
        '2. Liga KF'            => '2. Liga KF',
        'U21B'                  => 'U21B',
        'U17B'                  => 'U17B',
        'U17B-Juniorinnen'      => 'U17B',
        'B-Juniorinnen'         => 'B-Juniorinnen',
        'C-Juniorinnen'         => 'C-Juniorinnen',
        'Starters'              => 'Starters',
        'Starters / Jun E'      => 'E-Juniorinnen',
        'Aktivmitglied'         => 'Aktivmitglied',
        'Vorstand'              => 'Vorstand',
        'Funktionäre'           => 'Funktionärin',
        'Spielsekretär:innen'   => 'Spielsekretärin',
        'Trainer:innen'         => 'Coach',
        'Ehrenmitglieder'       => 'Ehrenmitglied',
        'Alumni'                => 'Alumni',
        'Gönner'                => 'Passivmitglied',
        'Sponsor'               => 'Sponsor',
        'Persönliche Sponsoren' => 'Persönlicher Sponsor',
        'Gemeindepräsidenten'   => 'Gemeinde',
    ];

    /** Country codes of Admidio (ISO 3166-1 alpha-3) to the codes of Clubadmin. */
    private const COUNTRIES = [
        'CHE' => 'CH', 'DEU' => 'DE', 'AUT' => 'AT', 'FRA' => 'FR', 'ITA' => 'IT', 'LIE' => 'LI',
        'GBR' => 'GB', 'USA' => 'US', 'ESP' => 'ES', 'NLD' => 'NL', 'BEL' => 'BE', 'PRT' => 'PT',
    ];

    /** @var array<int, array<string, mixed>> Roles that are imported as groups, keyed by role id. */
    private array $groups = [];

    /** @var array<int, array<string, string>> Field values per user, keyed by user id and internal field name. */
    private array $userData = [];

    /** @var array<int, string> Internal names of the user fields, keyed by field id. */
    private array $fieldNames = [];

    /** @var array<string, int> Category id of the user fields by internal field name, for functions. */
    private array $fieldCategories = [];

    /** @var array<int, string> Internal category names of the user fields, keyed by category id. */
    private array $fieldCategoryNames = [];

    /** @var array<int, array{name: string, start: string, end: string}> All seasons of the import, oldest first. */
    private array $seasonList = [];

    /**
     * @param array<string, array<int, array<string, mixed>>> $tables       Rows of the Admidio tables.
     * @param DateTimeImmutable                               $today        Reference day.
     * @param int                                             $organisation Id of the Admidio organisation to import.
     */
    public function __construct(
        private readonly array $tables,
        private readonly DateTimeImmutable $today,
        private readonly int $organisation = 1,
    ) {
    }

    /**
     * Builds the import plan.
     *
     * @return array{
     *     seasons: array<int, array{name: string, start: string, end: string}>,
     *     currentSeason: string,
     *     groups: array<string, string>,
     *     inactiveGroups: array<int, string>,
     *     links: array<int, array{0: string, 1: string}>,
     *     persons: array<int, array<string, mixed>>,
     *     skipped: array<int, array{id: int, name: string, reason: string}>,
     *     unmapped: array<string, int>
     * } The plan; `seasons` holds only seasons with memberships, `unmapped` counts the memberships
     *   of roles that went to the group «Sonstige».
     */
    public function plan(): array
    {
        $current = $this->season();
        $this->seasonList = $this->seasons();
        $this->indexGroups();
        $this->indexUserData();

        $rangeStart = $this->seasonList[0]['start'];
        $rangeEnd   = $this->seasonList[count($this->seasonList) - 1]['end'];

        $memberships = [];
        $unmapped    = [];
        foreach ($this->tables['adm_members'] ?? [] as $member) {
            $roleId = (int) $member['mem_rol_id'];
            if (!isset($this->groups[$roleId])) {
                continue;
            }
            $begin = (string) $member['mem_begin'];
            $end   = (string) $member['mem_end'];
            if ($end < $begin || $end < $rangeStart || $begin > $rangeEnd) {
                continue;
            }
            if ($this->groups[$roleId]['remark'] !== null) {
                $unmapped[$this->groups[$roleId]['name']] = ($unmapped[$this->groups[$roleId]['name']] ?? 0) + 1;
            }
            $memberships[(int) $member['mem_usr_id']][] = [
                'role'   => $this->groups[$roleId],
                'leader' => (int) $member['mem_leader'] === 1,
                'begin'  => $begin,
                'end'    => $end,
            ];
        }

        $users   = [];
        foreach ($this->tables['adm_users'] ?? [] as $user) {
            $users[(int) $user['usr_id']] = $user;
        }

        $persons = [];
        $skipped = [];
        $used    = [];
        foreach ($memberships as $userId => $entries) {
            $data = $this->userData[$userId] ?? [];
            $name = trim(($data['FIRST_NAME'] ?? '') . ' ' . ($data['LAST_NAME'] ?? ''));

            if ((int) ($users[$userId]['usr_valid'] ?? 0) !== 1) {
                $skipped[] = ['id' => $userId, 'name' => $name, 'reason' => 'Konto ist nicht gültig'];
                continue;
            }
            if (($data['FIRST_NAME'] ?? '') === '' || ($data['LAST_NAME'] ?? '') === '') {
                $skipped[] = ['id' => $userId, 'name' => $name, 'reason' => 'Vor- oder Nachname fehlt'];
                continue;
            }
            // An archived person leaves on the archive date: the memberships end there. Memberships
            // that Admidio recorded later than the archive date count as a membership until that day.
            $archived = $data['ARCHIVIERT'] ?? null;
            if ($archived !== null) {
                $entries = array_values(array_filter(array_map(
                    static function (array $entry) use ($archived): array {
                        $end = min($entry['end'], $archived);

                        return ['end' => $end, 'begin' => min($entry['begin'], $end)] + $entry;
                    },
                    $entries
                ), static fn (array $entry): bool => $entry['end'] >= $rangeStart));
                if ($entries === []) {
                    $skipped[] = ['id' => $userId, 'name' => $name, 'reason' => 'archiviert am ' . $archived . ', vor der ersten Saison'];
                    continue;
                }
            }

            $persons[$userId] = $this->mapPerson($userId, $data, $entries, $current);
            foreach ($persons[$userId]['memberships'] as $membership) {
                $used[$membership['season']] = true;
            }
        }

        return [
            'seasons'        => array_values(array_filter(
                $this->seasonList,
                static fn (array $season): bool => isset($used[$season['name']])
            )),
            'currentSeason'  => $current['name'],
            'groups'         => ChilisGroups::groups(),
            'inactiveGroups' => ChilisGroups::INACTIVE,
            'links'          => ChilisGroups::links(),
            'persons'        => $persons,
            'skipped'        => $skipped,
            'unmapped'       => $unmapped,
        ];
    }

    /**
     * Returns the season that contains the reference day (1 May to 30 April).
     *
     * @return array{name: string, start: string, end: string} The season.
     */
    public function season(): array
    {
        $year = (int) $this->today->format('Y') - ((int) $this->today->format('n') < 5 ? 1 : 0);

        return self::seasonOfYear($year);
    }

    /**
     * Returns all seasons of the import, from the first one to the last (or the current one if later).
     *
     * @return array<int, array{name: string, start: string, end: string}> The seasons, oldest first.
     */
    public function seasons(): array
    {
        $last    = max(self::LAST_SEASON_YEAR, (int) substr($this->season()['start'], 0, 4));
        $seasons = [];
        for ($year = self::FIRST_SEASON_YEAR; $year <= $last; $year++) {
            $seasons[] = self::seasonOfYear($year);
        }

        return $seasons;
    }

    /**
     * Builds the season that starts on 1 May of a year.
     *
     * @param int $year Year in which the season starts.
     *
     * @return array{name: string, start: string, end: string} The season.
     */
    private static function seasonOfYear(int $year): array
    {
        return [
            'name'  => sprintf('%d/%02d', $year, ($year + 1) % 100),
            'start' => sprintf('%d-05-01', $year),
            'end'   => sprintf('%d-04-30', $year + 1),
        ];
    }

    /**
     * Collects the roles of the organisation and the group each one maps to.
     */
    private function indexGroups(): void
    {
        $categories = [];
        foreach ($this->tables['adm_categories'] ?? [] as $category) {
            if ($category['cat_type'] === 'ROL' && (int) $category['cat_org_id'] === $this->organisation
                && !in_array($category['cat_name_intern'], self::EXCLUDED_CATEGORIES, true)) {
                $categories[(int) $category['cat_id']] = (string) $category['cat_name_intern'];
            }
        }

        $types = ChilisGroups::groups();
        foreach ($this->tables['adm_roles'] ?? [] as $role) {
            // Deactivated roles stay: their memberships are history.
            if (!isset($categories[(int) $role['rol_cat_id']])) {
                continue;
            }
            $name   = trim((string) $role['rol_name']);
            $mapped = self::ROLE_GROUPS[$name] ?? null;
            $group  = $mapped ?? ChilisGroups::OTHER;
            $this->groups[(int) $role['rol_id']] = [
                'name'   => $name,
                'group'  => $group,
                'type'   => $types[$group],
                'remark' => $mapped === null ? $name : null,
            ];
        }
    }

    /**
     * Indexes the user fields and their values; empty values are dropped.
     */
    private function indexUserData(): void
    {
        foreach ($this->tables['adm_categories'] ?? [] as $category) {
            $this->fieldCategoryNames[(int) $category['cat_id']] = (string) $category['cat_name_intern'];
        }
        foreach ($this->tables['adm_user_fields'] ?? [] as $field) {
            $this->fieldNames[(int) $field['usf_id']]         = (string) $field['usf_name_intern'];
            $this->fieldCategories[(string) $field['usf_name_intern']] = (int) $field['usf_cat_id'];
        }
        foreach ($this->tables['adm_user_data'] ?? [] as $entry) {
            $value = trim((string) $entry['usd_value']);
            $name  = $this->fieldNames[(int) $entry['usd_usf_id']] ?? null;
            if ($value !== '' && $name !== null) {
                $this->userData[(int) $entry['usd_usr_id']][$name] = $value;
            }
        }
    }

    /**
     * Maps a user to a person with its memberships.
     *
     * @param int                              $userId  Admidio user id.
     * @param array<string, string>            $data    Field values of the user.
     * @param array<int, array<string, mixed>> $entries Role memberships of the user with begin and end date.
     * @param array{name: string, start: string, end: string} $current The current season.
     *
     * @return array<string, mixed> The person of the plan.
     */
    private function mapPerson(int $userId, array $data, array $entries, array $current): array
    {
        $warnings  = [];
        $roleNames = array_map(static fn (array $entry): string => (string) $entry['role']['name'], $entries);
        $inTeam    = array_filter($entries, static fn (array $entry): bool => $entry['role']['type'] === 'TEAM') !== [];
        $isActive  = $inTeam || in_array(self::ACTIVE_ROLE, $roleNames, true);

        // Members of these roles are always legal persons; the name of the person stands in for a missing company.
        $company = $data['SPONSORENNAME'] ?? $data['FIRMA'] ?? null;
        $isLegal = array_intersect(self::ALWAYS_LEGAL_ROLES, $roleNames) !== []
            || (!$isActive && $company !== null && array_intersect(self::LEGAL_WITH_COMPANY_ROLES, $roleNames) !== []);
        if ($isLegal) {
            $company ??= $data['FIRST_NAME'] . ' ' . $data['LAST_NAME'];
        }

        $notes = [];
        foreach (['EMAIL_2' => 'E-Mail 2', 'CHILISMAIL' => 'Chilis-Mail', 'LIZENZNUMMER' => 'Lizenznummer',
            'VEREIN_DOPPELLIZENZ' => 'Verein Doppellizenz', 'BEMERKUNGEN' => 'Bemerkungen',
            'BEMERKUNG_MITGLIEDERORDNUNG' => 'Bemerkung Vereinsordnung', 'PERSNLICHER_SPONSOR' => 'Persönlicher Sponsor',
        ] as $field => $label) {
            if (isset($data[$field])) {
                $notes[] = $label . ': ' . $data[$field];
            }
        }
        if (isset($data['ARCHIVIERT'])) {
            $notes[] = 'Archiviert am ' . $data['ARCHIVIERT'] . ' (Admidio)';
        }
        if (!$isLegal && isset($data['FIRMA'])) {
            $notes[] = 'Firma: ' . $data['FIRMA'];
        }

        $payload = [
            'email' => $data['EMAIL'] ?? null,
            'phone' => $this->phone($data['MOBILE'] ?? null) ?? $this->phone($data['PHONE'] ?? null),
        ];
        $otherPhone = isset($data['MOBILE']) ? $this->phone($data['PHONE'] ?? null) : null;
        if ($otherPhone !== null && $otherPhone !== $payload['phone']) {
            $notes[] = 'Telefon: ' . $otherPhone;
        }
        $payload += $this->address($data, $warnings, $notes);

        $birthDate = $this->date($data['BIRTHDAY'] ?? null);
        $guardian  = null;

        if ($isLegal) {
            $payload += [
                'personType'       => 'LEGAL',
                'name'             => $company,
                'contactFirstName' => $data['FIRST_NAME'],
                'contactLastName'  => $data['LAST_NAME'],
            ];
        } else {
            $teamMember = $isActive && $birthDate !== null;
            if ($isActive && $birthDate === null) {
                $warnings[] = 'kein Geburtsdatum: nicht als Teammitglied importiert, Teamzuordnungen entfallen';
            }
            $payload += [
                'personType' => 'NATURAL',
                'firstName'  => $data['FIRST_NAME'],
                'lastName'   => $data['LAST_NAME'],
                'birthDate'  => $birthDate,
                'teamMember' => $teamMember,
            ];
            if ($teamMember) {
                $isMinor = (new DateTimeImmutable($birthDate))->diff($this->today)->y < 18;
                $payload['ahvNumber']    = $data['AHVNR'] ?? null;
                $payload['jsNumber']     = isset($data['JSNUMMER']) ? $data['JSNUMMER'] : null;
                $payload['photoConsent'] = $isMinor && ($data['EINVERSTNDNIS_FOTO_UNTER_18'] ?? '0') === '1';
                if ($isMinor) {
                    $guardian = $this->guardian($data, $payload, $warnings, $notes);
                }
            } elseif (isset($data['AHVNR'])) {
                $notes[] = 'AHV-Nr: ' . $data['AHVNR'];
            }
        }
        $payload['note'] = $notes === [] ? null : implode("\n", $notes);

        $memberships = $this->mapMemberships($entries, $data, (bool) ($payload['teamMember'] ?? false), $current, $warnings);
        $today       = $this->today->format('Y-m-d');
        $active      = array_filter(
            $memberships,
            static fn (array $membership): bool => $membership['season'] === $current['name']
                && ($membership['exitDate'] === null || $membership['exitDate'] >= $today)
        ) !== [];

        return [
            'userId'      => $userId,
            'displayName' => $isLegal ? (string) $company : $data['FIRST_NAME'] . ' ' . $data['LAST_NAME'],
            'active'      => $active,
            'payload'     => $payload,
            'guardian'    => $guardian,
            'warnings'    => array_values(array_unique($warnings)),
            'memberships' => $memberships,
        ];
    }

    /**
     * Maps the memberships of a person: every membership of Admidio becomes one
     * membership per season it overlaps.
     *
     * Information that Admidio holds without dates (shirt number, functions, the
     * checkboxes for free members and referees) belongs to the current season.
     *
     * @param array<int, array<string, mixed>> $entries    Role memberships with begin and end date.
     * @param array<string, string>            $data       Field values of the user.
     * @param bool                             $teamMember Whether the person is imported as a team member.
     * @param array{name: string, start: string, end: string} $current The current season.
     * @param array<int, string>               $warnings   Collects warnings.
     *
     * @return array<int, array<string, mixed>> The memberships.
     */
    private function mapMemberships(array $entries, array $data, bool $teamMember, array $current, array &$warnings): array
    {
        $types       = ChilisGroups::groups();
        $memberships = [];
        $add         = static function (array $season, string $group, ?string $role, ?string $function, ?int $shirt, ?string $exit) use (&$memberships, $types): void {
            $key = $season['name'] . '|' . $group . '|' . ($role ?? '');
            if (!isset($memberships[$key])) {
                $memberships[$key] = [
                    'season'      => $season['name'],
                    'group'       => $group,
                    'groupType'   => $types[$group],
                    'role'        => $role,
                    'function'    => $function,
                    'shirtNumber' => $shirt,
                    'exitDate'    => $exit,
                ];

                return;
            }
            // The same group twice in a season (e.g. a team leader who is also coach, or a
            // re-entry): the person stays until the later exit; remarks of «Sonstige» are joined.
            $existing = &$memberships[$key];
            $existing['exitDate'] = $existing['exitDate'] === null || $exit === null ? null : max($existing['exitDate'], $exit);
            if ($function !== null && $function !== $existing['function']) {
                $existing['function'] = mb_substr(trim(($existing['function'] ?? '') . ', ' . $function, ', '), 0, 100);
            }
        };

        foreach ($entries as $entry) {
            $role   = $entry['role'];
            $isTeam = $role['type'] === 'TEAM';
            if ($isTeam && !$teamMember) {
                $warnings[] = 'Zuordnung zu «' . $role['group'] . '» entfällt (kein Teammitglied)';
                continue;
            }
            foreach ($this->seasonsOf((string) $entry['begin'], (string) $entry['end']) as $season) {
                $end       = (string) $entry['end'];
                $exit      = $end !== '9999-12-31' && $end <= $season['end'] ? $end : null;
                $isCurrent = $season['name'] === $current['name'];

                if ($isTeam) {
                    $add($season, $role['group'], $entry['leader'] ? 'COACH' : 'PLAYER', null,
                        $entry['leader'] || !$isCurrent ? null : $this->shirtNumber($data['TRIKOTNR'] ?? null), $exit);
                    // players and coaches also belong to the groups of the same name
                    $add($season, $entry['leader'] ? 'Coach' : 'Spielerin', null, null, null, $exit);
                    continue;
                }
                $function = $role['remark'] ?? ($isCurrent ? $this->functionText($role['group'], $data) : null);
                $add($season, $role['group'], null, $function, null, $exit);
            }
        }

        if (($data['AKTIVES_FREIMITGLIED'] ?? '0') === '1') {
            $add($current, 'Freimitglied', null, null, null, null);
        }
        foreach (['SCHIEDSRICHTER_KF' => 'KF', 'SCHIEDSRICHTER_GF' => 'GF', 'SCHIEDSRICHTER_OBSERVER' => 'Observer'] as $field => $label) {
            if (($data[$field] ?? '0') === '1') {
                $add($current, ChilisGroups::OTHER, null, 'Schiedsrichter ' . $label, null, null);
            }
        }

        return array_values($memberships);
    }

    /**
     * Returns the seasons a membership overlaps.
     *
     * @param string $begin Begin date (`YYYY-MM-DD`); dates before the first season count from the first season.
     * @param string $end   End date; `9999-12-31` means open end (up to the last season).
     *
     * @return array<int, array{name: string, start: string, end: string}> The seasons, oldest first.
     */
    private function seasonsOf(string $begin, string $end): array
    {
        return array_values(array_filter(
            $this->seasonList,
            static fn (array $season): bool => $begin <= $season['end'] && $end >= $season['start']
        ));
    }

    /**
     * Builds the function text from the checked function fields.
     *
     * The group «Vorstand» takes the fields of the category «Vorstand», the
     * group «Funktionärin» those of the category «Funktionen».
     *
     * @param string                $roleName Name of the group.
     * @param array<string, string> $data     Field values of the user.
     *
     * @return string|null The function, or null when none is checked.
     */
    private function functionText(string $roleName, array $data): ?string
    {
        $category = match ($roleName) {
            'Vorstand'     => 'VORSTAND',
            'Funktionärin' => 'FUNKTIONEN',
            default       => null,
        };
        if ($category === null) {
            return null;
        }
        $labels = [];
        foreach ($this->tables['adm_user_fields'] ?? [] as $field) {
            $internal = (string) $field['usf_name_intern'];
            $catName  = $this->fieldCategoryNames[(int) $field['usf_cat_id']] ?? '';
            if ($catName === $category && ($data[$internal] ?? '0') === '1') {
                $labels[] = (string) $field['usf_name'];
            }
        }

        return $labels === [] ? null : mb_substr(implode(', ', $labels), 0, 100);
    }

    /**
     * Reads a shirt number.
     *
     * @param string|null $value Raw value.
     *
     * @return int|null The number, or null when empty or invalid.
     */
    private function shirtNumber(?string $value): ?int
    {
        return $value !== null && preg_match('/^\d{1,3}$/', $value) === 1 ? (int) $value : null;
    }

    /**
     * Maps the postal address; an incomplete address moves to the note.
     *
     * @param array<string, string> $data     Field values of the user.
     * @param array<int, string>    $warnings Collects warnings.
     * @param array<int, string>    $notes    Collects note lines.
     *
     * @return array<string, string|null> `street`, `houseNumber`, `zip`, `city`, `country`.
     */
    private function address(array $data, array &$warnings, array &$notes): array
    {
        $street  = $data['STREET'] ?? null;
        $zip     = $data['POSTCODE'] ?? null;
        $city    = $data['CITY'] ?? null;
        $code    = $data['COUNTRY'] ?? 'CHE';
        $country = self::COUNTRIES[strtoupper($code)] ?? (strlen($code) === 2 ? strtoupper($code) : null);
        $empty   = ['street' => null, 'houseNumber' => null, 'zip' => null, 'city' => null, 'country' => 'CH'];

        if ($street === null && $zip === null && $city === null) {
            return $empty;
        }
        if ($street === null || $zip === null || $city === null || $country === null) {
            $warnings[] = 'Adresse unvollständig: in die Notiz übernommen';
            $notes[]    = 'Adresse: ' . implode(', ', array_filter([$street, trim(($zip ?? '') . ' ' . ($city ?? '')), $code]));

            return $empty;
        }
        $houseNumber = null;
        if (preg_match('/^(.*?)\s+(\d+\s*[a-zA-Z]?(?:\s*[-\/]\s*\d+\s*[a-zA-Z]?)?)$/u', $street, $matches) === 1) {
            $street      = trim($matches[1]);
            $houseNumber = preg_replace('/\s+/', '', $matches[2]);
        }

        return ['street' => $street, 'houseNumber' => $houseNumber, 'zip' => $zip, 'city' => $city, 'country' => $country];
    }

    /**
     * Normalises a phone number; placeholders such as «0» become null.
     *
     * @param string|null $value Raw value.
     *
     * @return string|null The number, or null.
     */
    private function phone(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim(preg_split('/\s*(?:\/|\s{2,})\s*(?=\+|\d{3})/', $value)[0]);

        return preg_match('/^\+?[0-9 ()\/.-]{6,40}$/', $value) === 1 ? $value : null;
    }

    /**
     * Reads a date; empty or invalid dates become null.
     *
     * @param string|null $value Raw value.
     *
     * @return string|null The date in `YYYY-MM-DD` notation, or null.
     */
    private function date(?string $value): ?string
    {
        if ($value === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $value;
    }

    /**
     * Maps the parent data of a minor team member.
     *
     * With a name of the form «First Last» and an e-mail address a guardian is
     * created. Otherwise the data goes to the note and the e-mail address of the
     * parents serves as the contact address of the minor.
     *
     * @param array<string, string> $data     Field values of the user.
     * @param array<string, mixed>  $payload  Payload of the minor; may receive an e-mail address.
     * @param array<int, string>    $warnings Collects warnings.
     * @param array<int, string>    $notes    Collects note lines.
     *
     * @return array<string, mixed>|null The payload of the guardian, or null.
     */
    private function guardian(array $data, array &$payload, array &$warnings, array &$notes): ?array
    {
        $parentName  = $data['NAME_ELTERN'] ?? null;
        $parentEmail = $data['EMAIL_ELTERN'] ?? null;
        $parentPhone = $this->phone($data['MOBIL_ELTERN'] ?? null);

        if ($parentName === null && $parentEmail === null && $parentPhone === null) {
            return null;
        }
        if ($parentName !== null && $parentEmail !== null
            && preg_match('/^(\p{Lu}[\p{L}\'-]+(?: \p{Lu}[\p{L}\'-]+)?) (\p{Lu}[\p{L}\'-]+)$/u', $parentName, $matches) === 1) {
            return [
                'personType' => 'NATURAL',
                'firstName'  => $matches[1],
                'lastName'   => $matches[2],
                'email'      => $parentEmail,
                'phone'      => $parentPhone,
                'street'     => $payload['street'],
                'houseNumber' => $payload['houseNumber'],
                'zip'        => $payload['zip'],
                'city'       => $payload['city'],
                'country'    => $payload['country'],
            ];
        }

        $notes[] = 'Eltern: ' . implode(', ', array_filter([$parentName, $parentEmail, $parentPhone]));
        if ($payload['email'] === null && $parentEmail !== null) {
            $payload['email'] = $parentEmail;
            $warnings[]       = 'Elternteil nicht eindeutig: E-Mail der Eltern als Kontaktadresse übernommen';
        } else {
            $warnings[] = 'Elternteil nicht eindeutig: in die Notiz übernommen, kein Erziehungsberechtigter verknüpft';
        }

        return null;
    }
}
