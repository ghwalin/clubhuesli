<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Service\InvitationService;
use Clubhuesli\Tests\Fake\InMemoryAccountTokenDao;
use Clubhuesli\Uuid;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Creating and checking the tokens of the invitation links.
 */
final class InvitationServiceTest extends TestCase
{
    /** @var InMemoryAccountTokenDao The tokens. */
    private InMemoryAccountTokenDao $tokens;

    /** @var InvitationService The service under test. */
    private InvitationService $service;

    /** @var string Id of the invited person. */
    private string $personId;

    protected function setUp(): void
    {
        $this->tokens   = new InMemoryAccountTokenDao();
        $this->service  = new InvitationService($this->tokens);
        $this->personId = Uuid::generate();
    }

    public function testTokenIsLongRandomAndUrlSafe(): void
    {
        $first  = InvitationService::newToken();
        $second = InvitationService::newToken();

        self::assertNotSame($first, $second);
        self::assertSame(43, strlen($first), '256 bits, base64url without padding');
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $first);
    }

    public function testOnlyTheHashIsStored(): void
    {
        $issued = $this->service->issue($this->personId, null);

        self::assertNull($this->tokens->findByHash($issued['token']), 'the token itself is not stored');
        $record = $this->tokens->findByHash(InvitationService::hash($issued['token']));
        self::assertNotNull($record);
        self::assertSame(hash('sha256', $issued['token']), $record['tokenHash']);
        self::assertSame($this->personId, $record['personId']);
    }

    public function testAnInvitationIsValidForFortyEightHours(): void
    {
        $issued = $this->service->issue($this->personId, null);
        $hours  = ($issued['validUntil']->getTimestamp() - time()) / 3600;

        self::assertEqualsWithDelta(48.0, $hours, 0.01);
    }

    public function testTheValidityIsConfigurable(): void
    {
        $issued = (new InvitationService($this->tokens, 2))->issue($this->personId, null);

        self::assertEqualsWithDelta(2.0, ($issued['validUntil']->getTimestamp() - time()) / 3600, 0.01);
    }

    public function testAFreshTokenIsValidAndKnowsItsPerson(): void
    {
        $issued = $this->service->issue($this->personId, null);
        $check  = $this->service->inspect($issued['token']);

        self::assertSame(InvitationService::VALID, $check['status']);
        self::assertSame($this->personId, $check['personId']);
    }

    public function testUnknownAndEmptyTokensAreInvalid(): void
    {
        $this->service->issue($this->personId, null);

        self::assertSame(InvitationService::INVALID, $this->service->inspect('gibt-es-nicht')['status']);
        self::assertSame(InvitationService::INVALID, $this->service->inspect('')['status']);
        self::assertNull($this->service->inspect('gibt-es-nicht')['personId'], 'nothing is revealed about unknown tokens');
    }

    public function testATokenExpiresAfterFortyEightHours(): void
    {
        $issued = $this->service->issue($this->personId, null);

        $this->tokens->age($this->personId, 47);
        self::assertSame(InvitationService::VALID, $this->service->inspect($issued['token'])['status']);

        $this->tokens->age($this->personId, 2);
        self::assertSame(InvitationService::EXPIRED, $this->service->inspect($issued['token'])['status']);
    }

    public function testATokenCanBeUsedOnlyOnce(): void
    {
        $issued = $this->service->issue($this->personId, null);
        $id     = (string) $this->service->inspect($issued['token'])['id'];

        self::assertTrue($this->service->consume($id));
        self::assertFalse($this->service->consume($id), 'a second use fails');
        self::assertSame(InvitationService::USED, $this->service->inspect($issued['token'])['status']);
    }

    public function testAReleasedTokenWorksAgain(): void
    {
        $issued = $this->service->issue($this->personId, null);
        $id     = (string) $this->service->inspect($issued['token'])['id'];
        $this->service->consume($id);

        $this->service->release($id);

        self::assertSame(InvitationService::VALID, $this->service->inspect($issued['token'])['status']);
    }

    public function testANewInvitationInvalidatesTheEarlierOnes(): void
    {
        $first  = $this->service->issue($this->personId, null);
        $second = $this->service->issue($this->personId, null);

        self::assertSame(InvitationService::INVALID, $this->service->inspect($first['token'])['status']);
        self::assertSame(InvitationService::VALID, $this->service->inspect($second['token'])['status']);
        self::assertSame(1, $this->tokens->countOpen($this->personId));
    }

    public function testInvitationsOfOtherPersonsStayValid(): void
    {
        $other  = Uuid::generate();
        $first  = $this->service->issue($this->personId, null);
        $second = $this->service->issue($other, null);

        self::assertSame(InvitationService::VALID, $this->service->inspect($first['token'])['status']);
        self::assertSame(InvitationService::VALID, $this->service->inspect($second['token'])['status']);
    }

    public function testTheStatusNeverContainsTheToken(): void
    {
        self::assertSame('none', $this->service->statusOf($this->personId)['status']);

        $issued = $this->service->issue($this->personId, null);
        $status = $this->service->statusOf($this->personId);

        self::assertSame('valid', $status['status']);
        self::assertStringNotContainsString($issued['token'], (string) json_encode($status));
        self::assertNull($status['usedAt']);

        $this->service->consume((string) $this->service->inspect($issued['token'])['id']);
        self::assertSame('used', $this->service->statusOf($this->personId)['status']);
    }

    public function testExpiredTokensShowAsExpiredInTheStatus(): void
    {
        $this->service->issue($this->personId, null);
        $this->tokens->age($this->personId, 49);

        self::assertSame('expired', $this->service->statusOf($this->personId)['status']);
    }

    public function testItRemembersWhoIssuedAnInvitation(): void
    {
        $coach = Uuid::generate();
        $this->service->issue($this->personId, $coach);

        self::assertTrue($this->service->wasIssuedBy($this->personId, $coach));
        self::assertFalse($this->service->wasIssuedBy($this->personId, Uuid::generate()));
    }

    public function testMomentsAreFormattedInUtc(): void
    {
        $moment = new DateTimeImmutable('2026-12-06 11:15:00', new DateTimeZone('Europe/Zurich'));

        self::assertSame('2026-12-06T10:15:00Z', InvitationService::format($moment));
    }
}
