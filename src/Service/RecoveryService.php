<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\AccountTokenDao;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Issues and checks the links of «Zugang vergessen» with which a person sets a new password.
 *
 * Same rules as an invitation ({@see InvitationService}): 256 bits of randomness, only the SHA-256 hash is
 * stored, the link can be used once, and a person has at most one open link. It is valid for a short time only
 * (default 30 minutes).
 */
final class RecoveryService
{
    /** Default validity of a link in minutes. */
    public const DEFAULT_TTL_MINUTES = 30;

    /** Days after which used and expired tokens are deleted. */
    private const KEEP_DAYS = 30;

    /**
     * @param AccountTokenDao $tokens     Data access for the tokens.
     * @param int             $ttlMinutes Validity of a link in minutes.
     */
    public function __construct(
        private readonly AccountTokenDao $tokens,
        private readonly int $ttlMinutes = self::DEFAULT_TTL_MINUTES,
    ) {
    }

    /**
     * Creates a link for a person; earlier open links of the person end.
     *
     * @param string $personId Id of the person (UUID).
     *
     * @return string The token in clear text (it goes into the mail and is never stored).
     */
    public function issue(string $personId): string
    {
        $now        = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $validUntil = $now->add(new DateInterval('PT' . max(1, $this->ttlMinutes) . 'M'));
        $token      = InvitationService::newToken();

        $this->tokens->purge($now->sub(new DateInterval('P' . self::KEEP_DAYS . 'D')));
        $this->tokens->discardOpen($personId, AccountTokenDao::PURPOSE_RESET);
        $this->tokens->add($personId, AccountTokenDao::PURPOSE_RESET, InvitationService::hash($token), $validUntil, null);

        return $token;
    }

    /**
     * Checks a token.
     *
     * @param string $token The token from the link.
     *
     * @return array{status: string, id: string|null, personId: string|null}
     *         The status (`valid`, `expired`, `used` or `invalid`) and, for a known token, its id and person.
     */
    public function inspect(string $token): array
    {
        $record = $token === '' ? null : $this->tokens->findByHash(InvitationService::hash($token));
        if ($record === null || $record['purpose'] !== AccountTokenDao::PURPOSE_RESET) {
            return ['status' => InvitationService::INVALID, 'id' => null, 'personId' => null];
        }

        $status = match (true) {
            $record['usedAt'] !== null                                                   => InvitationService::USED,
            $record['validUntil'] <= new DateTimeImmutable('now', new DateTimeZone('UTC')) => InvitationService::EXPIRED,
            default                                                                      => InvitationService::VALID,
        };

        return ['status' => $status, 'id' => $record['id'], 'personId' => $record['personId']];
    }

    /**
     * Uses a token up. Only one of several simultaneous calls succeeds.
     *
     * @param string $id Id of the token.
     *
     * @return bool True when this call used the token.
     */
    public function consume(string $id): bool
    {
        return $this->tokens->markUsed($id);
    }

    /**
     * Makes a token usable again after its redemption failed.
     *
     * @param string $id Id of the token.
     */
    public function release(string $id): void
    {
        $this->tokens->release($id);
    }

    /**
     * Gives the validity of a link in minutes (for the text of the mail).
     *
     * @return int The minutes.
     */
    public function ttlMinutes(): int
    {
        return max(1, $this->ttlMinutes);
    }
}
