<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * Data access for the confirmed attendance and the J+S details of an event (table `js_attendance`). The
 * confirmation is stored for every team, time, duration and place for the teams of a J+S offer only.
 */
class JsAttendanceDao
{
    /** Fields of a record with their value when nothing is stored. */
    public const EMPTY = [
        'trainingDay' => false,
        'confirmedAt' => null,
        'confirmedBy' => null,
        'startTime'   => null,
        'duration'    => null,
        'location'    => null,
    ];

    /** @var PDO|null Connection; opened on first use. */
    private ?PDO $connection;

    /**
     * @param PDO|null $connection Connection to use; defaults to the shared one.
     */
    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * Returns the record of an event.
     *
     * @param string $eventId Id of the event (UUID).
     *
     * @return array{trainingDay: bool, confirmedAt: ?string, confirmedBy: ?string, startTime: ?string, duration: ?int, location: ?string}
     *         The record; {@see self::EMPTY} when nothing is stored.
     */
    public function find(string $eventId): array
    {
        $statement = $this->connection()->prepare('SELECT * FROM js_attendance WHERE event_id = UNHEX(:event)');
        $statement->execute(['event' => Uuid::toHex($eventId)]);
        $row = $statement->fetch();
        if ($row === false) {
            return self::EMPTY;
        }

        return [
            'trainingDay' => (bool) $row['training_day'],
            'confirmedAt' => $row['confirmed_at'] === null ? null : str_replace(' ', 'T', $row['confirmed_at']) . 'Z',
            'confirmedBy' => $row['confirmed_by'] === null ? null : Uuid::fromBinary($row['confirmed_by']),
            'startTime'   => $row['start_time'],
            'duration'    => $row['duration_minutes'] === null ? null : (int) $row['duration_minutes'],
            'location'    => $row['location'],
        ];
    }

    /**
     * Stores the record of an event; an earlier one is replaced.
     *
     * @param string               $eventId Id of the event (UUID).
     * @param array<string, mixed> $record  A record as {@see self::find()} returns it.
     */
    public function save(string $eventId, array $record): void
    {
        $this->connection()
            ->prepare(
                'REPLACE INTO js_attendance (event_id, training_day, confirmed_at, confirmed_by, start_time, duration_minutes, location)'
                . ' VALUES (UNHEX(:event), :trainingDay, :confirmedAt, UNHEX(:confirmedBy), :startTime, :duration, :location)'
            )
            ->execute([
                'event'       => Uuid::toHex($eventId),
                'trainingDay' => (int) $record['trainingDay'],
                'confirmedAt' => $record['confirmedAt'] === null ? null : str_replace(['T', 'Z'], [' ', ''], $record['confirmedAt']),
                'confirmedBy' => $record['confirmedBy'] === null ? null : Uuid::toHex($record['confirmedBy']),
                'startTime'   => $record['startTime'],
                'duration'    => $record['duration'],
                'location'    => $record['location'],
            ]);
    }

    /**
     * @return PDO The connection.
     */
    private function connection(): PDO
    {
        return $this->connection ??= Database::connection();
    }
}
