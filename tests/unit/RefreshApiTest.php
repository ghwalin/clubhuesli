<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Jwt;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Tests\Fake\InMemoryAuditLogDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao;
use Clubhuesli\Tests\Fake\InMemoryRegistrationDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use PHPUnit\Framework\TestCase;

/**
 * `POST /auth/refresh`, `/auth/logout` and `/auth/logout/all`: renewal with the cookie, rotation and sign-out.
 */
final class RefreshApiTest extends TestCase
{
    private const SECRET = 'abcdefghijklmnopqrstuvwxyz0123456789';

    private InMemoryUserDao $userDao;

    private InMemoryRefreshTokenDao $tokens;

    private InMemoryAuditLogDao $audit;

    protected function setUp(): void
    {
        $this->userDao = new InMemoryUserDao('anna@muster.ch', 'geheimes-pw-1234', [], 'Anna', 'Muster');
        $this->tokens  = new InMemoryRefreshTokenDao();
        $this->audit   = new InMemoryAuditLogDao();
    }

    public function testTheLoginSetsTheRefreshCookieWithTheRightFlagsAndPath(): void
    {
        $cookie = $this->login()->getCookies()['refresh_token'];

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $cookie['value']);
        self::assertSame('/api/auth', $cookie['path']);
        self::assertSame('Strict', $cookie['samesite']);
        self::assertEqualsWithDelta(time() + 864000, $cookie['expires'], 5);
    }

    public function testTheCookiePathFollowsTheConfiguredApplicationPath(): void
    {
        \Clubhuesli\Config::set(['auth' => ['cookie_path' => '/clubhuesli/public/']]);
        try {
            self::assertSame('/clubhuesli/public/api/auth', $this->login()->getCookies()['refresh_token']['path']);
        } finally {
            \Clubhuesli\Config::set(null);
        }
    }

    public function testRefreshGivesANewAccessTokenAndRotatesTheCookie(): void
    {
        $login   = $this->login();
        $refresh = $this->refresh($login->getCookies()['refresh_token']['value']);

        self::assertSame(200, $refresh->getStatus());
        self::assertSame('anna@muster.ch', $refresh->getData()['user']['email']);
        self::assertSame(600, $refresh->getData()['expiresIn']);
        self::assertNotSame($login->getCookies()['refresh_token']['value'], $refresh->getCookies()['refresh_token']['value']);

        // The new access token identifies a request without any session.
        $me = $this->kernel()->handle(Request::create('GET', '/auth/me', authorization: 'Bearer ' . $refresh->getData()['accessToken']));
        self::assertSame(200, $me->getStatus());
    }

    public function testRefreshWithoutCookieOrWithAnUnknownCookieIs401AndDeletesTheCookie(): void
    {
        foreach ([null, 'gibt-es-nicht'] as $token) {
            $response = $this->refresh($token);

            self::assertSame(401, $response->getStatus());
            self::assertSame('', $response->getCookies()['refresh_token']['value']);
        }
    }

    public function testRefreshNeedsTheCustomHeaderAndAMatchingOrigin(): void
    {
        $token = $this->login()->getCookies()['refresh_token']['value'];

        $withoutHeader = $this->kernel()->handle(Request::create('POST', '/auth/refresh', cookies: ['refresh_token' => $token]));
        $foreignOrigin = $this->refresh($token, ['origin' => 'https://evil.example', 'host' => 'clubadmin.example']);
        $ownOrigin     = $this->refresh($token, ['origin' => 'https://clubadmin.example', 'host' => 'clubadmin.example']);

        self::assertSame(403, $withoutHeader->getStatus());
        self::assertSame(403, $foreignOrigin->getStatus());
        self::assertSame(200, $ownOrigin->getStatus());
    }

    public function testTwoTabsRefreshingTogetherStaySignedIn(): void
    {
        $token = $this->login()->getCookies()['refresh_token']['value'];

        self::assertSame(200, $this->refresh($token)->getStatus());
        self::assertSame(200, $this->refresh($token)->getStatus());
    }

    public function testAReusedTokenSignsOutTheFamilyAndIsLogged(): void
    {
        $token = $this->login()->getCookies()['refresh_token']['value'];
        $newer = $this->refresh($token)->getCookies()['refresh_token']['value'];
        $this->tokens->ageRotations(60);

        self::assertSame(401, $this->refresh($token)->getStatus());
        self::assertSame(401, $this->refresh($newer)->getStatus());
        self::assertSame('token_reuse', $this->audit->find(null, null, 'token_reuse')[0]['kind']);
    }

    public function testLogoutRevokesTheRefreshTokenOfThisDevice(): void
    {
        $token  = $this->login()->getCookies()['refresh_token']['value'];
        $other  = $this->login()->getCookies()['refresh_token']['value'];
        $logout = $this->kernel()->handle(Request::create('POST', '/auth/logout', cookies: ['refresh_token' => $token], headers: ['X-Requested-With' => 'x']));

        self::assertSame(204, $logout->getStatus());
        self::assertSame('', $logout->getCookies()['refresh_token']['value']);
        self::assertSame(401, $this->refresh($token)->getStatus());
        self::assertSame(200, $this->refresh($other)->getStatus());
    }

    public function testLogoutWithoutTheCustomHeaderIsRefused(): void
    {
        $token = $this->login()->getCookies()['refresh_token']['value'];

        self::assertSame(403, $this->kernel()->handle(Request::create('POST', '/auth/logout', cookies: ['refresh_token' => $token]))->getStatus());
        self::assertSame(200, $this->refresh($token)->getStatus());
    }

    public function testLogoutOnAllDevicesRevokesEveryTokenAndIsLogged(): void
    {
        $phone  = $this->login()->getCookies()['refresh_token']['value'];
        $laptop = $this->login();
        $access = $laptop->getData()['accessToken'];

        $all      = $this->kernel()->handle(Request::create('POST', '/auth/logout/all', authorization: 'Bearer ' . $access, headers: ['X-Requested-With' => 'x']));

        self::assertSame(204, $all->getStatus());
        self::assertSame(401, $this->refresh($phone)->getStatus());
        self::assertSame(401, $this->refresh($laptop->getCookies()['refresh_token']['value'])->getStatus());
        self::assertCount(1, $this->audit->find(null, null, 'logout_all'));
    }

    public function testLogoutOnAllDevicesNeedsASignIn(): void
    {
        self::assertSame(401, $this->kernel()->handle(Request::create('POST', '/auth/logout/all', headers: ['X-Requested-With' => 'x']))->getStatus());
    }

    public function testADeactivatedAccountCannotRefresh(): void
    {
        $token = $this->login()->getCookies()['refresh_token']['value'];
        $user = $this->userDao->find((string) $this->userDao->getUser()->getId());
        $user->setActive(false);
        $this->userDao->save($user);

        self::assertSame(401, $this->refresh($token)->getStatus());
    }

    public function testChangedCredentialsEndTheSignInOnOtherDevices(): void
    {
        $token = $this->login()->getCookies()['refresh_token']['value'];
        usleep(2000);
        $user = $this->userDao->find((string) $this->userDao->getUser()->getId());
        $user->touchCredentials();
        $this->userDao->save($user);

        self::assertSame(401, $this->refresh($token)->getStatus());
    }

    public function testChangingThePasswordSignsOutTheOtherDevicesButKeepsThisOne(): void
    {
        $phone  = $this->login()->getCookies()['refresh_token']['value'];
        $laptop = $this->login();

        $change   = $this->kernel()->handle(Request::create('PUT', '/me/password', [
            'currentPassword' => 'geheimes-pw-1234', 'newPassword' => 'neues-passwort-5678', 'newPasswordRepeat' => 'neues-passwort-5678',
        ], authorization: 'Bearer ' . $laptop->getData()['accessToken']));

        self::assertSame(200, $change->getStatus());
        self::assertNotEmpty($change->getData()['accessToken']);
        self::assertSame(401, $this->refresh($phone)->getStatus());
        self::assertSame(401, $this->refresh($laptop->getCookies()['refresh_token']['value'])->getStatus());
        self::assertSame(200, $this->refresh($change->getCookies()['refresh_token']['value'])->getStatus());
    }

    /**
     * @param string|null           $token   Value of the cookie.
     * @param array<string, string> $headers More headers.
     */
    private function refresh(?string $token, array $headers = []): Response
    {
        return $this->kernel()->handle(Request::create(
            'POST',
            '/auth/refresh',
            cookies: $token === null ? [] : ['refresh_token' => $token],
            headers: $headers + ['X-Requested-With' => 'x']
        ));
    }

    private function login(): Response
    {

        return $this->kernel()->handle(Request::create('POST', '/auth/login', [
            'email' => 'anna@muster.ch', 'password' => 'geheimes-pw-1234', 'firstName' => 'Anna', 'lastName' => 'Muster',
        ]));
    }

    private function kernel(): ApiKernel
    {
        return new ApiKernel(
            new InMemoryPersonDao(),
            $this->userDao,
            new Session($this->userDao, new Jwt(self::SECRET)),
            auditLogDao: $this->audit,
            registrationDao: new InMemoryRegistrationDao(),
            // Without it the notifications about changed credentials would be queued in the real database.
            mailQueueDao: new \Clubhuesli\Tests\Fake\InMemoryMailQueueDao(),
            refreshTokenDao: $this->tokens
        );
    }
}
