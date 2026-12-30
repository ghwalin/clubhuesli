<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Model\AbsenceReason;
use Clubhuesli\Model\Participation;
use Clubhuesli\Uuid;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Database access for the answers of players to events (table `participation`)
 * and for their absences for a period (table `absence`). Times are stored in UTC.
 */
class ParticipationDao
{
    /** Format of a stored date and time. */
    private const FORMAT = 'Y-m-d H:i:s';

    /** Columns of an answer. */
    private const SELECT = 'SELECT HEX(event_id) AS event_id, HEX(person_id) AS person_id, status, reason, comment,'
        . ' short_notice, answered_at, HEX(changed_by) AS changed_by FROM participation';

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
     * Finds the answer of a player to an event.
     *
     * @param string $eventId  Id of the event (UUID).
     * @param string $personId Id of the player (UUID).
     *
     * @return Participation|null The answer, or null when the player did not answer.
     */
    public function find(string $eventId, string $personId): ?Participation
    {
        $statement = $this->connection()->prepare(self::SELECT . ' WHERE event_id = UNHEX(:event) AND person_id = UNHEX(:person)');
        $statement->execute(['event' => Uuid::toHex($eventId), 'person' => Uuid::toHex($personId)]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Lists the answers to an event.
     *
     * @param string $eventId Id of the event (UUID).
     *
     * @return array<int, Participation> The answers.
     */
    public function findByEvent(string $eventId): array
    {
        $statement = $this->connection()->prepare(self::SELECT . ' WHERE event_id = UNHEX(:event)');
        $statement->execute(['event' => Uuid::toHex($eventId)]);

        return array_map(fn (array $row): Participation => $this->hydrate($row), $statement->fetchAll());
    }

    /**
     * Lists the answers of a player to several events.
     *
     * @param string             $personId Id of the player (UUID).
     * @param array<int, string> $eventIds Ids of the events (UUID).
     *
     * @return array<string, Participation> The answers, keyed by event id.
     */
    public function findByPerson(string $personId, array $eventIds): array
    {
        $found = [];
        foreach ($eventIds as $eventId) {
            $answer = $this->find($eventId, $personId);
            if ($answer !== null) {
                $found[$eventId] = $answer;
            }
        }

        return $found;
    }

    /**
     * Stores an answer; an earlier answer of the same player to the same event is replaced.
     *
     * @param Participation $participation The answer.
     */
    public function save(Participation $participation): void
    {
        $this->connection()
            ->prepare(
                'REPLACE INTO participation (event_id, person_id, status, reason, comment, short_notice, answered_at, changed_by)'
                . ' VALUES (UNHEX(:event), UNHEX(:person), :status, :reason, :comment, :short, :answered, UNHEX(:changedBy))'
            )
            ->execute([
                'event'     => Uuid::toHex($participation->eventId),
                'person'    => Uuid::toHex($participation->personId),
                'status'    => $participation->status,
                'reason'    => $participation->reason?->value,
                'comment'   => $participation->comment,
                'short'     => (int) $participation->shortNotice,
                'answered'  => $participation->answeredAt->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
                'changedBy' => $participation->changedBy === null ? null : Uuid::toHex($participation->changedBy),
            ]);
    }

    /**
     * Tells whether at least one answer (registration or cancellation) exists for an event.
     *
     * @param string $eventId Id of the event (UUID).
     *
     * @return bool True when somebody has answered.
     */
    public function hasAnswers(string $eventId): bool
    {
        $statement = $this->connection()->prepare('SELECT 1 FROM participation WHERE event_id = UNHEX(:event) LIMIT 1');
        $statement->execute(['event' => Uuid::toHex($eventId)]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Deletes all answers to an event (the players are «offen» again).
     *
     * @param string $eventId Id of the event (UUID).
     */
    public function deleteByEvent(string $eventId): void
    {
        $this->connection()
            ->prepare('DELETE FROM participation WHERE event_id = UNHEX(:event)')
            ->execute(['event' => Uuid::toHex($eventId)]);
    }

    /**
     * Stores an absence for a period.
     *
     * @param string             $personId Id of the player (UUID).
     * @param string             $from     First day `YYYY-MM-DD`.
     * @param string             $to       Last day `YYYY-MM-DD`.
     * @param AbsenceReason      $reason   The reason.
     * @param string|null        $comment  Comment, at most 250 characters.
     * @param string             $createdBy Id of the person that entered it: the player or a guardian.
     */
    public function addAbsence(string $personId, string $from, string $to, AbsenceReason $reason, ?string $comment, string $createdBy): void
    {
        $this->connection()
            ->prepare(
                'INSERT INTO absence (id, person_id, date_from, date_to, reason, comment, created_by)'
                . ' VALUES (UNHEX(:id), UNHEX(:person), :from, :to, :reason, :comment, UNHEX(:createdBy))'
            )
            ->execute([
                'id'      => Uuid::toHex(Uuid::generate()),
                'person'  => Uuid::toHex($personId),
                'from'    => $from,
                'to'      => $to,
                'reason'  => $reason->value,
                'comment' => $comment,
                'createdBy' => Uuid::toHex($createdBy),
            ]);
    }

    /**
     * Finds the absence of a player that covers a day.
     *
     * @param string $personId Id of the player (UUID).
     * @param string $day      The day `YYYY-MM-DD`.
     *
     * @return array{reason: AbsenceReason, comment: string|null, createdBy: string|null}|null The latest matching absence, or null.
     */
    public function findAbsence(string $personId, string $day): ?array
    {
        $statement = $this->connection()->prepare(
            'SELECT reason, comment, created_by FROM absence WHERE person_id = UNHEX(:person) AND date_from <= :dayFrom AND date_to >= :dayTo'
            . ' ORDER BY id DESC LIMIT 1'
        );
        // Native prepared statements: every placeholder may appear once only.
        $statement->execute(['person' => Uuid::toHex($personId), 'dayFrom' => $day, 'dayTo' => $day]);
        $row = $statement->fetch();

        return $row === false ? null : [
            'reason'  => AbsenceReason::from((string) $row['reason']),
            'comment' => $row['comment'] === null ? null : (string) $row['comment'],
            'createdBy' => $row['created_by'] === null ? null : Uuid::fromBinary((string) $row['created_by']),
        ];
    }

    /**
     * Lists the absences of some persons that have not ended before a day.
     *
     * @param array<int, string> $personIds Ids of the persons (UUID).
     * @param string             $day       The day `YYYY-MM-DD`.
     *
     * @return array<int, array{id: string, personId: string, from: string, to: string, reason: AbsenceReason, comment: string|null, createdBy: string|null}>
     *     The absences ordered by their first day.
     */
    public function findAbsencesFrom(array $personIds, string $day): array
    {
        if ($personIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($personIds), 'UNHEX(?)'));
        $statement    = $this->connection()->prepare(
            "SELECT id, person_id, date_from, date_to, reason, comment, created_by FROM absence WHERE person_id IN ({$placeholders})"
            . ' AND date_to >= ? ORDER BY date_from, date_to'
        );
        $statement->execute([...array_map(Uuid::toHex(...), array_values($personIds)), $day]);

        return array_map(static fn (array $row): array => [
            'id'       => Uuid::fromBinary((string) $row['id']),
            'personId' => Uuid::fromBinary((string) $row['person_id']),
            'from'     => (string) $row['date_from'],
            'to'       => (string) $row['date_to'],
            'reason'   => AbsenceReason::from((string) $row['reason']),
            'comment'  => $row['comment'] === null ? null : (string) $row['comment'],
            'createdBy' => $row['created_by'] === null ? null : Uuid::fromBinary((string) $row['created_by']),
        ], $statement->fetchAll());
    }

    /**
     * Deletes an absence; the answers to events are not touched.
     *
     * @param string $id Id of the absence (UUID).
     */
    public function deleteAbsence(string $id): void
    {
        $this->connection()
            ->prepare('DELETE FROM absence WHERE id = UNHEX(:id)')
            ->execute(['id' => Uuid::toHex($id)]);
    }

    /**
     * Deletes the answer of a player to an event (the player is «offen» again).
     *
     * @param string $eventId  Id of the event (UUID).
     * @param string $personId Id of the player (UUID).
     */
    public function delete(string $eventId, string $personId): void
    {
        $this->connection()
            ->prepare('DELETE FROM participation WHERE event_id = UNHEX(:event) AND person_id = UNHEX(:person)')
            ->execute(['event' => Uuid::toHex($eventId), 'person' => Uuid::toHex($personId)]);
    }

    /**
     * Builds an answer from a database row.
     *
     * @param array<string, mixed> $row The row with the ids as hex text.
     *
     * @return Participation The answer.
     */
    private function hydrate(array $row): Participation
    {
        $id = static fn (mixed $hex): ?string => ($hex ?? '') === '' ? null : Uuid::fromBinary((string) hex2bin((string) $hex));

        return new Participation(
            (string) $id($row['event_id']),
            (string) $id($row['person_id']),
            (string) $row['status'],
            $row['reason'] === null ? null : AbsenceReason::from((string) $row['reason']),
            $row['comment'] === null ? null : (string) $row['comment'],
            (bool) $row['short_notice'],
            new DateTimeImmutable((string) $row['answered_at'], new DateTimeZone('UTC')),
            $id($row['changed_by'])
        );
    }
}
