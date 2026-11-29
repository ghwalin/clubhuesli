<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Import\AdmidioImporter;
use Clubhuesli\Import\AdmidioMapper;
use Clubhuesli\Import\SqlDumpReader;
use Clubhuesli\Tests\Fake\InMemoryGroupDao;
use Clubhuesli\Tests\Fake\InMemoryMembershipDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemorySeasonDao;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Tests the import of an Admidio dump: reading the SQL, mapping and writing.
 */
final class AdmidioImportTest extends TestCase
{
    /** @var string Reference day of the tests. */
    private const TODAY = '2026-11-26';

    /**
     * The reader handles NULL, numbers, escapes and separators inside strings.
     */
    public function testReaderParsesValues(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'dump');
        file_put_contents($path, implode("\n", [
            '-- comment',
            "INSERT INTO `adm_users` (`usr_id`, `usr_text`, `usr_photo`, `usr_valid`) VALUES (1, 'O\\'Brien, (Hans) \\\\ \"x\" ''y''', NULL, 1);",
            "INSERT INTO `adm_other` (`a`) VALUES (5);",
            "INSERT INTO `adm_users` (`usr_id`, `usr_text`, `usr_photo`, `usr_valid`) VALUES (2, 'Zeile\\nzwei', NULL, 0);",
        ]) . "\n");

        $rows = (new SqlDumpReader($path))->collect(['adm_users'])['adm_users'];
        unlink($path);

        self::assertCount(2, $rows);
        self::assertSame("O'Brien, (Hans) \\ \"x\" 'y'", $rows[0]['usr_text']);
        self::assertNull($rows[0]['usr_photo']);
        self::assertSame(1, $rows[0]['usr_valid']);
        self::assertSame("Zeile\nzwei", $rows[1]['usr_text']);
    }

    /**
     * The plan contains one season per year with memberships (1 May to 30 April), the
     * groups of `specifications/admidio.md` and persons with and without active
     * membership; system roles and invalid accounts are left out.
     */
    public function testMapperPlansSeasonsAndGroups(): void
    {
        $plan = $this->mapper()->plan();

        self::assertSame('2026/27', $plan['currentSeason']);
        self::assertCount(8, $plan['seasons'], 'only seasons with memberships');
        self::assertSame(
            ['name' => '2019/20', 'start' => '2019-05-01', 'end' => '2020-04-30'],
            $plan['seasons'][0]
        );
        self::assertSame(
            ['name' => '2026/27', 'start' => '2026-05-01', 'end' => '2027-04-30'],
            $plan['seasons'][7]
        );
        self::assertCount(28, $plan['groups'], 'the groups of the description are always created');
        self::assertSame('TEAM', $plan['groups']['NLB']);
        self::assertSame('FUNCTIONARY', $plan['groups']['Vorstand']);
        self::assertSame('OTHER', $plan['groups']['Teams']);
        self::assertSame('FUNCTIONARY', $plan['groups']['Leitung']);
        self::assertContains(['Teams', 'NLB'], $plan['links']);
        self::assertContains(['Teammitglieder', 'Coach'], $plan['links']);
        self::assertContains(['Mitglieder', 'Passivmitglied'], $plan['links']);
        self::assertContains(['Partner', 'Alumni'], $plan['links']);
        self::assertContains(['Leitung', 'Vorstand'], $plan['links']);
        self::assertContains(['Aktivmitglied', 'Ehrenmitglied'], $plan['links']);
        self::assertContains(['Passivmitglied', 'Freimitglied'], $plan['links']);
        self::assertSame(['2. Liga KF', 'E-Juniorinnen'], $plan['inactiveGroups']);
        self::assertSame(['Administrator' => 1], $plan['unmapped'], 'system roles go to «Sonstige»');
        self::assertSame([10, 11, 12, 13, 14, 15], array_keys($plan['persons']));
        self::assertSame(['Vor- oder Nachname fehlt'], array_column($plan['skipped'], 'reason'));
    }

    /**
     * Persons without an active membership in the current season are marked inactive;
     * an archived person keeps the history and leaves on the archive date.
     */
    public function testMapperMarksInactivePersonsAndEndsArchivedOnes(): void
    {
        $persons = $this->mapper()->plan()['persons'];

        self::assertTrue($persons[10]['active']);
        self::assertTrue($persons[12]['active'], 'the sponsorship ends only on 2027-01-31');
        self::assertFalse($persons[13]['active']);

        $archived = $persons[13]['memberships'];
        self::assertSame(['2019/20', '2020/21', '2021/22'], array_column($archived, 'season'));
        self::assertSame([null, null, '2022-04-27'], array_column($archived, 'exitDate'));
    }

    /**
     * Team leaders become coaches, players get the shirt number; members of a team
     * or of «Aktivmitglied» with a birth date become team members. Shirt number and
     * functions are only known for the current season.
     */
    public function testMapperMapsTeamMembers(): void
    {
        $persons = $this->mapper()->plan()['persons'];

        $player = $persons[10];
        self::assertTrue($player['payload']['teamMember']);
        $current = $this->inSeason($player['memberships'], '2026/27');
        self::assertSame('PLAYER', $current[0]['role']);
        self::assertSame(7, $current[0]['shirtNumber']);
        self::assertNull($this->inSeason($player['memberships'], '2025/26')[0]['shirtNumber']);
        self::assertSame('Dorfstrasse', $player['payload']['street']);
        self::assertSame('12a', $player['payload']['houseNumber']);
        self::assertSame('CH', $player['payload']['country']);

        $coach   = $persons[11];
        $coachNow = $this->inSeason($coach['memberships'], '2026/27');
        self::assertSame('COACH', $coachNow[0]['role']);
        self::assertNull($coachNow[0]['shirtNumber']);
        // a team leader also belongs to the group «Coach», a player to «Spielerin»
        self::assertSame(['NLB', 'Coach', 'Vorstand'], array_column($coachNow, 'group'));
        self::assertSame(['NLB', 'Spielerin', 'Aktivmitglied'], array_column($this->inSeason($player['memberships'], '2026/27'), 'group'));
        self::assertSame('Kassier', $coachNow[2]['function']);
        self::assertNull($this->inSeason($coach['memberships'], '2025/26')[2]['function']);
    }

    /**
     * A membership becomes one membership per season it overlaps; roles without a group go
     * to «Sonstige» with the role name as function; «Gönner» are passive members.
     */
    public function testMapperSplitsMembershipsIntoSeasonsAndUsesOtherGroup(): void
    {
        $plan    = $this->mapper(false, true)->plan();
        $persons = $plan['persons'];

        // 2019-01-01 to 2020-06-30: seasons 2018/19, 2019/20 (no exit yet) and 2020/21 (exit inside)
        $other = array_values(array_filter(
            $persons[10]['memberships'],
            static fn (array $membership): bool => $membership['group'] === 'Sonstige'
        ));
        self::assertSame(['2018/19', '2019/20', '2020/21'], array_column($other, 'season'));
        self::assertSame([null, null, '2020-06-30'], array_column($other, 'exitDate'));
        self::assertSame('Super-Mitglied', $other[0]['function']);
        self::assertSame(['Administrator' => 2, 'Super-Mitglied' => 1], $plan['unmapped']);

        // the old team «Starters / Jun E» is the inactive group «E-Juniorinnen»
        $junior = array_values(array_filter(
            $persons[10]['memberships'],
            static fn (array $membership): bool => $membership['group'] === 'E-Juniorinnen'
        ));
        self::assertSame(['2022/23'], array_column($junior, 'season'));
        self::assertSame('PLAYER', $junior[0]['role']);

        $passive = array_values(array_filter(
            $persons[11]['memberships'],
            static fn (array $membership): bool => $membership['group'] === 'Passivmitglied'
        ));
        self::assertSame('2021/22', $passive[0]['season']);
        self::assertNull($passive[count($passive) - 1]['exitDate']);
    }

    /**
     * System roles of Admidio (category COMMON) are assigned to «Sonstige».
     */
    public function testSystemRolesGoToOtherGroup(): void
    {
        $plan = $this->mapper(false, true)->plan();

        $admin = $plan['persons'][19]['memberships'];
        self::assertSame('Sonstige', $admin[0]['group']);
        self::assertSame('Administrator', $admin[0]['function']);
    }

    /**
     * A sponsor with a company name becomes a legal person; the end of a
     * membership inside a season becomes the exit date of that season.
     */
    public function testMapperMapsLegalPersonAndExitDate(): void
    {
        $persons = $this->mapper()->plan()['persons'];

        self::assertSame('LEGAL', $persons[12]['payload']['personType']);
        self::assertSame('Jensen AG', $persons[12]['payload']['name']);
        self::assertSame('2027-01-31', $this->inSeason($persons[12]['memberships'], '2026/27')[0]['exitDate']);
        self::assertNull($this->inSeason($persons[12]['memberships'], '2025/26')[0]['exitDate']);
    }

    /**
     * Members of «Gemeindepräsidenten», «Sponsor» and «Persönliche Sponsoren» are
     * always legal persons, even without a company name and even when they are
     * also active members; team memberships then drop out.
     */
    public function testSponsorRolesAreAlwaysLegalPersons(): void
    {
        $persons = $this->mapper(true)->plan()['persons'];

        $municipality = $persons[17];
        self::assertSame('LEGAL', $municipality['payload']['personType']);
        self::assertSame('Gerda Gemeinde', $municipality['payload']['name']);
        self::assertSame(['Gemeinde', 'Aktivmitglied'], array_column($this->inSeason($municipality['memberships'], '2026/27'), 'group'));
        self::assertNotContains('NLB', array_column($municipality['memberships'], 'group'));

        $personal = $persons[18];
        self::assertSame('LEGAL', $personal['payload']['personType']);
        self::assertSame('Paul Privat', $personal['payload']['name']);
        self::assertSame('Paul', $personal['payload']['contactFirstName']);

        // the sponsor with a company keeps the company name
        self::assertSame('Jensen AG', $persons[12]['payload']['name']);
    }

    /**
     * A minor gets a guardian when name and e-mail address of a parent are
     * known; the parents' e-mail address is not needed twice.
     */
    public function testMapperCreatesGuardianForMinor(): void
    {
        $minor = $this->mapper()->plan()['persons'][14];

        self::assertSame('Peter', $minor['guardian']['firstName']);
        self::assertSame('Muster', $minor['guardian']['lastName']);
        self::assertSame('NATURAL', $minor['guardian']['personType']);
    }

    /**
     * Importing writes seasons, groups, persons, guardians and memberships; the
     * result is the plan, and a second run creates nothing twice.
     */
    public function testImportAndRepeat(): void
    {
        $person      = new InMemoryPersonDao();
        $season      = new InMemorySeasonDao();
        $group       = new InMemoryGroupDao();
        $membership  = new InMemoryMembershipDao();
        $importer    = new AdmidioImporter($person, $season, $group, $membership);
        $plan        = $this->mapper()->plan();

        $first = $importer->import($plan);

        self::assertSame(8, $first['counts']['seasons']);
        self::assertSame(28, $first['counts']['groups']);
        self::assertSame(23, $first['counts']['links']);
        self::assertSame(2, $first['counts']['groupsInactive']);
        self::assertSame(1, $first['counts']['guardians']);
        self::assertSame(6, $first['counts']['persons'], 'a minor without e-mail is valid with its guardian; nobody is lost for a missing e-mail');
        self::assertSame(0, $first['counts']['failed']);
        self::assertSame(1, $first['counts']['personsInactive'], 'the archived person');
        self::assertCount(8, $season->findAll());
        self::assertNotNull($group->findByName('NLB'));
        self::assertFalse($group->findByName('2. Liga KF')?->isActive(), 'groups of the history end up inactive');
        self::assertTrue($group->findByName('NLB')?->isActive());
        $memberships = $first['counts']['memberships'];
        self::assertGreaterThan(40, $memberships);

        $second = $importer->import($plan);

        self::assertSame(0, $second['counts']['groups']);
        self::assertSame(0, $second['counts']['links']);
        self::assertSame(0, $second['counts']['persons']);
        self::assertSame(0, $second['counts']['memberships']);
        self::assertSame($memberships, $second['counts']['membershipsExisting']);
        self::assertSame(0, $second['counts']['guardians']);
    }

    /**
     * A person without e-mail address is imported with the placeholder address and a warning;
     * a minor with a guardian keeps no address of its own.
     */
    public function testPersonWithoutEmailGetsPlaceholder(): void
    {
        $person   = new InMemoryPersonDao();
        $importer = new AdmidioImporter($person, new InMemorySeasonDao(), new InMemoryGroupDao(), new InMemoryMembershipDao());

        $plan   = $this->mapper(false, true)->plan();
        $result = $importer->import($plan);

        self::assertSame(0, $result['counts']['failed']);
        self::assertFalse($plan['persons'][19]['active']);
        $byName = static fn (string $last, string $name) => array_values(array_filter(
            $person->findAll($last),
            static fn ($p): bool => $p->getDisplayName() === $name
        ));

        $archived = $byName('Archiv', 'Alt Archiv');
        self::assertCount(1, $archived);
        self::assertSame('change@me.now', $archived[0]->getEmail());
        self::assertStringContainsString('Archiviert am 2021-04-30', (string) $archived[0]->getNote());

        $active = $byName('Mail', 'Ohne Mail');
        self::assertSame('change@me.now', $active[0]->getEmail(), 'active persons get the placeholder, too');
        self::assertNotEmpty(array_filter(
            $result['warnings'],
            static fn (string $line): bool => str_contains($line, 'change@me.now')
        ));

        $minor = $byName('Muster', 'Mia Muster');
        self::assertNull($minor[0]->getEmail(), 'a minor with a guardian needs no address of its own');
    }

    /**
     * An invalid AHV number is dropped and kept in the note.
     */
    public function testImportDropsInvalidOptionalValues(): void
    {
        $person   = new InMemoryPersonDao();
        $importer = new AdmidioImporter($person, new InMemorySeasonDao(), new InMemoryGroupDao(), new InMemoryMembershipDao());

        $result = $importer->import($this->mapper()->plan());

        self::assertNotEmpty(array_filter(
            $result['warnings'],
            static fn (string $line): bool => str_contains($line, 'AHV-Nummer')
        ));
        $stored = array_values(array_filter(
            $person->findAll('Muster'),
            static fn ($p): bool => $p->getDisplayName() === 'Anna Muster'
        ));
        self::assertCount(1, $stored);
        self::assertStringContainsString('756.1234.5678.90', (string) $stored[0]->getNote());
    }

    /**
     * Returns the memberships of a plan person that belong to a season.
     *
     * @param array<int, array<string, mixed>> $memberships Memberships of the plan.
     * @param string                           $season      Name of the season.
     *
     * @return array<int, array<string, mixed>> The memberships of the season, in plan order.
     */
    private function inSeason(array $memberships, string $season): array
    {
        return array_values(array_filter(
            $memberships,
            static fn (array $membership): bool => $membership['season'] === $season
        ));
    }

    /**
     * Builds a mapper for a small synthetic dump.
     *
     * @param bool $withSponsors Whether to add a municipality president and a personal sponsor.
     * @param bool $withOther    Whether to add history: an unknown role, an old team, a «Gönner».
     *
     * @return AdmidioMapper The mapper.
     */
    private function mapper(bool $withSponsors = false, bool $withOther = false): AdmidioMapper
    {
        $fields = [
            1 => ['LAST_NAME', 1, 'Nachname'], 2 => ['FIRST_NAME', 1, 'Vorname'], 3 => ['STREET', 1, 'Strasse'],
            4 => ['POSTCODE', 1, 'PLZ'], 5 => ['CITY', 1, 'Ort'], 6 => ['COUNTRY', 1, 'Land'],
            8 => ['MOBILE', 1, 'Mobil'], 10 => ['BIRTHDAY', 1, 'Geburtstag'], 12 => ['EMAIL', 1, 'E-Mail'],
            19 => ['EMAIL_ELTERN', 1, 'E-Mail Eltern'], 97 => ['NAME_ELTERN', 1, 'Name Eltern'],
            100 => ['AHVNR', 1, 'AHV-Nr'], 92 => ['TRIKOTNR', 1, 'Trikot'], 103 => ['FIRMA', 1, 'Firma'],
            66 => ['ARCHIVIERT', 20, 'archiviert'], 33 => ['KASSIER', 18, 'Kassier'], 38 => ['KOMMUNIKATION', 18, 'Kommunikation'],
            55 => ['EINVERSTNDNIS_FOTO_UNTER_18', 1, 'Foto'],
        ];
        $userFields = [];
        foreach ($fields as $id => [$intern, $category, $name]) {
            $userFields[] = ['usf_id' => $id, 'usf_cat_id' => $category, 'usf_name_intern' => $intern, 'usf_name' => $name];
        }

        $data = [];
        $set  = static function (int $user, array $values) use (&$data, $fields): void {
            foreach ($values as $intern => $value) {
                foreach ($fields as $id => [$name]) {
                    if ($name === $intern) {
                        $data[] = ['usd_usr_id' => $user, 'usd_usf_id' => $id, 'usd_value' => $value];
                    }
                }
            }
        };
        $minorBirth = (new DateTimeImmutable(self::TODAY))->modify('-14 years')->format('Y-m-d');
        $set(10, ['FIRST_NAME' => 'Anna', 'LAST_NAME' => 'Muster', 'BIRTHDAY' => '2000-03-01', 'EMAIL' => 'anna@example.ch',
            'STREET' => 'Dorfstrasse 12a', 'POSTCODE' => '8000', 'CITY' => 'Zürich', 'COUNTRY' => 'CHE',
            'AHVNR' => '756.1234.5678.90', 'TRIKOTNR' => '7']);
        $set(11, ['FIRST_NAME' => 'Lea', 'LAST_NAME' => 'Meier', 'BIRTHDAY' => '1990-05-05', 'EMAIL' => 'lea@example.ch', 'KASSIER' => '1']);
        $set(12, ['FIRST_NAME' => 'Beat', 'LAST_NAME' => 'Keller', 'EMAIL' => 'info@jensen.example', 'FIRMA' => 'Jensen AG']);
        $set(13, ['FIRST_NAME' => 'Nina', 'LAST_NAME' => 'Archiv', 'EMAIL' => 'nina@example.ch', 'ARCHIVIERT' => '2022-04-27']);
        $set(14, ['FIRST_NAME' => 'Mia', 'LAST_NAME' => 'Muster', 'BIRTHDAY' => $minorBirth, 'NAME_ELTERN' => 'Peter Muster',
            'EMAIL_ELTERN' => 'peter@example.ch', 'EINVERSTNDNIS_FOTO_UNTER_18' => '1']);
        $set(15, ['FIRST_NAME' => 'Ohne', 'LAST_NAME' => 'Mail']);

        $users = [];
        foreach ([10, 11, 12, 13, 14, 15, 16] as $id) {
            $users[] = ['usr_id' => $id, 'usr_valid' => 1];
        }

        $members = [
            ['mem_rol_id' => 9, 'mem_usr_id' => 10, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
            ['mem_rol_id' => 2, 'mem_usr_id' => 10, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
            ['mem_rol_id' => 9, 'mem_usr_id' => 11, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 1],
            ['mem_rol_id' => 3, 'mem_usr_id' => 11, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
            ['mem_rol_id' => 30, 'mem_usr_id' => 12, 'mem_begin' => '2020-01-01', 'mem_end' => '2027-01-31', 'mem_leader' => 0],
            ['mem_rol_id' => 30, 'mem_usr_id' => 13, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
            ['mem_rol_id' => 9, 'mem_usr_id' => 14, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
            ['mem_rol_id' => 2, 'mem_usr_id' => 15, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
            ['mem_rol_id' => 1, 'mem_usr_id' => 16, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
            ['mem_rol_id' => 9, 'mem_usr_id' => 16, 'mem_begin' => '2019-01-01', 'mem_end' => '2020-06-30', 'mem_leader' => 0],
        ];

        $cat = static fn (int $id, int $org, string $type, string $intern): array =>
            ['cat_id' => $id, 'cat_org_id' => $org, 'cat_type' => $type, 'cat_name_intern' => $intern];
        $role = static fn (int $id, int $cat, string $name): array =>
            ['rol_id' => $id, 'rol_cat_id' => $cat, 'rol_name' => $name, 'rol_valid' => 1];

        if ($withSponsors) {
            // 17: municipality president who is also an active team player; 18: personal sponsor without company.
            $set(17, ['FIRST_NAME' => 'Gerda', 'LAST_NAME' => 'Gemeinde', 'BIRTHDAY' => '1970-01-01', 'EMAIL' => 'gerda@example.ch']);
            $set(18, ['FIRST_NAME' => 'Paul', 'LAST_NAME' => 'Privat', 'EMAIL' => 'paul@example.ch']);
            $users[] = ['usr_id' => 17, 'usr_valid' => 1];
            $users[] = ['usr_id' => 18, 'usr_valid' => 1];
            array_push(
                $members,
                ['mem_rol_id' => 32, 'mem_usr_id' => 17, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
                ['mem_rol_id' => 2, 'mem_usr_id' => 17, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
                ['mem_rol_id' => 9, 'mem_usr_id' => 17, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
                ['mem_rol_id' => 33, 'mem_usr_id' => 18, 'mem_begin' => '2020-01-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
            );
        }

        $extraRoles = [];
        if ($withOther) {
            // 19: archived person without e-mail address; she was administrator and active member.
            $set(19, ['FIRST_NAME' => 'Alt', 'LAST_NAME' => 'Archiv', 'BIRTHDAY' => '1995-02-02', 'ARCHIVIERT' => '2021-04-30']);
            $users[] = ['usr_id' => 19, 'usr_valid' => 1];
            array_push(
                $members,
                ['mem_rol_id' => 1, 'mem_usr_id' => 19, 'mem_begin' => '2019-06-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
                ['mem_rol_id' => 2, 'mem_usr_id' => 19, 'mem_begin' => '2019-06-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
                ['mem_rol_id' => 40, 'mem_usr_id' => 10, 'mem_begin' => '2019-01-01', 'mem_end' => '2020-06-30', 'mem_leader' => 0],
                ['mem_rol_id' => 23, 'mem_usr_id' => 10, 'mem_begin' => '2022-05-01', 'mem_end' => '2023-04-30', 'mem_leader' => 0],
                ['mem_rol_id' => 24, 'mem_usr_id' => 11, 'mem_begin' => '2021-05-01', 'mem_end' => '9999-12-31', 'mem_leader' => 0],
            );
            $extraRoles = [$role(23, 7, 'Starters / Jun E'), $role(24, 5, 'Gönner'), $role(40, 5, 'Super-Mitglied')];
        }

        return new AdmidioMapper([
            'adm_users'       => $users,
            'adm_user_data'   => $data,
            'adm_user_fields' => $userFields,
            'adm_members'     => $members,
            'adm_categories'  => [
                $cat(4, 1, 'ROL', 'COMMON'), $cat(5, 1, 'ROL', 'GROUPS'), $cat(7, 1, 'ROL', 'TEAMS'),
                $cat(25, 1, 'ROL', 'MITGLIEDER'), $cat(18, 0, 'USF', 'VORSTAND'), $cat(1, 0, 'USF', 'BASIC_DATA'),
                $cat(20, 0, 'USF', 'ARCHIV'),
            ],
            'adm_roles'       => [
                $role(1, 4, 'Administrator'), $role(9, 7, 'NLB'), $role(2, 25, 'Aktivmitglied'),
                $role(3, 25, 'Vorstand'), $role(30, 5, 'Sponsor'), $role(32, 5, 'Gemeindepräsidenten'),
                $role(33, 5, 'Persönliche Sponsoren'), ...$extraRoles,
            ],
        ], new DateTimeImmutable(self::TODAY));
    }
}
