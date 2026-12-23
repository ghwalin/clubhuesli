<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\TeamEvent;
use Clubhuesli\Uuid;
use PDO;

/**
 * Database access for the trainings and matches of a team (table `team_event`).
 */
class TeamEventDao
{
    /** Columns of an event; the ids come back as hex text. */
    private const SELECT = 'SELECT HEX(id) AS id, HEX(team_id) AS team_id, kind, title, event_date, start_time, end_time,'
        . ' location, description, opponent, home, max_participants, deadline, HEX(series_id) AS series_id, status,'
        . ' HEX(created_by) AS created_by, reminder, created_at FROM team_event';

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
     * Finds an event by id.
     *
     * @param string $id Id of the event (UUID).
     *
     * @return TeamEvent|null The event, or null when it does not exist or the id is no UUID.
     */
    public function find(string $id): ?TeamEvent
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $statement = $this->connection()->prepare(self::SELECT . ' WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Lists the events of a team in chronological order.
     *
     * @param string          $teamId Id of the team (UUID).
     * @param string|null     $from   First day `YYYY-MM-DD`, or null for no limit.
     * @param string|null     $to     Last day `YYYY-MM-DD`, or null for no limit.
     * @param EventKind|null  $kind   Only this kind, or null for both.
     *
     * @return array<int, TeamEvent> The events.
     */
    public function findByTeam(string $teamId, ?string $from = null, ?string $to = null, ?EventKind $kind = null): array
    {
        $sql    = self::SELECT . ' WHERE team_id = UNHEX(:team)';
        $params = ['team' => Uuid::toHex($teamId)];
        if ($from !== null) {
            $sql .= ' AND event_date >= :from';
            $params['from'] = $from;
        }
        if ($to !== null) {
            $sql .= ' AND event_date <= :to';
            $params['to'] = $to;
        }
        if ($kind !== null) {
            $sql .= ' AND kind = :kind';
            $params['kind'] = $kind->value;
        }
        $statement = $this->connection()->prepare($sql . ' ORDER BY event_date, start_time, id');
        $statement->execute($params);

        return array_map(fn (array $row): TeamEvent => $this->hydrate($row), $statement->fetchAll());
    }

    /**
     * Lists the events of a series from one event on (this one and all following).
     *
     * @param string $seriesId  Id of the series (UUID).
     * @param string $date      Day `YYYY-MM-DD` of the first event.
     * @param string $startTime Start `HH:MM` of the first event (events of the same day with an earlier start stay out).
     *
     * @return array<int, TeamEvent> The events in chronological order.
     */
    public function findSeriesFrom(string $seriesId, string $date, string $startTime): array
    {
        $statement = $this->connection()->prepare(
            self::SELECT . ' WHERE series_id = UNHEX(:series)'
            . ' AND (event_date > :date OR (event_date = :date2 AND start_time >= :start))'
            . ' ORDER BY event_date, start_time, id'
        );
        $statement->execute([
            'series' => Uuid::toHex($seriesId),
            'date'   => $date,
            'date2'  => $date,
            'start'  => $startTime,
        ]);

        return array_map(fn (array $row): TeamEvent => $this->hydrate($row), $statement->fetchAll());
    }

    /**
     * Inserts or updates an event.
     *
     * @param TeamEvent $event The event; receives its id when inserted.
     *
     * @return string The id (UUIDv7) of the event.
     */
    public function save(TeamEvent $event): string
    {
        $values = [
            'team'     => Uuid::toHex((string) $event->getTeamId()),
            'kind'      => $event->getKind()->value,
            'title'    => $event->getTitle(),
            'date'     => $event->getDate(),
            'start'    => $event->getStartTime(),
            'end'      => $event->getEndTime(),
            'location' => $event->getLocation(),
            'descr'    => $event->getDescription(),
            'opponent' => $event->getOpponent(),
            'home'     => $event->isHome() === null ? null : (int) $event->isHome(),
            'max'      => $event->getMaxParticipants(),
            'deadline' => $event->getDeadline(),
            'series'   => $event->getSeriesId() === null ? null : Uuid::toHex($event->getSeriesId()),
            'status'   => $event->getStatus(),
            'reminder' => (int) $event->hasReminder(),
        ];
        if ($event->getId() === null) {
            $id = Uuid::generate();
            $this->connection()
                ->prepare(
                    'INSERT INTO team_event (id, team_id, kind, title, event_date, start_time, end_time, location,'
                    . ' description, opponent, home, max_participants, deadline, series_id, status, reminder, created_by)'
                    . ' VALUES (UNHEX(:id), UNHEX(:team), :kind, :title, :date, :start, :end, :location, :descr,'
                    . ' :opponent, :home, :max, :deadline, UNHEX(:series), :status, :reminder, UNHEX(:creator))'
                )
                ->execute($values + [
                    'id'      => Uuid::toHex($id),
                    'creator' => $event->getCreatedBy() === null ? null : Uuid::toHex($event->getCreatedBy()),
                ]);
            $event->setId($id);
        } else {
            $this->connection()
                ->prepare(
                    'UPDATE team_event SET team_id = UNHEX(:team), kind = :kind, title = :title, event_date = :date,'
                    . ' start_time = :start, end_time = :end, location = :location, description = :descr,'
                    . ' opponent = :opponent, home = :home, max_participants = :max, deadline = :deadline,'
                    . ' series_id = UNHEX(:series), status = :status, reminder = :reminder WHERE id = UNHEX(:id)'
                )
                ->execute($values + ['id' => Uuid::toHex((string) $event->getId())]);
        }

        return (string) $event->getId();
    }

    /**
     * Stores several events in one transaction (a weekly series).
     *
     * @param array<int, TeamEvent> $events The new events; each receives its id.
     */
    public function saveAll(array $events): void
    {
        $this->connection()->beginTransaction();
        try {
            foreach ($events as $event) {
                $this->save($event);
            }
            $this->connection()->commit();
        } catch (\Throwable $error) {
            $this->connection()->rollBack();
            throw $error;
        }
    }

    /**
     * Deletes an event for good.
     *
     * @param string $id Id of the event (UUID).
     *
     * @return bool True when an event was deleted.
     */
    public function delete(string $id): bool
    {
        if (!Uuid::isValid($id)) {
            return false;
        }
        $statement = $this->connection()->prepare('DELETE FROM team_event WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);

        return $statement->rowCount() > 0;
    }

    /**
     * Builds an event from a database row.
     *
     * @param array<string, mixed> $row The row with the ids as hex text.
     *
     * @return TeamEvent The event.
     */
    private function hydrate(array $row): TeamEvent
    {
        foreach (['id', 'team_id', 'series_id', 'created_by'] as $column) {
            $row[$column] = ($row[$column] ?? '') === '' ? null : Uuid::fromBinary((string) hex2bin((string) $row[$column]));
        }

        return TeamEvent::fromRow($row);
    }
}
