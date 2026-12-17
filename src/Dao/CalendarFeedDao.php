<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * Database access for the secret links of the calendar subscriptions (one per person).
 *
 * Only the SHA-256 hash of the token is stored; the token itself is shown once, when the link is created.
 */
class CalendarFeedDao
{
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
     * Returns the creation time of the link of a person.
     *
     * @param string $personId Id of the person (UUID).
     *
     * @return string|null Creation time of the link, or null when the person has no link.
     */
    public function createdAtOf(string $personId): ?string
    {
        $statement = $this->connection()->prepare('SELECT created_at FROM calendar_feed WHERE person_id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($personId)]);
        $value = $statement->fetchColumn();

        return $value === false ? null : (string) $value;
    }

    /**
     * Finds the person a link belongs to.
     *
     * @param string $tokenHash SHA-256 hash of the token (hex).
     *
     * @return string|null Id of the person (UUID), or null when the link is unknown or revoked.
     */
    public function findPersonId(string $tokenHash): ?string
    {
        $statement = $this->connection()->prepare('SELECT HEX(person_id) FROM calendar_feed WHERE token_hash = :hash');
        $statement->execute(['hash' => $tokenHash]);
        $value = $statement->fetchColumn();

        return $value === false ? null : Uuid::fromBinary((string) hex2bin((string) $value));
    }

    /**
     * Stores the link of a person; an existing link is replaced (and so stops working).
     *
     * @param string $personId  Id of the person (UUID).
     * @param string $tokenHash SHA-256 hash of the new token (hex).
     */
    public function replace(string $personId, string $tokenHash): void
    {
        $statement = $this->connection()->prepare(
            'REPLACE INTO calendar_feed (person_id, token_hash, created_at) VALUES (UNHEX(:id), :hash, CURRENT_TIMESTAMP)'
        );
        $statement->execute(['id' => Uuid::toHex($personId), 'hash' => $tokenHash]);
    }

    /**
     * Revokes the link of a person.
     *
     * @param string $personId Id of the person (UUID).
     *
     * @return bool True when a link was deleted.
     */
    public function delete(string $personId): bool
    {
        $statement = $this->connection()->prepare('DELETE FROM calendar_feed WHERE person_id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($personId)]);

        return $statement->rowCount() > 0;
    }
}
