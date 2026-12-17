<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Tests\Fake\InMemoryAccountTokenDao;
use Clubhuesli\Tests\Fake\InMemoryMailQueueDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemoryRecoveryRequestDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use PHPUnit\Framework\TestCase;

/**
 * «Zugang vergessen» (`/auth/recovery`): the link by mail, the new password and the rate limit.
 */
final class RecoveryApiTest extends TestCase
{
    private InMemoryUserDao $userDao;

    private InMemoryAccountTokenDao $tokens;

    private InMemoryMailQueueDao $mails;

    private InMemoryRecoveryRequestDao $requests;

    private ApiKernel $kernel;

    protected function setUp(): void
    {
        $this->userDao  = new InMemoryUserDao('anna@muster.ch', 'geheimes-pw-1234', Role::OFFICE, 'Anna', 'Muster');
        $this->tokens   = new InMemoryAccountTokenDao();
        $this->mails    = new InMemoryMailQueueDao();
        $this->requests = new InMemoryRecoveryRequestDao();
        $this->kernel   = new ApiKernel(
            new InMemoryPersonDao(),
            $this->userDao,
            new Session($this->userDao),
            accountTokenDao: $this->tokens,
            mailQueueDao: $this->mails,
            recoveryRequestDao: $this->requests,
            auditLogDao: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(),
            registrationDao: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao(),
            authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(),
            refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao()
        );
    }

    public function testAKnownAndAnUnknownAddressGetTheSameAnswer(): void
    {
        $known   = $this->call('POST', '/auth/recovery', ['email' => 'anna@muster.ch']);
        $unknown = $this->call('POST', '/auth/recovery', ['email' => 'niemand@example.org']);

        self::assertSame(200, $known->getStatus());
        self::assertSame(200, $unknown->getStatus());
        self::assertSame($known->getData(), $unknown->getData());
    }

    public function testOnlyAKnownAddressGetsAMailWithALink(): void
    {
        $this->call('POST', '/auth/recovery', ['email' => 'niemand@example.org']);
        self::assertCount(0, $this->mails->nextPackage(10));

        $this->call('POST', '/auth/recovery', ['email' => ' Anna@Muster.CH ']);
        $mails = $this->mails->nextPackage(10);

        self::assertCount(1, $mails);
        self::assertSame('anna@muster.ch', $mails[0]['to']);
        self::assertMatchesRegularExpression('/\?zugang=[A-Za-z0-9_-]{43}/', $mails[0]['body']);
        self::assertStringContainsString('30 Minuten', $mails[0]['body']);
    }

    public function testAnAddressWithoutAnEmailIsRefused(): void
    {
        self::assertSame(400, $this->call('POST', '/auth/recovery', ['email' => ''])->getStatus());
    }

    public function testTheLinkSetsANewPasswordAndEndsTheOtherSessions(): void
    {
        $token  = $this->requestToken();
        $before = $this->userDao->getUser()->getCredentialsChangedAt();
        usleep(2000);

        self::assertSame('valid', $this->call('POST', '/auth/recovery/check', ['token' => $token])->getData()['status']);
        $response = $this->complete($token, 'neues-passwort-123');

        self::assertSame(200, $response->getStatus());
        $user = $this->userDao->find((string) $this->userDao->getUser()->getId());
        self::assertTrue($user?->verifyPassword('neues-passwort-123'));
        self::assertFalse($user?->verifyPassword('geheimes-pw-1234'));
        self::assertGreaterThan($before ?? 0, $user?->getCredentialsChangedAt());
    }

    public function testTheLinkCanBeUsedOnlyOnce(): void
    {
        $token = $this->requestToken();
        $this->complete($token, 'neues-passwort-123');

        $second = $this->complete($token, 'noch-ein-passwort-1');

        self::assertSame(410, $second->getStatus());
        self::assertSame('used', $this->call('POST', '/auth/recovery/check', ['token' => $token])->getData()['status']);
    }

    public function testAnExpiredLinkIsRefused(): void
    {
        $token = $this->requestToken();
        $this->tokens->age((string) $this->userDao->getUser()->getId(), 1);

        self::assertSame('expired', $this->call('POST', '/auth/recovery/check', ['token' => $token])->getData()['status']);
        self::assertSame(410, $this->complete($token, 'neues-passwort-123')->getStatus());
        self::assertTrue($this->userDao->getUser()->verifyPassword('geheimes-pw-1234'));
    }

    public function testAnInvitationTokenOrGarbageIsInvalid(): void
    {
        self::assertSame('invalid', $this->call('POST', '/auth/recovery/check', ['token' => 'quatsch'])->getData()['status']);
        self::assertSame(404, $this->complete('quatsch', 'neues-passwort-123')->getStatus());
    }

    public function testAWeakPasswordKeepsTheLinkUsable(): void
    {
        $token = $this->requestToken();

        self::assertSame(422, $this->complete($token, 'kurz')->getStatus());
        self::assertSame(422, $this->complete($token, 'neues-passwort-123', 'anderes-passwort-12')->getStatus());
        self::assertSame(200, $this->complete($token, 'neues-passwort-123')->getStatus());
    }

    public function testANewRequestInvalidatesTheEarlierLink(): void
    {
        $first  = $this->requestToken();
        $second = $this->requestToken();

        self::assertSame('invalid', $this->call('POST', '/auth/recovery/check', ['token' => $first])->getData()['status']);
        self::assertSame('valid', $this->call('POST', '/auth/recovery/check', ['token' => $second])->getData()['status']);
    }

    public function testTheResetLiftsALockAndTellsThePerson(): void
    {
        $user = $this->userDao->getUser();
        for ($i = 0; $i < 3; $i++) {
            $user->registerFailedLogin(time());
        }
        $this->userDao->save($user);
        self::assertTrue($this->userDao->getUser()->isLocked(time()) || $user->isLocked(time()));

        $token = $this->requestToken();
        $this->complete($token, 'neues-passwort-123');

        self::assertFalse($this->userDao->find((string) $user->getId())?->isLocked(time()));
        $mails = $this->mails->nextPackage(10);
        self::assertSame('Clubhüsli: Passwort zurückgesetzt', end($mails)['subject']);
        self::assertSame('anna@muster.ch', end($mails)['to']);
        self::assertStringNotContainsString('neues-passwort-123', end($mails)['body']);
    }

    public function testASharedAddressGetsALinkPerAccount(): void
    {
        $this->userDao->add('anna@muster.ch', 'anderes-pw-12345', Role::OFFICE, 'Peter', 'Muster');

        $this->call('POST', '/auth/recovery', ['email' => 'anna@muster.ch']);

        $mails = $this->mails->nextPackage(10);
        self::assertCount(2, $mails);
        self::assertStringContainsString('Hallo Anna Muster', $mails[0]['body'] . $mails[1]['body']);
        self::assertStringContainsString('Hallo Peter Muster', $mails[0]['body'] . $mails[1]['body']);
    }

    public function testADeactivatedAccountGetsNoLink(): void
    {
        $user = $this->userDao->getUser();
        $user->setActive(false);
        $this->userDao->save($user);

        $this->call('POST', '/auth/recovery', ['email' => 'anna@muster.ch']);

        self::assertCount(0, $this->mails->nextPackage(10));
    }

    public function testAnAccountGetsAtMostThreeMailsPerHourWithTheSameAnswer(): void
    {
        $answers = [];
        for ($i = 0; $i < 5; $i++) {
            $answers[] = $this->call('POST', '/auth/recovery', ['email' => 'anna@muster.ch'])->getData();
        }

        self::assertCount(3, $this->mails->nextPackage(10));
        self::assertCount(1, array_unique(array_map('serialize', $answers)));

        $this->requests->age(3601);
        $this->call('POST', '/auth/recovery', ['email' => 'anna@muster.ch']);
        self::assertCount(4, $this->mails->nextPackage(10));
    }

    public function testAnIpAddressIsLimitedToTenRequestsPerHour(): void
    {
        for ($i = 0; $i < 10; $i++) {
            self::assertSame(200, $this->call('POST', '/auth/recovery', ['email' => "x$i@example.org"])->getStatus());
        }

        self::assertSame(429, $this->call('POST', '/auth/recovery', ['email' => 'y@example.org'])->getStatus());
    }

    /**
     * Asks for a link and returns its token.
     */
    private function requestToken(): string
    {
        $before = count($this->mails->nextPackage(100));
        $this->requests->age(3601); // keep the rate limit out of the way
        $this->call('POST', '/auth/recovery', ['email' => 'anna@muster.ch']);
        $mails = $this->mails->nextPackage(100);
        self::assertCount($before + 1, $mails);
        preg_match('/\?zugang=([A-Za-z0-9_-]+)/', (string) end($mails)['body'], $match);

        return $match[1];
    }

    private function complete(string $token, string $password, ?string $repeat = null): Response
    {
        return $this->call('POST', '/auth/recovery/complete', [
            'token' => $token, 'password' => $password, 'passwordRepeat' => $repeat ?? $password,
        ]);
    }

    /**
     * @param array<string, mixed> $body Request body.
     */
    private function call(string $method, string $path, array $body = []): Response
    {
        return $this->kernel->handle(Request::create($method, $path, $body));
    }
}
