<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Database access for the callouts (Ausschreibungen): the protocol with its recipients.
 */
class HelperCalloutDao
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
     * Stores a callout with its recipients.
     *
     * @param array<string, mixed>                                                                    $callout    eventId, recipientMode, includeConflicts, copyCoaches,
     *                                                                                                            overrideMinInterval, message, sentAt (UTC), sentBy.
     * @param array<int, array{personId: string, email: string|null, excluded: bool, reason: string|null}> $recipients The recipients, also the excluded ones.
     *
     * @return string The id of the callout.
     */
    public function save(array $callout, array $recipients): string
    {
        $id        = Uuid::generate();
        $pdo       = $this->connection();
        $count     = count(array_filter($recipients, static fn (array $row): bool => !$row['excluded']));
        $hexOrNull = static fn (?string $value): ?string => $value === null ? null : Uuid::toHex($value);
        $pdo->beginTransaction();
        $pdo->prepare(
            'INSERT INTO helper_callout (id, event_id, recipient_mode, include_conflicts, copy_coaches, override_min_interval, message,'
            . ' sent_at, sent_by, recipient_count) VALUES (UNHEX(:id), UNHEX(:event), :mode, :conflicts, :coaches, :override, :message,'
            . ' :sent, UNHEX(:by), :count)'
        )->execute([
            'id' => Uuid::toHex($id), 'event' => Uuid::toHex($callout['eventId']), 'mode' => $callout['recipientMode'],
            'conflicts' => (int) $callout['includeConflicts'], 'coaches' => (int) $callout['copyCoaches'],
            'override' => (int) $callout['overrideMinInterval'], 'message' => $callout['message'], 'sent' => $callout['sentAt'],
            'by' => $hexOrNull($callout['sentBy']), 'count' => $count,
        ]);
        $insert = $pdo->prepare(
            'INSERT INTO helper_callout_recipient (callout_id, person_id, email, excluded, exclusion_reason)'
            . ' VALUES (UNHEX(:callout), UNHEX(:person), :email, :excluded, :reason)'
        );
        foreach ($recipients as $row) {
            $insert->execute([
                'callout' => Uuid::toHex($id), 'person' => Uuid::toHex($row['personId']), 'email' => $row['email'],
                'excluded' => (int) $row['excluded'], 'reason' => $row['reason'],
            ]);
        }
        $pdo->commit();

        return $id;
    }

    /**
     * Lists the callouts of an event, the latest first.
     *
     * @param string $eventId Id of the event.
     *
     * @return array<int, array<string, mixed>> id, recipientMode, includeConflicts, copyCoaches, message, sentAt (UTC), recipientCount.
     */
    public function findByEvent(string $eventId): array
    {
        $statement = $this->connection()->prepare(
            'SELECT id, recipient_mode, include_conflicts, copy_coaches, message, sent_at, recipient_count FROM helper_callout'
            . ' WHERE event_id = UNHEX(:event) ORDER BY sent_at DESC'
        );
        $statement->execute(['event' => Uuid::toHex($eventId)]);

        return array_map(static fn (array $row): array => [
            'id' => Uuid::fromBinary($row['id']), 'recipientMode' => (int) $row['recipient_mode'],
            'includeConflicts' => (bool) $row['include_conflicts'], 'copyCoaches' => (bool) $row['copy_coaches'],
            'message' => $row['message'], 'sentAt' => $row['sent_at'], 'recipientCount' => (int) $row['recipient_count'],
        ], $statement->fetchAll());
    }

    /**
     * Returns when each person was last addressed by a callout for an event.
     *
     * @param string $eventId Id of the event.
     *
     * @return array<string, DateTimeImmutable> Moment (UTC) per person id.
     */
    public function lastSentTo(string $eventId): array
    {
        $statement = $this->connection()->prepare(
            'SELECT r.person_id, MAX(c.sent_at) AS sent FROM helper_callout_recipient r JOIN helper_callout c ON c.id = r.callout_id'
            . ' WHERE c.event_id = UNHEX(:event) AND r.excluded = 0 GROUP BY r.person_id'
        );
        $statement->execute(['event' => Uuid::toHex($eventId)]);
        $last = [];
        foreach ($statement->fetchAll() as $row) {
            $last[Uuid::fromBinary($row['person_id'])] = new DateTimeImmutable($row['sent'], new DateTimeZone('UTC'));
        }

        return $last;
    }
}
