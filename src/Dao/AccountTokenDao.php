<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Database access for the tokens of an account (table `account_token`): the
 * invitation link of a new person, later also the link of «Zugang vergessen».
 *
 * Only the hash of a token is stored, never the token itself. All times are
 * stored in UTC. A token is returned as an array with the keys `id`, `personId`,
 * `purpose`, `tokenHash`, `validUntil` (DateTimeImmutable), `createdAt`
 * (DateTimeImmutable), `createdBy` (person id or null) and `usedAt`
 * (DateTimeImmutable or null).
 */
class AccountTokenDao
{
    /** Purpose of the invitation link of a new person. */
    public const PURPOSE_INVITATION = 'einladung';

    /** Purpose of the link to reset a forgotten password (a later story). */
    public const PURPOSE_RESET = 'zuruecksetzen';

    /** Format of a stored date and time. */
    private const FORMAT = 'Y-m-d H:i:s';

    /** Columns of a token. */
    private const SELECT = 'SELECT HEX(id) AS id, HEX(person_id) AS person_id, zweck, token_hash, gueltig_bis,'
        . ' erstellt_am, HEX(erstellt_von) AS erstellt_von, verwendet_am FROM account_token';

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
     * Returns the connection and opens the shared one on first use.
     *
     * @return PDO The connection.
     */
    private function connection(): PDO
    {
        if ($this->connection === null) {
            $this->connection = Database::connection();
        }

        return $this->connection;
    }

    /**
     * Stores a new token.
     *
     * @param string            $personId  Id of the person the token is for (UUID).
     * @param string            $purpose   {@see self::PURPOSE_INVITATION} or {@see self::PURPOSE_RESET}.
     * @param string            $tokenHash SHA-256 of the token (hex).
     * @param DateTimeImmutable $validUntil The moment the token expires.
     * @param string|null       $createdBy Id of the person that triggered it (UUID).
     *
     * @return string The id (UUIDv7) of the stored token.
     */
    public function add(
        string $personId,
        string $purpose,
        string $tokenHash,
        DateTimeImmutable $validUntil,
        ?string $createdBy,
    ): string {
        $id        = Uuid::generate();
        $statement = $this->connection()->prepare(
            'INSERT INTO account_token (id, person_id, zweck, token_hash, gueltig_bis, erstellt_am, erstellt_von)'
            . ' VALUES (UNHEX(:id), UNHEX(:person), :purpose, :hash, :validUntil, :createdAt, UNHEX(:createdBy))'
        );
        $statement->execute([
            'id'         => Uuid::toHex($id),
            'person'     => Uuid::toHex($personId),
            'purpose'    => $purpose,
            'hash'       => $tokenHash,
            'validUntil' => $validUntil->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
            'createdAt'  => gmdate(self::FORMAT),
            'createdBy'  => $createdBy === null ? null : Uuid::toHex($createdBy),
        ]);

        return $id;
    }

    /**
     * Finds a token by the hash of its value.
     *
     * @param string $tokenHash SHA-256 of the token (hex).
     *
     * @return array<string, mixed>|null The token, or null when it is unknown.
     */
    public function findByHash(string $tokenHash): ?array
    {
        $statement = $this->connection()->prepare(self::SELECT . ' WHERE token_hash = :hash');
        $statement->execute(['hash' => $tokenHash]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Returns the most recent token of a person for a purpose.
     *
     * @param string $personId Id of the person (UUID).
     * @param string $purpose  The purpose.
     *
     * @return array<string, mixed>|null The token, or null when there is none.
     */
    public function findLatest(string $personId, string $purpose): ?array
    {
        $statement = $this->connection()->prepare(
            self::SELECT . ' WHERE person_id = UNHEX(:person) AND zweck = :purpose ORDER BY erstellt_am DESC, id DESC LIMIT 1'
        );
        $statement->execute(['person' => Uuid::toHex($personId), 'purpose' => $purpose]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Tells whether a person triggered a token for another person.
     *
     * @param string $personId  Id of the person the token is for (UUID).
     * @param string $createdBy Id of the person that triggered it (UUID).
     *
     * @return bool True when at least one token of the person was created by `createdBy`.
     */
    public function wasCreatedBy(string $personId, string $createdBy): bool
    {
        $statement = $this->connection()->prepare(
            'SELECT 1 FROM account_token WHERE person_id = UNHEX(:person) AND erstellt_von = UNHEX(:creator) LIMIT 1'
        );
        $statement->execute(['person' => Uuid::toHex($personId), 'creator' => Uuid::toHex($createdBy)]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Removes the open tokens of a person for a purpose, so that only the next one works.
     *
     * @param string $personId Id of the person (UUID).
     * @param string $purpose  The purpose.
     */
    public function discardOpen(string $personId, string $purpose): void
    {
        $this->connection()->prepare(
            'DELETE FROM account_token WHERE person_id = UNHEX(:person) AND zweck = :purpose AND verwendet_am IS NULL'
        )->execute(['person' => Uuid::toHex($personId), 'purpose' => $purpose]);
    }

    /**
     * Marks a token as used. This succeeds only once, also when two requests race.
     *
     * @param string $id Id of the token (UUID).
     *
     * @return bool True when this call used the token, false when it was already used.
     */
    public function markUsed(string $id): bool
    {
        $statement = $this->connection()->prepare(
            'UPDATE account_token SET verwendet_am = :now WHERE id = UNHEX(:id) AND verwendet_am IS NULL'
        );
        $statement->execute(['now' => gmdate(self::FORMAT), 'id' => Uuid::toHex($id)]);

        return $statement->rowCount() > 0;
    }

    /**
     * Makes a used token usable again (when the redemption failed after the token was used up).
     *
     * @param string $id Id of the token (UUID).
     */
    public function release(string $id): void
    {
        $this->connection()->prepare('UPDATE account_token SET verwendet_am = NULL WHERE id = UNHEX(:id)')
            ->execute(['id' => Uuid::toHex($id)]);
    }

    /**
     * Deletes the tokens that expired or were used before a moment.
     *
     * @param DateTimeImmutable $before Tokens that ended before this moment are deleted.
     */
    public function purge(DateTimeImmutable $before): void
    {
        $limit = $before->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
        $this->connection()->prepare(
            'DELETE FROM account_token WHERE gueltig_bis < :expired OR verwendet_am < :used'
        )->execute(['expired' => $limit, 'used' => $limit]);
    }

    /**
     * Turns a database row into a token.
     *
     * @param array<string, mixed> $row Row of `account_token`.
     *
     * @return array<string, mixed> The token.
     */
    private function hydrate(array $row): array
    {
        $utc  = new DateTimeZone('UTC');
        $date = static fn (mixed $value): ?DateTimeImmutable => $value === null ? null : new DateTimeImmutable((string) $value, $utc);

        return [
            'id'         => Uuid::fromBinary((string) hex2bin((string) $row['id'])),
            'personId'   => Uuid::fromBinary((string) hex2bin((string) $row['person_id'])),
            'purpose'    => (string) $row['zweck'],
            'tokenHash'  => (string) $row['token_hash'],
            'validUntil' => $date($row['gueltig_bis']),
            'createdAt'  => $date($row['erstellt_am']),
            'createdBy'  => ($row['erstellt_von'] ?? '') === '' ? null : Uuid::fromBinary((string) hex2bin((string) $row['erstellt_von'])),
            'usedAt'     => $date($row['verwendet_am']),
        ];
    }
}
