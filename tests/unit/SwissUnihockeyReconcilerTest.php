<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Import\SwissUnihockeyReconciler;
use Clubhuesli\Model\License;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Tests the comparison of the swiss unihockey export with the persons.
 */
final class SwissUnihockeyReconcilerTest extends TestCase
{
    private const HEADER = "Lizenznr.;Anrede;Nachname;Vorname;Geburtsdatum;Lizenz;E-Mail;Erziehungsberechtigte;Strasse;Adresszusatz;PLZ;Ort;Land;Stammdatenvalidierung\n";

    /**
     * Guardians are split at separators; the e-mail address sits in brackets.
     */
    public function testParseGuardians(): void
    {
        self::assertSame(
            [['name' => 'Eva Muster', 'email' => 'eva@example.ch'], ['name' => 'Hans Muster', 'email' => null]],
            SwissUnihockeyReconciler::parseGuardians('Eva Muster (eva@example.ch); Hans Muster')
        );
        self::assertSame([], SwissUnihockeyReconciler::parseGuardians(''));
    }

    /**
     * The CSV is read with `;`, a BOM and Windows-1252.
     */
    public function testReadsCsv(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'su');
        file_put_contents($path, "\xEF\xBB\xBF" . mb_convert_encoding(self::HEADER . "1;Frau;Müller;Anna;01.02.2010;Neue Lizenz;;;;;;;\n", 'Windows-1252', 'UTF-8'));
        $rows = SwissUnihockeyReconciler::readFile($path);
        unlink($path);

        self::assertSame('Müller', $rows[0]['Nachname']);
        self::assertSame('01.02.2010', $rows[0]['Geburtsdatum']);
    }

    /**
     * A missing player and her guardian are created; a second child reuses the guardian.
     */
    public function testCreatesPlayerAndGuardian(): void
    {
        $dao  = new InMemoryPersonDao();
        $sync = new SwissUnihockeyReconciler($dao, new DateTimeImmutable('2026-12-01'));
        $rows = SwissUnihockeyReconciler::parseCsv(
            self::HEADER
            . "100;Frau;Muster;Anna;01.02.2014;Neue Lizenz;;Eva Muster (eva@example.ch);Bahnhofstrasse 1;;8000;Zürich;Schweiz;OK\n"
            . "101;Frau;Muster;Lea;05.06.2012;Transfer;;Eva Muster (eva@example.ch);Bahnhofstrasse 1;;8000;Zürich;Schweiz;OK\n"
        );

        $first = $sync->plan($rows[0]);
        self::assertTrue($first['create']);
        self::assertSame([], $first['errors']);
        self::assertSame('create', $first['guardians'][0]['action']);
        $sync->apply($first);

        $second = $sync->plan($rows[1]);
        self::assertSame('link', $second['guardians'][0]['action']);
        $sync->apply($second);

        $players = array_filter($dao->findAll(), static fn ($p): bool => $p instanceof TeamMember);
        self::assertCount(2, $players);
        foreach ($players as $player) {
            self::assertSame('Eva Muster', $dao->findGuardiansOf($player->getId())[0]->getDisplayName());
        }
        self::assertSame('Bahnhofstrasse 1', array_values(array_filter($dao->findAll(), static fn ($p): bool => $p instanceof TeamMember && $p->getLicenseNumber() === '100'))[0]->getAddress());
    }

    /**
     * Differences of an existing player are listed; licence stays when set, empty export values change nothing.
     */
    public function testProposesCorrections(): void
    {
        $dao    = new InMemoryPersonDao();
        $player = new TeamMember();
        $player->setFirstName('Anna');
        $player->setLastName('Muster');
        $player->setBirthDate('2000-02-01');
        $player->setEmail('alt@example.ch');
        $player->setAddress('Alte Strasse 2');
        $player->setZip('8000');
        $player->setCity('Zürich');
        $player->setLicense(License::TRANSFER);
        $dao->save($player);

        $sync = new SwissUnihockeyReconciler($dao, new DateTimeImmutable('2026-12-01'));
        $plan = $sync->plan(SwissUnihockeyReconciler::parseCsv(
            self::HEADER . "100;Frau;Muster;Anna;01.02.2000;Neue Lizenz;neu@example.ch;;Neue Strasse 5;;8001;Zürich;Schweiz;OK\n"
        )[0]);

        self::assertFalse($plan['create']);
        self::assertEqualsCanonicalizing(['licenseNumber', 'email', 'address', 'zip'], array_column($plan['changes'], 'field'));
        self::assertSame('neu@example.ch', $plan['fields']['email']);
        self::assertArrayNotHasKey('license', $plan['fields']);
        self::assertNotSame([], $plan['notes']);

        $sync->apply($plan);
        $stored = $dao->find($player->getId());
        self::assertSame('Neue Strasse 5', $stored->getAddress());
        self::assertSame('100', $stored->getLicenseNumber());
        self::assertSame(License::TRANSFER, $stored->getLicense());
    }

    /**
     * Identical data gives an empty proposal.
     */
    public function testNoDifference(): void
    {
        $dao    = new InMemoryPersonDao();
        $player = new TeamMember();
        $player->setFirstName('Anna');
        $player->setLastName('Muster');
        $player->setBirthDate('2000-02-01');
        $player->setEmail('anna@example.ch');
        $dao->save($player);

        $plan = (new SwissUnihockeyReconciler($dao))->plan(SwissUnihockeyReconciler::parseCsv(
            self::HEADER . ";Frau;MUSTER;anna;01.02.2000;;ANNA@example.ch;;;;;;;\n"
        )[0]);

        self::assertTrue($plan['empty']);
    }
}
