<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Tests\Fake\InMemoryAccountTokenDao;
use Clubhuesli\Tests\Fake\InMemoryGroupDao;
use Clubhuesli\Tests\Fake\InMemoryMembershipDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemorySeasonDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Tests the role finance («Rolle Finanzen»): contact details and groups of all persons, read only.
 */
final class FinanceRoleApiTest extends TestCase
{
    /** Keys finance gets for every person. */
    private const VISIBLE = [
        'id', 'personType', 'personTypeLabel', 'displayName', 'firstName', 'lastName', 'name', 'contactFirstName',
        'contactLastName', 'contactName', 'email', 'address', 'zip', 'city', 'country',
    ];

    private InMemoryUserDao $userDao;

    private Session $session;

    private ApiKernel $kernel;

    private string $playerId;

    private string $sponsorId;

    private string $groupId;

    /**
     * As admin: a season, a child group of «Verein», a minor player in it and a sponsor. Then finance logs in.
     */
    protected function setUp(): void
    {
        $this->userDao = new InMemoryUserDao();
        $this->session = new Session($this->userDao);
        $this->session->login($this->userDao->getUser());
        $this->kernel = new ApiKernel(
            new InMemoryPersonDao(),
            $this->userDao,
            $this->session,
            new InMemorySeasonDao(),
            new InMemoryGroupDao(),
            new InMemoryMembershipDao(),
            accountTokenDao: new InMemoryAccountTokenDao(),
            eventDao: new \Clubhuesli\Tests\Fake\InMemoryTeamEventDao(),
            participationDao: new \Clubhuesli\Tests\Fake\InMemoryParticipationDao(),
            personNotificationDao: new \Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao(),
            auditLogDao: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(),
            registrationDao: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao(),
            authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(),
            refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao(),
            helperAssignmentTypeDao: new \Clubhuesli\Tests\Fake\InMemoryHelperAssignmentTypeDao(),
            helperEventDao: new \Clubhuesli\Tests\Fake\InMemoryHelperEventDao(),
            cashDao: new \Clubhuesli\Tests\Fake\InMemoryCashDao()
        );

        $season = $this->send('POST', '/seasons', [
            'name'      => 'Aktuell',
            'startDate' => (new DateTimeImmutable('-100 days'))->format('Y-m-d'),
            'endDate'   => (new DateTimeImmutable('+200 days'))->format('Y-m-d'),
        ])->getData()['season'];
        $parent = $this->send('POST', '/groups', ['name' => 'Verein', 'groupType' => 'OTHER'])->getData()['group']['id'];
        $this->groupId = $this->send('POST', '/groups', ['name' => 'Gönner', 'groupType' => 'OTHER'])->getData()['group']['id'];
        self::assertSame(200, $this->send('POST', "/groups/{$parent}/children", ['childId' => $this->groupId])->getStatus());

        $this->playerId = $this->send('POST', '/persons', [
            'personType' => 'NATURAL', 'teamMember' => true, 'firstName' => 'Anna', 'lastName' => 'Muster',
            'birthDate' => (new DateTimeImmutable('-30 years'))->format('Y-m-d'), 'email' => 'anna@example.ch',
            'phone' => '+41 79 111 22 33', 'address' => 'Dorfstrasse 1', 'zip' => '8000', 'city' => 'Zürich',
            'ahvNumber' => '756.1234.5678.97', 'note' => 'geheim', 'personNumber' => '10023',
        ])->getData()['person']['id'];
        $this->sponsorId = $this->send('POST', '/persons', [
            'personType' => 'LEGAL', 'name' => 'Jensen AG', 'contactFirstName' => 'Beat',
            'contactLastName' => 'Keller', 'email' => 'info@jensen.ch', 'support' => 'Trikots',
        ])->getData()['person']['id'];
        $membership = $this->send('POST', '/memberships', [
            'groupId' => $this->groupId, 'personId' => $this->playerId, 'seasonId' => $season['id'],
        ]);
        self::assertSame(201, $membership->getStatus());

        $this->loginAs(Role::FINANCE);
    }

    public function testListShowsContactDetailsAndGroupsOfAllPersonsOnly(): void
    {
        $persons = array_column($this->send('GET', '/persons')->getData()['persons'], null, 'displayName');

        self::assertArrayHasKey('Anna Muster', $persons);
        self::assertArrayHasKey('Jensen AG', $persons);
        foreach ($persons as $person) {
            self::assertSame([], array_values(array_diff(array_keys($person), [...self::VISIBLE, 'active', 'groups'])));
        }
        self::assertSame(['Gönner', 'Verein'], $persons['Anna Muster']['groups']);
        self::assertSame('Beat Keller', $persons['Jensen AG']['contactName']);
    }

    public function testSearchDoesNotReachHiddenFields(): void
    {
        $response = $this->kernel->handle(Request::create('GET', '/persons', [], ['search' => '10023']));

        self::assertCount(count($this->send('GET', '/persons')->getData()['persons']), $response->getData()['persons']);
    }

    public function testDetailShowsContactDetailsOnly(): void
    {
        $person = $this->send('GET', "/persons/{$this->playerId}")->getData()['person'];

        self::assertSame('Dorfstrasse 1', $person['address']);
        self::assertSame([], array_values(array_diff(array_keys($person), self::VISIBLE)));
    }

    public function testGroupMembershipsAreReadable(): void
    {
        $memberships = $this->send('GET', "/persons/{$this->playerId}/memberships")->getData()['memberships'];

        self::assertSame(['Gönner', 'Verein'], array_column($memberships, 'groupName'));
        self::assertSame(
            ['groupName', 'roleLabel', 'seasonName', 'seasonStart', 'isCurrentSeason', 'entryDate', 'exitDate'],
            array_keys($memberships[0])
        );
        self::assertTrue($memberships[0]['isCurrentSeason']);
    }

    public function testEveryChangeIsForbidden(): void
    {
        $requests = [
            ['POST', '/persons', ['personType' => 'NATURAL', 'firstName' => 'Neu', 'lastName' => 'Person']],
            ['PUT', "/persons/{$this->playerId}", ['firstName' => 'Berta']],
            ['DELETE', "/persons/{$this->sponsorId}", []],
            ['PUT', "/persons/{$this->playerId}/guardians", ['guardianIds' => []]],
            ['GET', "/persons/{$this->playerId}/account", []],
            ['PUT', "/persons/{$this->playerId}/account", ['roles' => ['admin']]],
            ['POST', "/persons/{$this->playerId}/invitation", []],
            ['POST', "/persons/{$this->playerId}/leave-club", []],
            ['POST', '/memberships', ['groupId' => $this->groupId, 'personId' => $this->sponsorId]],
        ];
        foreach ($requests as [$method, $path, $body]) {
            self::assertSame(403, $this->send($method, $path, $body)->getStatus(), "$method $path");
        }
    }

    public function testCoachWithFinanceGetsNoCoachFieldsForOtherTeams(): void
    {
        $this->loginAs(Role::COACH, Role::FINANCE);

        $person = $this->send('GET', "/persons/{$this->playerId}")->getData()['person'];

        self::assertArrayNotHasKey('phone', $person);
        self::assertArrayNotHasKey('birthDate', $person);
    }

    public function testOfficeCannotGiveTheRoleButAdminCan(): void
    {
        $this->loginAs(Role::OFFICE);
        self::assertSame(403, $this->send('PUT', "/persons/{$this->playerId}/account", ['roles' => ['finance']])->getStatus());

        $this->loginAs(Role::ADMIN);
        $response = $this->send('PUT', "/persons/{$this->playerId}/account", ['roles' => ['finance']]);
        self::assertSame(200, $response->getStatus());
        self::assertSame(['Finanzen'], $response->getData()['account']['roleLabels']);
    }

    public function testFinanceNeedsAStrongLogin(): void
    {
        self::assertTrue($this->userDao->getUser()->requiresStrongLogin());
    }

    private function loginAs(Role ...$roles): void
    {
        $user = $this->userDao->getUser();
        $user->setRoles($roles);
        $this->userDao->save($user);
        $this->session->login($user);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function send(string $method, string $path, array $body = []): Response
    {
        return $this->kernel->handle(Request::create($method, $path, $body));
    }

    /**
     * The J+S coordinator may see the AHV number, but has no access to the person endpoints yet.
     */
    public function testJsCoordinatorHasNoAccessToPersonData(): void
    {
        self::assertFalse(Role::JS_COORDINATOR->mayManagePersons());
        self::assertFalse(Role::JS_COORDINATOR->mayCapturePersons());
        self::assertFalse(Role::JS_COORDINATOR->mayReadContacts());
        self::assertTrue(Role::JS_COORDINATOR->maySeeAhvNumber());

        $this->loginAs(Role::JS_COORDINATOR);
        self::assertSame(403, $this->send('GET', '/persons')->getStatus());
        self::assertSame(403, $this->send('GET', "/persons/{$this->playerId}")->getStatus());
    }

}
