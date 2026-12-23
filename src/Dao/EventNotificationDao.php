<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * Log of the reminders about events (table `event_notification`). It keeps a reminder from being sent twice and holds the
 * hashes of the answer links. A moved event has another start and is therefore reminded of again.
 */
class EventNotificationDao
{
    /**
     * @param PDO|null $connection Connection to use; defaults to the shared one.
     */
    public function __construct(private ?PDO $connection = null)
    {
    }

    /**
     * @return PDO The connection.
     */
    private function connection(): PDO
    {
        return $this->connection ??= Database::connection();
    }

    /**
     * Returns the reminders that are done for an event.
     *
     * @param string $eventId    Id of the event (UUID).
     * @param string $eventStart Start of the event `YYYY-MM-DD HH:MM`.
     *
     * @return array<string, array<int, int>> Days before the event, keyed by the person id (lower case).
     */
    public function sentDays(string $eventId, string $eventStart): array
    {
        $statement = $this->connection()->prepare(
            'SELECT HEX(person_id) AS person_id, days_before FROM event_notification'
            . " WHERE event_id = UNHEX(:event) AND kind = 'REMINDER' AND event_start = :start"
        );
        $statement->execute(['event' => Uuid::toHex($eventId), 'start' => $eventStart . ':00']);
        $result = [];
        foreach ($statement->fetchAll() as $row) {
            $result[Uuid::fromBinary((string) hex2bin((string) $row['person_id']))][] = (int) $row['days_before'];
        }

        return $result;
    }

    /**
     * Records a reminder.
     *
     * @param string      $eventId    Id of the event.
     * @param string      $personId   Id of the person that is reminded.
     * @param int         $daysBefore Point in time, days before the event.
     * @param string      $eventStart Start of the event `YYYY-MM-DD HH:MM`.
     * @param string      $sentAt     Moment `YYYY-MM-DD HH:MM:SS`.
     * @param string|null $tokenHash  SHA-256 of the token of the answer links, null when the mail has none.
     *
     * @return bool False when this reminder was recorded before.
     */
    public function record(string $eventId, string $personId, int $daysBefore, string $eventStart, string $sentAt, ?string $tokenHash): bool
    {
        $statement = $this->connection()->prepare(
            'INSERT IGNORE INTO event_notification (event_id, person_id, kind, days_before, event_start, sent_at, rsvp_token_hash)'
            . " VALUES (UNHEX(:event), UNHEX(:person), 'REMINDER', :days, :start, :sent, :hash)"
        );
        $statement->execute([
            'event' => Uuid::toHex($eventId), 'person' => Uuid::toHex($personId), 'days' => $daysBefore,
            'start' => $eventStart . ':00', 'sent' => $sentAt, 'hash' => $tokenHash,
        ]);

        return $statement->rowCount() > 0;
    }

    /**
     * Finds the reminder behind an answer link.
     *
     * @param string $tokenHash SHA-256 of the token.
     *
     * @return array{eventId: string, personId: string, eventStart: string}|null Null for an unknown token.
     */
    public function findByTokenHash(string $tokenHash): ?array
    {
        $statement = $this->connection()->prepare(
            'SELECT HEX(event_id) AS event_id, HEX(person_id) AS person_id, event_start FROM event_notification WHERE rsvp_token_hash = :hash'
        );
        $statement->execute(['hash' => $tokenHash]);
        $row = $statement->fetch();

        return $row === false ? null : [
            'eventId'    => Uuid::fromBinary((string) hex2bin((string) $row['event_id'])),
            'personId'   => Uuid::fromBinary((string) hex2bin((string) $row['person_id'])),
            'eventStart' => substr((string) $row['event_start'], 0, 16),
        ];
    }
}
