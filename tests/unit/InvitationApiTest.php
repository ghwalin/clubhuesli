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
use PHPUnit\Framework\TestCase;

/**
 * The endpoints of the invitation link.
 */
final class InvitationApiTest extends TestCase
{
    /** @var InMemoryPersonDao Persons. */
    private InMemoryPersonDao $personDao;

    /** @var InMemoryUserDao Accounts. */
    private InMemoryUserDao $userDao;

    /** @var InMemoryAccountTokenDao Tokens. */
    private InMemoryAccountTokenDao $tokens;

    protected function setUp(): void
    {
        $this->personDao = new InMemoryPersonDao();
        $this->userDao   = new InMemoryUserDao();
        $this->tokens    = new InMemoryAccountTokenDao();
    }

    /**
     * Builds a kernel for an account, or for nobody.
     *
     * @param Role|null $role Role of the logged-in account; null = nobody is logged in.
     */
    private function kernel(?Role $role): ApiKernel
    {
        $users   = $role === null ? $this->userDao : new InMemoryUserDao('staff@example.org', 'geheim1234', $role);
        $session = new Session($users);
        if ($role !== null) {
            $session->login($users->getUser());
        }
        $this->userDao = $users;

        return new ApiKernel(
            $this->personDao,
            $users,
            $session,
            new InMemorySeasonDao(),
            new InMemoryGroupDao(),
            new InMemoryMembershipDao(),
            accountTokenDao: $this->tokens
        );
    }

    /**
     * Captures a person and returns the response.
     *
     * @param ApiKernel            $kernel The kernel.
     * @param array<string, mixed> $extra  Attributes that replace the defaults.
     */
    private function capture(ApiKernel $kernel, array $extra = []): Response
    {
        return $kernel->handle(Request::create('POST', '/persons', $extra + [
            'personType' => 'NATURAL', 'firstName' => 'Anna', 'lastName' => 'Muster', 'email' => 'anna@muster.ch',
        ]));
    }

    private static function tokenOf(Response $response): string
    {
        $link = (string) $response->getData()['invitation']['link'];

        return substr($link, strpos($link, '?einladung=') + strlen('?einladung='));
    }

    public function testCapturingAPersonReturnsTheLinkOnce(): void
    {
        $admin    = $this->kernel(Role::ADMIN);
        $response = $this->capture($admin);

        self::assertSame(201, $response->getStatus());
        self::assertSame('valid', $response->getData()['invitation']['status']);
        self::assertStringContainsString('?einladung=', $response->getData()['invitation']['link']);

        $id     = (string) $response->getData()['person']['id'];
        $status = $admin->handle(Request::create('GET', '/persons/' . $id . '/invitation'));
        self::assertSame(200, $status->getStatus());
        self::assertStringNotContainsString(self::tokenOf($response), (string) json_encode($status->getData()));
    }

    public function testTheLinkUsesTheConfiguredApplicationAddress(): void
    {
        \Clubhuesli\Config::set(['app' => ['url' => 'https://club.example.org/']]);
        try {
            $response = $this->capture($this->kernel(Role::ADMIN));
        } finally {
            \Clubhuesli\Config::set(null);
        }

        self::assertStringStartsWith('https://club.example.org/?einladung=', $response->getData()['invitation']['link']);
    }

    public function testCompletingSetsThePasswordLogsInAndUsesTheLinkUp(): void
    {
        $created = $this->capture($this->kernel(Role::ADMIN));
        $token   = self::tokenOf($created);
        $visitor = $this->kernel(null);

        $done = $visitor->handle(Request::create('POST', '/auth/invitation/complete', [
            'token' => $token, 'password' => 'geheim4321', 'passwordRepeat' => 'geheim4321',
        ]));

        self::assertSame(200, $done->getStatus());
        self::assertSame('Anna Muster', $done->getData()['user']['displayName']);
        self::assertSame([], $done->getData()['user']['roles']);
        self::assertSame(200, $visitor->handle(Request::create('GET', '/me/profile'))->getStatus());
        $account = $this->userDao->findByEmail('anna@muster.ch')[0];
        self::assertTrue($account->verifyPassword('geheim4321'));
        self::assertNotSame('geheim4321', $account->getPasswordHash());
        self::assertSame('used', $visitor->handle(Request::create('POST', '/auth/invitation/check', ['token' => $token]))->getData()['status']);

        $again = $visitor->handle(Request::create('POST', '/auth/invitation/complete', [
            'token' => $token, 'password' => 'anderes5678', 'passwordRepeat' => 'anderes5678',
        ]));
        self::assertSame(410, $again->getStatus());
        self::assertTrue($this->userDao->findByEmail('anna@muster.ch')[0]->verifyPassword('geheim4321'));
    }

    public function testAnInvalidTokenGetsTheSameAnswerWhateverItLooksLike(): void
    {
        $visitor = $this->kernel(null);
        $this->capture($this->kernel(Role::ADMIN));
        $visitor = $this->kernel(null);

        foreach (['', 'abc', str_repeat('x', 43)] as $token) {
            $response = $visitor->handle(Request::create('POST', '/auth/invitation/complete', [
                'token' => $token, 'password' => 'geheim4321', 'passwordRepeat' => 'geheim4321',
            ]));
            self::assertSame(404, $response->getStatus());
            self::assertSame('Dieser Einladungslink ist ungültig.', $response->getData()['error']);
        }
    }

    public function testWeakOrDifferentPasswordsKeepTheLinkValid(): void
    {
        $token   = self::tokenOf($this->capture($this->kernel(Role::ADMIN)));
        $visitor = $this->kernel(null);
        $post    = static fn (string $password, string $repeat): Response => $visitor->handle(
            Request::create('POST', '/auth/invitation/complete', ['token' => $token, 'password' => $password, 'passwordRepeat' => $repeat])
        );

        self::assertSame('Passwort: mindestens 8 Zeichen', $post('kurz', 'kurz')->getData()['error']);
        self::assertSame('Die Passwörter stimmen nicht überein', $post('geheim4321', 'geheim0000')->getData()['error']);
        self::assertSame('valid', $visitor->handle(Request::create('POST', '/auth/invitation/check', ['token' => $token]))->getData()['status']);
        self::assertSame(200, $post('geheim4321', 'geheim4321')->getStatus());
    }

    public function testACoachCapturesAPersonButSeesNothingElse(): void
    {
        $coach    = $this->kernel(Role::COACH);
        $response = $this->capture($coach);
        $id       = (string) $response->getData()['person']['id'];

        self::assertSame(201, $response->getStatus());
        self::assertArrayNotHasKey('ahvNumber', $response->getData()['person']);
        self::assertSame(403, $coach->handle(Request::create('GET', '/persons'))->getStatus());
        self::assertSame(403, $coach->handle(Request::create('GET', '/persons/' . $id))->getStatus());
        self::assertSame(403, $coach->handle(Request::create('PUT', '/persons/' . $id, ['personType' => 'NATURAL', 'firstName' => 'Anna', 'lastName' => 'Muster', 'email' => 'anna@muster.ch']))->getStatus());
        self::assertSame(403, $coach->handle(Request::create('DELETE', '/persons/' . $id))->getStatus());
        self::assertSame(201, $coach->handle(Request::create('POST', '/persons/' . $id . '/invitation'))->getStatus());
    }

    public function testACoachHasNoAccessToInvitationsOfOtherPersons(): void
    {
        $id = (string) $this->capture($this->kernel(Role::ADMIN))->getData()['person']['id'];

        $coach = $this->kernel(Role::COACH);

        self::assertSame(403, $coach->handle(Request::create('POST', '/persons/' . $id . '/invitation'))->getStatus());
        self::assertSame(403, $coach->handle(Request::create('GET', '/persons/' . $id . '/invitation'))->getStatus());
    }

    public function testNobodyLoggedInGetsA401(): void
    {
        $id      = (string) $this->capture($this->kernel(Role::ADMIN))->getData()['person']['id'];
        $visitor = $this->kernel(null);

        self::assertSame(401, $visitor->handle(Request::create('POST', '/persons/' . $id . '/invitation'))->getStatus());
        self::assertSame(401, $visitor->handle(Request::create('GET', '/persons/' . $id . '/invitation'))->getStatus());
        self::assertSame(401, $this->capture($visitor)->getStatus());
    }

    public function testALegalPersonGetsNoInvitation(): void
    {
        $admin    = $this->kernel(Role::ADMIN);
        $response = $admin->handle(Request::create('POST', '/persons', [
            'personType' => 'LEGAL', 'name' => 'Jensen AG', 'contactFirstName' => 'Beat', 'contactLastName' => 'Keller',
            'email' => 'info@jensen.ch',
        ]));
        $id = (string) $response->getData()['person']['id'];

        self::assertSame(201, $response->getStatus());
        self::assertArrayNotHasKey('invitation', $response->getData());
        self::assertSame(422, $admin->handle(Request::create('POST', '/persons/' . $id . '/invitation'))->getStatus());
    }

    public function testAnExpiredLinkIsRefusedWithAHint(): void
    {
        $created = $this->capture($this->kernel(Role::ADMIN));
        $this->tokens->age((string) $created->getData()['person']['id'], 49);

        $response = $this->kernel(null)->handle(Request::create('POST', '/auth/invitation/complete', [
            'token' => self::tokenOf($created), 'password' => 'geheim4321', 'passwordRepeat' => 'geheim4321',
        ]));

        self::assertSame(410, $response->getStatus());
        self::assertSame('Dieser Einladungslink ist abgelaufen. Bitte fordern Sie einen neuen Link an.', $response->getData()['error']);
    }
}
