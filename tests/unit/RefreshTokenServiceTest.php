<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Service\RefreshTokenService;
use Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao;
use PHPUnit\Framework\TestCase;

/**
 * Rotation, sliding lifetime, reuse detection and revoking of the refresh tokens.
 */
final class RefreshTokenServiceTest extends TestCase
{
    private const PERSON = '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';

    private InMemoryRefreshTokenDao $dao;

    private RefreshTokenService $service;

    protected function setUp(): void
    {
        $this->dao     = new InMemoryRefreshTokenDao();
        $this->service = new RefreshTokenService($this->dao);
    }

    public function testATokenIsExchangedForANewOneAndKeepsTheDataOfTheSignIn(): void
    {
        $first  = $this->service->issue(self::PERSON, 'passkey', 1000, 1000123, 5000);
        $result = $this->service->rotate($first, 5100);

        self::assertSame('ok', $result['status']);
        self::assertNotSame($first, $result['token']);
        self::assertSame([self::PERSON, 'passkey', 1000, 1000123], [$result['personId'], $result['method'], $result['loginAt'], $result['authMs']]);
        self::assertSame(1, $this->dao->countUsable(self::PERSON, 5100));
    }

    public function testTheLifetimeSlidesWithEveryUse(): void
    {
        $token = $this->service->issue(self::PERSON, 'password', 1, 1, 0);
        // Nine days later the token is still valid; the new one lives 10 days from then.
        $second = $this->service->rotate($token, 9 * 86400)['token'];
        self::assertSame('ok', $this->service->rotate($second, 18 * 86400)['status']);
    }

    public function testATokenExpiresTenDaysAfterItsLastUse(): void
    {
        $token = $this->service->issue(self::PERSON, 'password', 1, 1, 0);

        self::assertSame('invalid', $this->service->rotate($token, RefreshTokenService::LIFETIME_SECONDS)['status']);
    }

    public function testAnUnknownTokenIsInvalid(): void
    {
        self::assertSame('invalid', $this->service->rotate('gibt-es-nicht')['status']);
    }

    public function testTheSecondTabWithinFifteenSecondsGetsAnotherValidToken(): void
    {
        $token = $this->service->issue(self::PERSON, 'password', 1, 1, 100);
        $tabA  = $this->service->rotate($token, 200);
        $tabB  = $this->service->rotate($token, 200 + RefreshTokenService::GRACE_SECONDS);

        self::assertSame('ok', $tabB['status']);
        self::assertNotSame($tabA['token'], $tabB['token']);
        // Both tokens of the family work, nobody is signed out.
        self::assertSame('ok', $this->service->rotate($tabA['token'], 300)['status']);
        self::assertSame('ok', $this->service->rotate($tabB['token'], 300)['status']);
    }

    public function testAReusedTokenRevokesTheWholeFamily(): void
    {
        $token = $this->service->issue(self::PERSON, 'password', 1, 1, 100);
        $newer = $this->service->rotate($token, 200)['token'];

        $reuse = $this->service->rotate($token, 200 + RefreshTokenService::GRACE_SECONDS + 1);

        self::assertSame('reused', $reuse['status']);
        self::assertSame(self::PERSON, $reuse['personId']);
        // The thief and the owner both lose the access.
        self::assertSame('invalid', $this->service->rotate($newer, 300)['status']);
    }

    public function testAnotherFamilyIsNotAffectedByAReuse(): void
    {
        $phone  = $this->service->issue(self::PERSON, 'password', 1, 1, 100);
        $laptop = $this->service->issue(self::PERSON, 'password', 1, 1, 100);
        $this->service->rotate($phone, 200);
        $this->service->rotate($phone, 400);

        self::assertSame('ok', $this->service->rotate($laptop, 500)['status']);
    }

    public function testSigningOutRevokesTheFamily(): void
    {
        $token = $this->service->issue(self::PERSON, 'password', 1, 1, 100);
        $this->service->revoke($token, 150);

        self::assertSame('invalid', $this->service->rotate($token, 160)['status']);
    }

    public function testSigningOutEverywhereRevokesEveryFamilyOfTheAccount(): void
    {
        $phone  = $this->service->issue(self::PERSON, 'password', 1, 1, 100);
        $laptop = $this->service->issue(self::PERSON, 'passkey', 1, 1, 100);
        $this->service->revokeAllOf(self::PERSON, 150);

        self::assertSame('invalid', $this->service->rotate($phone, 160)['status']);
        self::assertSame('invalid', $this->service->rotate($laptop, 160)['status']);
    }

    public function testExpiredAndOldRevokedTokensAreDeleted(): void
    {
        $this->service->issue(self::PERSON, 'password', 1, 1, 0);
        $kept = $this->service->issue(self::PERSON, 'password', 1, 1, 900000);

        self::assertSame(1, $this->dao->deleteExpired(RefreshTokenService::LIFETIME_SECONDS + 1));
        self::assertSame('ok', $this->service->rotate($kept, 900001)['status']);
    }
}
