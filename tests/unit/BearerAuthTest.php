<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Jwt;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Tests\Fake\InMemoryAuditLogDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemoryRegistrationDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use PHPUnit\Framework\TestCase;

/**
 * Identity from the access token (header `Authorization: Bearer`), step 1 of the stateless authentication.
 */
final class BearerAuthTest extends TestCase
{
    private const SECRET = 'abcdefghijklmnopqrstuvwxyz0123456789';

    private InMemoryUserDao $userDao;

    protected function setUp(): void
    {
        $this->userDao = new InMemoryUserDao('anna@muster.ch', 'geheimes-pw-1234', [], 'Anna', 'Muster');
    }

    public function testTheLoginReturnsAnAccessTokenThatIdentifiesTheNextRequest(): void
    {
        $login = $this->kernel()->handle(Request::create('POST', '/auth/login', [
            'email' => 'anna@muster.ch', 'password' => 'geheimes-pw-1234', 'firstName' => 'Anna', 'lastName' => 'Muster',
        ]));

        self::assertSame(200, $login->getStatus());
        self::assertSame(600, $login->getData()['expiresIn']);

        // A new kernel and session: nothing but the token tells who calls.
        $me       = $this->me($this->kernel(), $login->getData()['accessToken']);

        self::assertSame(200, $me->getStatus());
        self::assertSame('anna@muster.ch', $me->getData()['user']['email']);
    }

    public function testWithoutTokenAndWithoutSessionTheRequestIsAnonymous(): void
    {
        self::assertSame(401, $this->me($this->kernel(), null)->getStatus());
    }

    public function testAForgedOrExpiredTokenIsRefused(): void
    {
        $id      = $this->userDao->getUser()->getId();
        $jwt     = new Jwt(self::SECRET);
        $expired = $jwt->encode(['sub' => $id, 'iat' => time() - 700, 'exp' => time() - 100, 'atm' => 1]);
        $foreign = (new Jwt(strrev(self::SECRET)))->encode(['sub' => $id, 'iat' => time(), 'exp' => time() + 100, 'atm' => 1]);

        self::assertSame(401, $this->me($this->kernel(), $expired)->getStatus());
        self::assertSame(401, $this->me($this->kernel(), $foreign)->getStatus());
        self::assertSame(401, $this->me($this->kernel(), 'kein-token')->getStatus());
    }

    public function testATokenIssuedBeforeACredentialChangeIsRefused(): void
    {
        $id = $this->userDao->getUser()->getId();
        $issued  = (int) (microtime(true) * 1000) - 1000;
        $old     = (new Jwt(self::SECRET))->encode(['sub' => $id, 'iat' => time(), 'exp' => time() + 100, 'atm' => $issued]);
        self::assertSame(200, $this->me($this->kernel(), $old)->getStatus());
        $this->userDao->getUser()->touchCredentials();

        self::assertSame(401, $this->me($this->kernel(), $old)->getStatus());
    }

    public function testADeactivatedAccountIsRefusedEvenWithAValidToken(): void
    {
        $id    = $this->userDao->getUser()->getId();
        $token = (new Jwt(self::SECRET))->encode(['sub' => $id, 'iat' => time(), 'exp' => time() + 100, 'atm' => (int) (microtime(true) * 1000)]);
        $this->userDao->getUser()->setActive(false);

        self::assertSame(401, $this->me($this->kernel(), $token)->getStatus());
    }

    public function testAnInvalidTokenOverridesAnExistingSession(): void
    {
        $kernel = $this->kernel();
        $kernel->handle(Request::create('POST', '/auth/login', [
            'email' => 'anna@muster.ch', 'password' => 'geheimes-pw-1234', 'firstName' => 'Anna', 'lastName' => 'Muster',
        ]));

        self::assertSame(200, $this->me($kernel, null)->getStatus());
        self::assertSame(401, $this->me($kernel, 'kein-token')->getStatus());
    }

    private function me(ApiKernel $kernel, ?string $token): Response
    {
        return $kernel->handle(Request::create('GET', '/auth/me', authorization: $token === null ? null : 'Bearer ' . $token));
    }

    private function kernel(): ApiKernel
    {
        return new ApiKernel(
            new InMemoryPersonDao(),
            $this->userDao,
            new Session($this->userDao, new Jwt(self::SECRET)),
            auditLogDao: new InMemoryAuditLogDao(),
            registrationDao: new InMemoryRegistrationDao(),
            authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(),
            refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao()
        );
    }
}
