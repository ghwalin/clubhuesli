<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * Queue of the mails to the office about newly captured persons. One row per person and kind: a mail is
 * sent once, a failed one stays queued and is tried again by `bin/notify.php`.
 */
class PersonNotificationDao
{
    /** Kind of the notification: a person was captured by somebody else than the office. */
    public const KIND_PERSON_CREATED = 'PERSON_CREATED';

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
     * Queues a notification; a second one for the same person and kind is ignored.
     *
     * @param string $personId  Id of the person (UUID).
     * @param string $kind      Kind of the notification.
     * @param string $createdBy Id of the person (UUID) who captured it.
     */
    public function add(string $personId, string $kind, string $createdBy): void
    {
        $this->connection()->prepare(
            'INSERT IGNORE INTO person_notification (person_id, kind, created_by) VALUES (UNHEX(:person), :kind, UNHEX(:creator))'
        )->execute(['person' => Uuid::toHex($personId), 'kind' => $kind, 'creator' => Uuid::toHex($createdBy)]);
    }

    /**
     * Returns the notifications that were not sent yet, oldest first.
     *
     * @param string $kind Kind of the notification.
     *
     * @return array<int, array{id: int, personId: string, createdBy: string, createdAt: string, attempts: int}> The queue.
     */
    public function findPending(string $kind): array
    {
        $statement = $this->connection()->prepare(
            'SELECT id, HEX(person_id) AS person_id, HEX(created_by) AS created_by, created_at, attempts'
            . ' FROM person_notification WHERE kind = :kind AND sent_at IS NULL ORDER BY id'
        );
        $statement->execute(['kind' => $kind]);

        return array_map(static fn (array $row): array => [
            'id'        => (int) $row['id'],
            'personId'  => Uuid::fromBinary((string) hex2bin((string) $row['person_id'])),
            'createdBy' => Uuid::fromBinary((string) hex2bin((string) $row['created_by'])),
            'createdAt' => (string) $row['created_at'],
            'attempts'  => (int) $row['attempts'],
        ], $statement->fetchAll());
    }

    /**
     * Marks a notification as sent.
     *
     * @param int $id Id of the notification.
     */
    public function markSent(int $id): void
    {
        $this->connection()->prepare('UPDATE person_notification SET sent_at = NOW(), last_error = NULL WHERE id = :id')
            ->execute(['id' => $id]);
    }

    /**
     * Remembers a failed attempt; the notification stays queued.
     *
     * @param int    $id    Id of the notification.
     * @param string $error What went wrong.
     */
    public function markFailed(int $id, string $error): void
    {
        $this->connection()->prepare(
            'UPDATE person_notification SET attempts = attempts + 1, last_error = :error WHERE id = :id'
        )->execute(['id' => $id, 'error' => mb_substr($error, 0, 250)]);
    }
}
