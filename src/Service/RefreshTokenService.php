<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Auth\MicrosoftOAuth;
use Clubhuesli\Dao\RefreshTokenDao;

/**
 * Issues and rotates the refresh tokens of the stateless authentication.
 *
 * A refresh token is valid for 10 days after its last use (sliding). Every use exchanges it for a new one (rotation).
 * Presenting an already exchanged token again is a sign of theft and revokes the whole family, unless it happens
 * within 15 seconds (a second tab that refreshes at the same moment): then it receives one more token of the family.
 */
final class RefreshTokenService
{
    /** Seconds a refresh token is valid after it was issued. */
    public const LIFETIME_SECONDS = 864000;

    /** Seconds in which an exchanged token may be presented again without raising an alarm. */
    public const GRACE_SECONDS = 15;

    /**
     * @param RefreshTokenDao $tokens Data access for refresh tokens.
     */
    public function __construct(private readonly RefreshTokenDao $tokens)
    {
    }

    /**
     * Starts a new family for a sign-in.
     *
     * @param string   $personId Id of the person.
     * @param string   $method   `password`, `passkey` or `microsoft`.
     * @param int      $loginAt  Unix time of the sign-in.
     * @param int      $authMs   Milliseconds of the sign-in.
     * @param int|null $now      Current time; defaults to now.
     *
     * @return string The token (clear text, for the cookie).
     */
    public function issue(string $personId, string $method, int $loginAt, int $authMs, ?int $now = null): string
    {
        return $this->create(bin2hex(random_bytes(16)), $personId, $method, $loginAt, $authMs, $now ?? time());
    }

    /**
     * Exchanges a token for a new one.
     *
     * @param string   $token The token from the cookie.
     * @param int|null $now   Current time; defaults to now.
     *
     * @return array{status: string, token?: string, personId?: string, familyId?: string, method?: string, loginAt?: int, authMs?: int}
     *         `status` is `ok` (with the new token and the data of the sign-in), `invalid` (unknown, expired or revoked)
     *         or `reused` (an exchanged token came back too late; the family is revoked, `personId` says whose).
     */
    public function rotate(string $token, ?int $now = null): array
    {
        $now  = $now ?? time();
        $hash = self::hash($token);
        $row  = $this->tokens->find($hash);
        if ($row === null || $row['revokedAt'] !== null || $row['expiresAt'] <= $now) {
            return ['status' => 'invalid'];
        }
        $mine = false;
        if ($row['rotatedAt'] === null) {
            if ($this->tokens->markRotated($hash, $now)) {
                $mine = true;
            } else {
                // Somebody else exchanged it at the same moment: look at the result.
                $row = $this->tokens->find($hash);
            }
        }
        if (!$mine) {
            if ($row === null || $row['revokedAt'] !== null || $row['rotatedAt'] === null) {
                return ['status' => 'invalid'];
            }
            if ($now - $row['rotatedAt'] > self::GRACE_SECONDS) {
                $this->tokens->revokeFamily($row['familyId'], $now);

                return ['status' => 'reused', 'personId' => $row['personId']];
            }
        }

        return [
            'status'   => 'ok',
            'token'    => $this->create($row['familyId'], $row['personId'], $row['method'], $row['loginAt'], $row['authMs'], $now),
            'personId' => $row['personId'],
            'familyId' => $row['familyId'],
            'method'   => $row['method'],
            'loginAt'  => $row['loginAt'],
            'authMs'   => $row['authMs'],
        ];
    }

    /**
     * Revokes the family of a token (sign-out of one device).
     *
     * @param string   $token The token from the cookie.
     * @param int|null $now   Current time; defaults to now.
     */
    public function revoke(string $token, ?int $now = null): void
    {
        $row = $this->tokens->find(self::hash($token));
        if ($row !== null) {
            $this->tokens->revokeFamily($row['familyId'], $now ?? time());
        }
    }

    /**
     * Revokes a family.
     *
     * @param string   $familyId The family.
     * @param int|null $now      Current time; defaults to now.
     */
    public function revokeFamily(string $familyId, ?int $now = null): void
    {
        $this->tokens->revokeFamily($familyId, $now ?? time());
    }

    /**
     * Revokes every token of an account (sign-out of all devices).
     *
     * @param string   $personId Id of the person.
     * @param int|null $now      Current time; defaults to now.
     */
    public function revokeAllOf(string $personId, ?int $now = null): void
    {
        $this->tokens->revokeAllOf($personId, $now ?? time());
    }

    /**
     * Creates and stores a token.
     *
     * @param string $familyId Family of the token.
     * @param string $personId Id of the person.
     * @param string $method   Method of the sign-in.
     * @param int    $loginAt  Unix time of the sign-in.
     * @param int    $authMs   Milliseconds of the sign-in.
     * @param int    $now      Current time.
     *
     * @return string The clear text of the token.
     */
    private function create(string $familyId, string $personId, string $method, int $loginAt, int $authMs, int $now): string
    {
        $token = MicrosoftOAuth::base64Url(random_bytes(32));
        $this->tokens->add([
            'hash'      => self::hash($token),
            'familyId'  => $familyId,
            'personId'  => $personId,
            'method'    => $method,
            'loginAt'   => $loginAt,
            'authMs'    => $authMs,
            'expiresAt' => $now + self::LIFETIME_SECONDS,
        ], $now);

        return $token;
    }

    /**
     * @param string $token The clear text.
     *
     * @return string The SHA-256 that is stored.
     */
    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
