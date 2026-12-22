<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Pdf\SimplePdf;
use Clubhuesli\Tests\Fake\InMemoryGroupDao;
use Clubhuesli\Tests\Fake\InMemoryMembershipDao;
use Clubhuesli\Tests\Fake\InMemorySeasonDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use PHPUnit\Framework\TestCase;

/**
 * Tests the PDF exports of a group: the member list and the data sheets of the players.
 */
final class GroupPdfExportTest extends TestCase
{
    private ApiKernel $kernel;

    protected function setUp(): void
    {
        $this->kernel = $this->kernelFor(Role::ADMIN);
        $this->kernel->handle(Request::create('POST', '/seasons', [
            'name' => 'Aktuell', 'startDate' => (new \DateTimeImmutable('-100 days'))->format('Y-m-d'),
            'endDate' => (new \DateTimeImmutable('+200 days'))->format('Y-m-d'),
        ]));
    }

    /**
     * The writer produces a valid file frame and measures and wraps text.
     */
    public function testWriterBuildsPdfAndWraps(): void
    {
        $pdf = new SimplePdf();
        $pdf->addPage();
        $pdf->text(10, 10, 'Grüezi (Test) \\ ä');
        $bytes = $pdf->output('Titel');

        self::assertStringStartsWith('%PDF-1.4', $bytes);
        self::assertStringEndsWith("%%EOF\n", $bytes);
        self::assertGreaterThan($pdf->width('i'), $pdf->width('W'));
        self::assertGreaterThan($pdf->width('Test'), $pdf->width('Test', 10, true));

        $lines = $pdf->wrap('Bahnhofstrasse 12 8000 Zürich', 25);
        self::assertGreaterThan(1, count($lines));
        foreach ($lines as $line) {
            self::assertLessThanOrEqual(25.0, $pdf->width($line));
        }
        self::assertSame(['a', 'b'], $pdf->wrap("a\nb", 100));
    }

    /**
     * The member list shows role / function, name, address, e-mail and phone; a minor without own data shows the guardians'.
     */
    public function testMemberListContainsTheColumns(): void
    {
        $team  = $this->post('/groups', ['name' => 'U17', 'groupType' => 'TEAM'])['group']['id'];
        $anna  = $this->post('/persons', [
            'personType' => 'NATURAL', 'teamMember' => true, 'firstName' => 'Anna', 'lastName' => 'Muster',
            'birthDate' => '1999-02-01', 'email' => 'anna@example.ch', 'phone' => '079 111 22 33',
            'address' => 'Bahnhofstrasse 1', 'zip' => '8000', 'city' => 'Zürich',
        ])['person']['id'];
        $this->post('/memberships', ['groupId' => $team, 'personId' => $anna, 'role' => 'COACH', 'function' => 'Headcoach']);

        $response = $this->kernel->handle(Request::create('GET', "/groups/{$team}/members.pdf"));
        self::assertSame(200, $response->getStatus());
        self::assertSame('application/pdf', $response->getHeaders()['Content-Type']);
        self::assertStringContainsString('attachment', $response->getHeaders()['Content-Disposition']);

        $text = self::textOf($response);
        foreach (['Mitgliederliste U17', 'Coach / Headcoach', 'Anna Muster', 'Bahnhofstrasse 1, 8000 Zürich', 'anna@example.ch', '079 111 22 33'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
    }

    /**
     * A data sheet holds name, address, birth date, phone, e-mail, J+S number and licence number of a player only.
     */
    public function testDataSheetOfAPlayer(): void
    {
        $team = $this->post('/groups', ['name' => 'U17', 'groupType' => 'TEAM'])['group']['id'];
        $make = fn (string $first, array $extra = []): string => $this->post('/persons', $extra + [
            'personType' => 'NATURAL', 'teamMember' => true, 'firstName' => $first, 'lastName' => 'Muster',
            'birthDate' => '1999-02-01', 'email' => strtolower($first) . '@example.ch',
        ])['person']['id'];
        $anna = $make('Anna', ['jsNumber' => 'JS-4711', 'licenseNumber' => 'L-9988', 'phone' => '079 111 22 33',
            'address' => 'Bahnhofstrasse 1', 'zip' => '8000', 'city' => 'Zürich']);
        $eva  = $make('Eva');
        $this->post('/memberships', ['groupId' => $team, 'personId' => $anna, 'role' => 'PLAYER']);
        $this->post('/memberships', ['groupId' => $team, 'personId' => $eva, 'role' => 'COACH']);

        $text = self::textOf($this->kernel->handle(Request::create('GET', "/groups/{$team}/datasheets.pdf")));
        foreach (['Datenblatt', 'Anna Muster', '01.02.1999', "Bahnhofstrasse 1\n", "PLZ, Ort\n8000 Zürich", '079 111 22 33', 'anna@example.ch', 'JS-4711', 'L-9988'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        self::assertStringNotContainsString('Eva Muster', $text, 'coaches get no data sheet');
        self::assertStringNotContainsString('Einverständnis Foto', $text, 'consent is only captured for minors');

        $single = self::textOf($this->kernel->handle(Request::create('GET', "/groups/{$team}/datasheets.pdf", [], ['personId' => $anna])));
        self::assertStringContainsString('Anna Muster', $single);
    }

    /**
     * The data sheet of a minor player also shows the guardians, an adult player has no such section.
     */
    public function testDataSheetOfAMinorShowsGuardians(): void
    {
        $team  = $this->post('/groups', ['name' => 'U14', 'groupType' => 'TEAM'])['group']['id'];
        $mother = $this->post('/persons', [
            'personType' => 'NATURAL', 'firstName' => 'Eva', 'lastName' => 'Klein', 'email' => 'eva@example.ch',
            'phone' => '078 555 66 77', 'address' => 'Dorfweg 3', 'zip' => '3000', 'city' => 'Bern',
        ])['person']['id'];
        $child  = $this->post('/persons', [
            'personType' => 'NATURAL', 'teamMember' => true, 'firstName' => 'Lea', 'lastName' => 'Klein',
            'birthDate' => (new \DateTimeImmutable('-12 years'))->format('Y-m-d'), 'guardianIds' => [$mother],
        ])['person']['id'];
        $adult  = $this->post('/persons', [
            'personType' => 'NATURAL', 'teamMember' => true, 'firstName' => 'Ida', 'lastName' => 'Gross',
            'birthDate' => '1995-01-01', 'email' => 'ida@example.ch',
        ])['person']['id'];
        $this->post('/memberships', ['groupId' => $team, 'personId' => $child, 'role' => 'PLAYER']);
        $this->post('/memberships', ['groupId' => $team, 'personId' => $adult, 'role' => 'PLAYER']);

        $text = self::textOf($this->kernel->handle(Request::create('GET', "/groups/{$team}/datasheets.pdf", [], ['personId' => $child])));
        foreach (['Lea Klein', 'Erziehungsberechtigte/r', 'Eva Klein', "Dorfweg 3\n", "3000 Bern\n", "Einverständnis Foto\nNein\n", '078 555 66 77', 'eva@example.ch'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        self::assertStringNotContainsString('(Eltern)', $text, 'the guardians have their own section');

        $adultText = self::textOf($this->kernel->handle(Request::create('GET', "/groups/{$team}/datasheets.pdf", [], ['personId' => $adult])));
        self::assertStringNotContainsString('Erziehungsberechtigte', $adultText);
    }

    /**
     * Data sheets exist for teams only; a coach without team may export nothing, not even the data sheets.
     */
    public function testRestrictions(): void
    {
        $group = $this->post('/groups', ['name' => 'Vorstand', 'groupType' => 'FUNCTIONARY'])['group']['id'];
        self::assertSame(200, $this->kernel->handle(Request::create('GET', "/groups/{$group}/members.pdf"))->getStatus());
        self::assertSame(409, $this->kernel->handle(Request::create('GET', "/groups/{$group}/datasheets.pdf"))->getStatus());

        $coach = $this->kernelFor(Role::COACH);
        self::assertSame(403, $coach->handle(Request::create('GET', "/groups/{$group}/members.pdf"))->getStatus());
        self::assertSame(403, $coach->handle(Request::create('GET', "/groups/{$group}/datasheets.pdf"))->getStatus());
    }

    /**
     * Creates a kernel with an in-memory database and a logged-in user.
     *
     * @param Role $role Role of the user.
     *
     * @return ApiKernel The kernel.
     */
    private function kernelFor(Role $role): ApiKernel
    {
        $users   = new InMemoryUserDao('staff@example.org', 'geheimes-pw-1234', $role);
        $session = new Session($users);
        $session->login($users->getUser());

        return new ApiKernel(
            new \Clubhuesli\Tests\Fake\InMemoryPersonDao(),
            $users,
            $session,
            new InMemorySeasonDao(),
            new InMemoryGroupDao(),
            new InMemoryMembershipDao(),
            accountTokenDao: new \Clubhuesli\Tests\Fake\InMemoryAccountTokenDao(),
            personNotificationDao: new \Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao(),
            auditLogDao: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(),
            registrationDao: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao(),
            authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(),
            refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao()
        );
    }

    /**
     * Sends a POST request as admin and returns the data.
     *
     * @param string               $path Path.
     * @param array<string, mixed> $body Body.
     *
     * @return array<string, mixed> The data of the response.
     */
    private function post(string $path, array $body): array
    {
        $response = $this->kernel->handle(Request::create('POST', $path, $body));
        self::assertSame(201, $response->getStatus(), (string) ($response->getData()['error'] ?? ''));

        return $response->getData();
    }

    /**
     * Returns the text drawn into a PDF response (all page streams, decompressed).
     *
     * @param Response $response The response.
     *
     * @return string The text of the page descriptions, UTF-8.
     */
    private static function textOf(Response $response): string
    {
        self::assertSame(200, $response->getStatus());
        $bytes = (string) $response->getData();
        self::assertStringStartsWith('%PDF', $bytes);
        $text = '';
        preg_match_all('/stream\n(.*?)\nendstream/s', $bytes, $streams);
        foreach ($streams[1] as $stream) {
            $content = @gzuncompress($stream);
            if ($content === false) {
                continue;
            }
            preg_match_all('/\((.*?)\) Tj/', $content, $strings);
            foreach ($strings[1] as $string) {
                $text .= mb_convert_encoding(stripcslashes($string), 'UTF-8', 'Windows-1252') . "\n";
            }
        }

        return $text;
    }
}
