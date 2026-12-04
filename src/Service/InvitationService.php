<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\AccountTokenDao;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Issues and checks the invitation links with which a new person sets its own
 * password.
 *
 * A token is 256 bits of randomness, URL-safe encoded. Only its SHA-256 hash is
 * stored; the token itself is shown once, right after it was created. It is valid
 * for a limited time (default 48 hours) and can be used once. A person has at most
 * one open invitation: a new one makes the earlier ones invalid.
 */
final class InvitationService
{
    /** The token is valid. */
    public const VALID = 'valid';

    /** The token is older than its validity. */
    public const EXPIRED = 'expired';

    /** The token was already used. */
    public const USED = 'used';

    /** The token is unknown. */
    public const INVALID = 'invalid';

    /** Default validity of an invitation in hours. */
    public const DEFAULT_TTL_HOURS = 48;

    /** Days after which used and expired tokens are deleted. */
    private const KEEP_DAYS = 30;

    /**
     * @param AccountTokenDao $tokens   Data access for the tokens.
     * @param int             $ttlHours Validity of an invitation in hours.
     */
    public function __construct(
        private readonly AccountTokenDao $tokens,
        private readonly int $ttlHours = self::DEFAULT_TTL_HOURS,
    ) {
    }

    /**
     * Creates an invitation for a person; the earlier open invitations of the person end.
     *
     * @param string      $personId  Id of the invited person (UUID).
     * @param string|null $createdBy Id of the person that issues it (UUID).
     *
     * @return array{token: string, validUntil: DateTimeImmutable} The token in clear text (shown once) and its expiry.
     */
    public function issue(string $personId, ?string $createdBy): array
    {
        $now        = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $validUntil = $now->add(new DateInterval('PT' . max(1, $this->ttlHours) . 'H'));
        $token      = self::newToken();

        $this->tokens->purge($now->sub(new DateInterval('P' . self::KEEP_DAYS . 'D')));
        $this->tokens->discardOpen($personId, AccountTokenDao::PURPOSE_INVITATION);
        $this->tokens->add($personId, AccountTokenDao::PURPOSE_INVITATION, self::hash($token), $validUntil, $createdBy);

        return ['token' => $token, 'validUntil' => $validUntil];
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
        $record = $token === '' ? null : $this->tokens->findByHash(self::hash($token));
        if ($record === null || $record['purpose'] !== AccountTokenDao::PURPOSE_INVITATION) {
            return ['status' => self::INVALID, 'id' => null, 'personId' => null];
        }

        $status = match (true) {
            $record['usedAt'] !== null                                                   => self::USED,
            $record['validUntil'] <= new DateTimeImmutable('now', new DateTimeZone('UTC')) => self::EXPIRED,
            default                                                                      => self::VALID,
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
     * Describes the latest invitation of a person without the token.
     *
     * @param string $personId Id of the person (UUID).
     *
     * @return array{status: string, validUntil: string|null, createdAt: string|null, usedAt: string|null}
     *         `status` is `none` when the person has no invitation, otherwise `valid`, `expired` or `used`.
     */
    public function statusOf(string $personId): array
    {
        $record = $this->tokens->findLatest($personId, AccountTokenDao::PURPOSE_INVITATION);
        if ($record === null) {
            return ['status' => 'none', 'validUntil' => null, 'createdAt' => null, 'usedAt' => null];
        }
        $status = match (true) {
            $record['usedAt'] !== null                                                   => self::USED,
            $record['validUntil'] <= new DateTimeImmutable('now', new DateTimeZone('UTC')) => self::EXPIRED,
            default                                                                      => self::VALID,
        };

        return [
            'status'     => $status,
            'validUntil' => self::format($record['validUntil']),
            'createdAt'  => self::format($record['createdAt']),
            'usedAt'     => $record['usedAt'] === null ? null : self::format($record['usedAt']),
        ];
    }

    /**
     * Tells whether a person triggered an invitation of another person.
     *
     * @param string $personId  Id of the invited person (UUID).
     * @param string $createdBy Id of the person that issued it (UUID).
     *
     * @return bool True when `createdBy` issued an invitation for `personId`.
     */
    public function wasIssuedBy(string $personId, string $createdBy): bool
    {
        return $this->tokens->wasCreatedBy($personId, $createdBy);
    }

    /**
     * Creates a random URL-safe token.
     *
     * @return string The token (43 characters, 256 bits).
     */
    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /**
     * Hashes a token the way it is stored.
     *
     * @param string $token The token.
     *
     * @return string SHA-256 of the token (hex).
     */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Formats a moment for the API (ISO 8601, UTC).
     *
     * @param DateTimeImmutable $moment The moment.
     *
     * @return string E.g. `2026-12-06T10:15:00Z`.
     */
    public static function format(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
