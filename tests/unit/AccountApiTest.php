<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Tests\Fake\InMemoryAccountTokenDao;
use Clubhuesli\Tests\Fake\InMemoryGroupDao;
use Clubhuesli\Tests\Fake\InMemoryMembershipDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemorySeasonDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use PHPUnit\Framework\TestCase;

/**
 * Assigning roles to persons through `/persons/{id}/account`.
 */
final class AccountApiTest extends TestCase
{
    private InMemoryUserDao $userDao;

    private InMemoryPersonDao $personDao;

    private ApiKernel $kernel;

    /** @var string Id of a natural person that has no account. */
    private string $personId;

    /**
     * Builds a kernel with a logged-in admin and one person.
     */
    protected function setUp(): void
    {
        $this->personDao = new InMemoryPersonDao();
        $this->userDao   = new InMemoryUserDao();
        $session         = new Session($this->userDao);
        $session->login($this->userDao->getUser());
        $this->kernel = new ApiKernel(
            $this->personDao,
            $this->userDao,
            $session,
            new InMemorySeasonDao(),
            new InMemoryGroupDao(),
            new InMemoryMembershipDao(),
            accountTokenDao: new InMemoryAccountTokenDao(),
            personNotificationDao: new \Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao(),
            auditLogDao: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(),
            registrationDao: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao(),
            authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(),
            refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao()
        );

        $created        = $this->kernel->handle(Request::create('POST', '/persons', [
            'personType' => 'NATURAL', 'firstName' => 'Anna', 'lastName' => 'Muster', 'email' => 'anna@muster.ch',
        ]));
        $this->personId = (string) $created->getData()['person']['id'];
    }

    public function testAdminAssignsARoleAndAPassword(): void
    {
        $response = $this->put(['roles' => ['office'], 'password' => 'geheimes-pw-1234']);

        self::assertSame(200, $response->getStatus());
        self::assertSame(['office'], $response->getData()['account']['roles']);
        self::assertTrue($response->getData()['account']['hasPassword']);
        self::assertArrayNotHasKey('passwordHash', $response->getData()['account']);
        self::assertTrue($this->userDao->find($this->personId)?->verifyPassword('geheimes-pw-1234'));
    }

    public function testPasswordIsKeptWhenTheFieldIsEmpty(): void
    {
        $this->put(['roles' => ['office'], 'password' => 'geheimes-pw-1234']);
        $this->put(['roles' => ['admin'], 'password' => '']);

        self::assertSame([Role::ADMIN], $this->userDao->find($this->personId)?->getRoles());
        self::assertTrue($this->userDao->find($this->personId)?->verifyPassword('geheimes-pw-1234'));
    }

    /**
     * Taking the last role away keeps the account: password and basic access stay.
     */
    public function testTakingAllRolesAwayKeepsTheAccount(): void
    {
        $this->put(['roles' => ['office'], 'password' => 'geheimes-pw-1234']);
        $response = $this->put(['roles' => []]);

        self::assertSame(200, $response->getStatus());
        self::assertSame([], $response->getData()['account']['roles']);
        self::assertTrue($response->getData()['account']['hasPassword']);
        $user = $this->userDao->find($this->personId);
        self::assertNotNull($user);
        self::assertSame([], $user->getRoles());
        self::assertTrue($user->verifyPassword('geheimes-pw-1234'));
        self::assertTrue($user->isActive());
    }

    /**
     * The role coach needs a team assignment as coach in the current season.
     */
    public function testCoachWithoutTeamAssignmentIsRefused(): void
    {
        $response = $this->put(['roles' => ['coach'], 'password' => 'geheimes-pw-1234']);

        self::assertSame(422, $response->getStatus());
        self::assertSame(
            'Für die Rolle Coach braucht die Person mindestens eine Teamzuordnung als Coach',
            $response->getData()['error']
        );
        self::assertNull($this->userDao->find($this->personId));
    }

    /**
     * Without a role the account of a person with a password still has the basic access
     * but no permission for the roles' functions.
     */
    public function testAccountWithoutRoleCanBeFound(): void
    {
        $this->put(['roles' => [], 'password' => 'geheimes-pw-1234']);

        self::assertNotNull($this->userDao->find($this->personId));
    }

    public function testUnlinkingTheMicrosoftAccount(): void
    {
        $this->put(['roles' => ['office']]);
        $user = $this->userDao->find($this->personId);
        $user->setExternalId('oid-1');
        $this->userDao->save($user);

        $before = $this->get();
        $after  = $this->put(['roles' => ['office'], 'unlinkMicrosoft' => true]);

        self::assertTrue($before->getData()['account']['microsoftLinked']);
        self::assertFalse($after->getData()['account']['microsoftLinked']);
    }

    public function testAPersonCanHaveSeveralRoles(): void
    {
        $response = $this->put(['roles' => ['office', 'admin', 'office'], 'password' => 'geheimes-pw-1234']);

        self::assertSame(200, $response->getStatus());
        self::assertSame(['admin', 'office'], $response->getData()['account']['roles']);
        self::assertSame([Role::ADMIN, Role::OFFICE], $this->userDao->find($this->personId)?->getRoles());
        self::assertCount(8, $response->getData()['availableRoles']);
    }

    public function testASingleRoleCanBeRemovedAgain(): void
    {
        $this->put(['roles' => ['admin', 'office'], 'password' => 'geheimes-pw-1234']);
        $response = $this->put(['roles' => ['office']]);

        self::assertSame(['office'], $response->getData()['account']['roles']);
        self::assertTrue($this->userDao->find($this->personId)?->verifyPassword('geheimes-pw-1234'));
    }

    public function testRolesMustBeAList(): void
    {
        self::assertSame(422, $this->put(['roles' => 'admin'])->getStatus());
    }

    public function testUnknownRoleIsRefused(): void
    {
        self::assertSame(422, $this->put(['roles' => ['coach']])->getStatus());
    }

    public function testTheLastActiveAdminCannotBeDemotedOrDeactivated(): void
    {
        // Two admins: the person may be demoted again.
        $this->put(['roles' => ['admin'], 'password' => 'geheimes-pw-1234']);
        self::assertSame(200, $this->put(['roles' => ['office']])->getStatus());

        // The person becomes the only active admin (the initial admin is removed).
        $this->put(['roles' => ['admin']]);
        $this->userDao->remove((string) $this->userDao->getUser()->getId());

        $session = new Session($this->userDao);
        $session->login($this->userDao->find($this->personId));
        $kernel = new ApiKernel($this->personDao, $this->userDao, $session, personNotificationDao: new \Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao(), auditLogDao: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(), registrationDao: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao(), authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(), refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao());
        $personId = $this->personId;
        $put      = static fn (array $body): Response => $kernel->handle(Request::create('PUT', '/persons/' . $personId . '/account', $body));

        $demote = $put(['roles' => ['office']]);
        self::assertSame(422, $demote->getStatus());
        self::assertSame('Es muss mindestens ein aktiver Admin bleiben', $demote->getData()['error']);
        self::assertSame(422, $put(['roles' => ['admin'], 'active' => false])->getStatus());
        self::assertSame(422, $put(['roles' => []])->getStatus());
        self::assertSame([Role::ADMIN], $this->userDao->find($this->personId)?->getRoles());
    }

    public function testOfficeGivesCoordinatorRoleAndKeepsTheOtherRoles(): void
    {
        $this->put(['roles' => ['admin'], 'password' => 'geheimes-pw-1234']);
        $office  = new InMemoryUserDao('office@example.org', 'geheimes-pw-1234', Role::OFFICE);
        $account = $this->userDao->findPerson($this->personId);
        self::assertNotNull($account);
        $office->save($account);
        $session = new Session($office);
        $session->login($office->getUser());
        $kernel = new ApiKernel($this->personDao, $office, $session, personNotificationDao: new \Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao(), auditLogDao: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(), registrationDao: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao(), authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(), refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao());
        $url    = '/persons/' . $this->personId . '/account';
        $put    = static fn (array $body): Response => $kernel->handle(Request::create('PUT', $url, $body));

        $shown = $kernel->handle(Request::create('GET', $url))->getData();
        self::assertSame(['coach', 'sports_manager', 'helper_coordinator'], array_column($shown['availableRoles'], 'value'));
        self::assertFalse($shown['canManageAccount']);

        // The role admin stays, whether the request names it or not.
        self::assertSame(['admin', 'helper_coordinator'], $put(['roles' => ['helper_coordinator']])->getData()['account']['roles']);
        self::assertSame(['admin'], $put(['roles' => []])->getData()['account']['roles']);

        self::assertSame(403, $put(['roles' => ['office']])->getStatus());
        foreach (['password' => 'anderes-pw-12345', 'active' => false, 'unlinkMicrosoft' => true] as $key => $value) {
            self::assertSame(403, $put(['roles' => [], $key => $value])->getStatus());
        }
        self::assertTrue($office->find($this->personId)?->verifyPassword('geheimes-pw-1234'));
    }

    public function testNobodyLoggedInIsRefused(): void
    {
        $users  = new InMemoryUserDao();
        $kernel = new ApiKernel(new InMemoryPersonDao(), $users, new Session($users), personNotificationDao: new \Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao(), auditLogDao: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(), registrationDao: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao(), authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(), refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao());

        self::assertSame(401, $kernel->handle(Request::create('GET', '/persons/' . $this->personId . '/account'))->getStatus());
    }

    public function testAnUnknownPersonIsNotFound(): void
    {
        $response = $this->kernel->handle(Request::create('GET', '/persons/018f0000-0000-7000-8000-00000000ffff/account'));

        self::assertSame(404, $response->getStatus());
    }

    /**
     * @param array<string, mixed> $body Body of the request.
     */
    private function put(array $body): Response
    {
        return $this->kernel->handle(Request::create('PUT', '/persons/' . $this->personId . '/account', $body));
    }

    private function get(): Response
    {
        return $this->kernel->handle(Request::create('GET', '/persons/' . $this->personId . '/account'));
    }
}
