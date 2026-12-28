<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Auth\WebAuthn;
use Clubhuesli\Uuid;
use PDO;

/**
 * Challenges of the passkey sign-in and registration (table `auth_challenge`).
 *
 * Without a session the server must remember which challenges it issued. A challenge is valid for 5 minutes and can be
 * used exactly once: {@see self::consume()} deletes it. The device returns the challenge inside `clientDataJSON`, so the
 * challenge itself is the key. All times are UTC.
 */
class AuthChallengeDao
{
    /** Purpose of the sign-in with a passkey. */
    public const PURPOSE_LOGIN = 'login';

    /** Purpose of the registration of a new passkey. */
    public const PURPOSE_REGISTER = 'register';

    /** Purpose of confirming with a passkey before sensitive data is shown. */
    public const PURPOSE_CONFIRM = 'confirm';

    /** Seconds a challenge is valid. */
    public const LIFETIME_SECONDS = 300;

    /** Most unused challenges per IP address. */
    public const MAX_OPEN_PER_IP = 30;

    /** Format of a stored date and time. */
    private const FORMAT = 'Y-m-d H:i:s';

    /** @var PDO|null The connection used by this DAO; resolved on first use. */
    private ?PDO $connection;

    /**
     * @param PDO|null $connection Connection to use; defaults to the shared one.
     */
    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * Returns the connection.
     *
     * @return PDO The connection.
     */
    private function connection(): PDO
    {
        return $this->connection ??= Database::connection();
    }

    /**
     * Hashes an IP address; the address itself is never stored.
     *
     * @param string|null $ip The IP address.
     *
     * @return string|null The SHA-256, or null without an address.
     */
    protected static function hashIp(?string $ip): ?string
    {
        return $ip === null || $ip === '' ? null : hash('sha256', $ip);
    }

    /**
     * Issues a new challenge.
     *
     * @param string      $purpose  {@see self::PURPOSE_LOGIN} or {@see self::PURPOSE_REGISTER}.
     * @param string|null $personId Account that registers a passkey; null for the login.
     * @param string|null $ip       IP address of the caller.
     *
     * @return string The challenge (base64url).
     */
    public function issue(string $purpose, ?string $personId = null, ?string $ip = null): string
    {
        $challenge = WebAuthn::newChallenge();
        $this->connection()->prepare(
            'INSERT INTO auth_challenge (challenge, purpose, person_id, ip_hash, expires_at)'
            . ' VALUES (:challenge, :purpose, ' . ($personId === null ? 'NULL' : 'UNHEX(:person)') . ', :ip, :expires)'
        )->execute(array_filter([
            'challenge' => $challenge,
            'purpose'   => $purpose,
            'person'    => $personId === null ? null : Uuid::toHex($personId),
            'ip'        => self::hashIp($ip),
            'expires'   => gmdate(self::FORMAT, time() + self::LIFETIME_SECONDS),
        ], static fn (mixed $value, string $key): bool => $value !== null || $key === 'ip', ARRAY_FILTER_USE_BOTH));

        return $challenge;
    }

    /**
     * Uses a challenge: it is valid once, only for its purpose and person, and only until it expires.
     *
     * @param string      $challenge The challenge (base64url).
     * @param string      $purpose   Expected purpose.
     * @param string|null $personId  Expected account (null for the login).
     *
     * @return bool True when the challenge was valid; it is deleted then.
     */
    public function consume(string $challenge, string $purpose, ?string $personId = null): bool
    {
        $statement = $this->connection()->prepare(
            'DELETE FROM auth_challenge WHERE challenge = :challenge AND purpose = :purpose AND expires_at > :now'
            . ($personId === null ? ' AND person_id IS NULL' : ' AND person_id = UNHEX(:person)')
        );
        $params = ['challenge' => $challenge, 'purpose' => $purpose, 'now' => gmdate(self::FORMAT)];
        if ($personId !== null) {
            $params['person'] = Uuid::toHex($personId);
        }
        $statement->execute($params);

        return $statement->rowCount() === 1;
    }

    /**
     * Counts the unused, unexpired challenges of an IP address.
     *
     * @param string|null $ip The IP address.
     *
     * @return int The number of open challenges.
     */
    public function countOpen(?string $ip): int
    {
        $hash = self::hashIp($ip);
        if ($hash === null) {
            return 0;
        }
        $statement = $this->connection()->prepare('SELECT COUNT(*) FROM auth_challenge WHERE ip_hash = :ip AND expires_at > :now');
        $statement->execute(['ip' => $hash, 'now' => gmdate(self::FORMAT)]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Deletes the expired challenges.
     *
     * @return int The number of deleted rows.
     */
    public function deleteExpired(): int
    {
        $statement = $this->connection()->prepare('DELETE FROM auth_challenge WHERE expires_at <= :now');
        $statement->execute(['now' => gmdate(self::FORMAT)]);

        return $statement->rowCount();
    }
}
