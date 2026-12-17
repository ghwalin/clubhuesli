<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * Refresh tokens (table `refresh_token`). Only the SHA-256 of a token is stored. A row belongs to a family (one
 * sign-in); all times are Unix seconds in the API of this class and UTC in the database.
 *
 * A row is a plain array: `hash`, `familyId`, `personId`, `method`, `loginAt`, `authMs`, `expiresAt`, `rotatedAt`,
 * `revokedAt` (the last two may be null).
 */
class RefreshTokenDao
{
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
     * Stores a new token.
     *
     * @param array{hash: string, familyId: string, personId: string, method: string, loginAt: int, authMs: int, expiresAt: int} $row The token.
     * @param int $now Current time.
     */
    public function add(array $row, int $now): void
    {
        $this->connection()->prepare(
            'INSERT INTO refresh_token (token_hash, family_id, person_id, method, login_at, auth_ms, created_at, expires_at)'
            . ' VALUES (:hash, :family, UNHEX(:person), :method, :loginAt, :authMs, :created, :expires)'
        )->execute([
            'hash'    => $row['hash'],
            'family'  => $row['familyId'],
            'person'  => Uuid::toHex($row['personId']),
            'method'  => $row['method'],
            'loginAt' => $row['loginAt'],
            'authMs'  => $row['authMs'],
            'created' => gmdate(self::FORMAT, $now),
            'expires' => gmdate(self::FORMAT, $row['expiresAt']),
        ]);
    }

    /**
     * Finds a token by its hash.
     *
     * @param string $hash SHA-256 of the token.
     *
     * @return array<string, mixed>|null The row, or null.
     */
    public function find(string $hash): ?array
    {
        $statement = $this->connection()->prepare(
            'SELECT token_hash, family_id, HEX(person_id) AS person_id, method, login_at, auth_ms, expires_at, rotated_at, revoked_at'
            . ' FROM refresh_token WHERE token_hash = :hash'
        );
        $statement->execute(['hash' => $hash]);
        $row = $statement->fetch();
        if (!is_array($row)) {
            return null;
        }
        $time = static fn (mixed $value): ?int => $value === null ? null : (int) strtotime((string) $value . ' UTC');

        return [
            'hash'      => (string) $row['token_hash'],
            'familyId'  => (string) $row['family_id'],
            'personId'  => Uuid::fromBinary((string) hex2bin((string) $row['person_id'])),
            'method'    => (string) $row['method'],
            'loginAt'   => (int) $row['login_at'],
            'authMs'    => (int) $row['auth_ms'],
            'expiresAt' => (int) $time($row['expires_at']),
            'rotatedAt' => $time($row['rotated_at']),
            'revokedAt' => $time($row['revoked_at']),
        ];
    }

    /**
     * Marks a token as exchanged; only the first caller wins.
     *
     * @param string $hash SHA-256 of the token.
     * @param int    $now  Current time.
     *
     * @return bool True when this call rotated the token, false when it was rotated or revoked before.
     */
    public function markRotated(string $hash, int $now): bool
    {
        $statement = $this->connection()->prepare(
            'UPDATE refresh_token SET rotated_at = :now WHERE token_hash = :hash AND rotated_at IS NULL AND revoked_at IS NULL'
        );
        $statement->execute(['now' => gmdate(self::FORMAT, $now), 'hash' => $hash]);

        return $statement->rowCount() === 1;
    }

    /**
     * Revokes all tokens of a family.
     *
     * @param string $familyId The family.
     * @param int    $now      Current time.
     */
    public function revokeFamily(string $familyId, int $now): void
    {
        $this->connection()->prepare('UPDATE refresh_token SET revoked_at = :now WHERE family_id = :family AND revoked_at IS NULL')
            ->execute(['now' => gmdate(self::FORMAT, $now), 'family' => $familyId]);
    }

    /**
     * Revokes all tokens of an account (all devices).
     *
     * @param string $personId Id of the person.
     * @param int    $now      Current time.
     */
    public function revokeAllOf(string $personId, int $now): void
    {
        $this->connection()->prepare('UPDATE refresh_token SET revoked_at = :now WHERE person_id = UNHEX(:person) AND revoked_at IS NULL')
            ->execute(['now' => gmdate(self::FORMAT, $now), 'person' => Uuid::toHex($personId)]);
    }

    /**
     * Deletes expired tokens and the ones revoked more than a day ago.
     *
     * @param int $now Current time.
     *
     * @return int The number of deleted rows.
     */
    public function deleteExpired(int $now): int
    {
        $statement = $this->connection()->prepare('DELETE FROM refresh_token WHERE expires_at <= :now OR revoked_at <= :old');
        $statement->execute(['now' => gmdate(self::FORMAT, $now), 'old' => gmdate(self::FORMAT, $now - 86400)]);

        return $statement->rowCount();
    }
}
