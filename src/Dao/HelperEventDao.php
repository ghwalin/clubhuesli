<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Model\HelperShift;
use Clubhuesli\Uuid;
use PDO;

/**
 * Database access for the helper events (Anlässe) with their shifts and assignments. An event is stored and loaded as a
 * whole; the data of the registrations travel with the assignments.
 */
class HelperEventDao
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
     * Returns the events ordered by date and start time.
     *
     * @param string|null $from   Only events on or after this date `YYYY-MM-DD`.
     * @param string|null $status Only events with this status.
     *
     * @return array<int, HelperEvent> The events with shifts and assignments.
     */
    public function findAll(?string $from = null, ?string $status = null): array
    {
        $sql    = 'SELECT * FROM helper_event WHERE 1 = 1';
        $params = [];
        if ($from !== null) {
            $sql .= ' AND event_date >= :from';
            $params['from'] = $from;
        }
        if ($status !== null) {
            $sql .= ' AND status = :status';
            $params['status'] = $status;
        }
        $statement = $this->connection()->prepare($sql . ' ORDER BY event_date, start_time, label');
        $statement->execute($params);

        return array_map(fn (array $row): HelperEvent => $this->hydrate($row), $statement->fetchAll());
    }

    /**
     * Finds an event by id.
     *
     * @param string $id Id of the event.
     *
     * @return HelperEvent|null The event, or null when it does not exist.
     */
    public function find(string $id): ?HelperEvent
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $statement = $this->connection()->prepare('SELECT * FROM helper_event WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Finds the event that holds an assignment.
     *
     * @param string $assignmentId Id of the assignment.
     *
     * @return HelperEvent|null The event, or null when the assignment does not exist.
     */
    public function findByAssignment(string $assignmentId): ?HelperEvent
    {
        if (!Uuid::isValid($assignmentId)) {
            return null;
        }
        $statement = $this->connection()->prepare(
            'SELECT e.* FROM helper_event e JOIN helper_shift s ON s.event_id = e.id'
            . ' JOIN helper_assignment a ON a.shift_id = s.id WHERE a.id = UNHEX(:id)'
        );
        $statement->execute(['id' => Uuid::toHex($assignmentId)]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Inserts or updates an event with all its shifts and assignments in one transaction; shifts and assignments that the
     * event does not contain any more are removed.
     *
     * @param HelperEvent $event The event; receives its id when inserted.
     *
     * @return string The id of the event.
     */
    public function save(HelperEvent $event): string
    {
        $connection = $this->connection();
        $connection->beginTransaction();
        try {
            if ($event->getId() === null) {
                $event->setId(Uuid::generate());
            }
            $eventHex = Uuid::toHex((string) $event->getId());
            $connection->prepare(
                'INSERT INTO helper_event (id, label, event_type_id, event_date, start_time, end_time, shift_count, season_id,'
                . ' location, remark, reminder_days, reminder_sent_at, status) VALUES (UNHEX(:id), :label, UNHEX(:type), :date, :start, :end, :count, :season,'
                . ' :location, :remark, :reminderDays, :reminderSent, :status) ON DUPLICATE KEY UPDATE label = VALUES(label), event_date = VALUES(event_date),'
                . ' start_time = VALUES(start_time), end_time = VALUES(end_time), shift_count = VALUES(shift_count),'
                . ' season_id = VALUES(season_id), location = VALUES(location), remark = VALUES(remark), reminder_days = VALUES(reminder_days),'
                . ' reminder_sent_at = VALUES(reminder_sent_at), status = VALUES(status)'
            )->execute([
                'id'       => $eventHex,
                'label'    => $event->getLabel(),
                'type'     => Uuid::toHex((string) $event->getEventTypeId()),
                'date'     => $event->getDate(),
                'start'    => $event->getStartTime(),
                'end'      => $event->getEndTime(),
                'count'    => count($event->getShifts()),
                'season'   => $event->getSeasonId(),
                'location' => $event->getLocation(),
                'remark'   => $event->getRemark(),
                'reminderDays' => $event->getReminderDays(),
                'reminderSent' => $event->getReminderSentAt(),
                'status'   => $event->getStatus()->value,
            ]);
            $this->saveShifts($event, $eventHex);
            $connection->prepare('DELETE FROM helper_event_game WHERE event_id = UNHEX(:id)')->execute(['id' => $eventHex]);
            $link = $connection->prepare(
                'INSERT INTO helper_event_game (event_id, team_event_id, seen_date, seen_start, seen_status)'
                . ' VALUES (UNHEX(:id), UNHEX(:game), :date, :start, :status)'
            );
            foreach ($event->getGameIds() as $gameId) {
                $seen = $event->getSeenGames()[$gameId] ?? null;
                $link->execute([
                    'id' => $eventHex, 'game' => Uuid::toHex($gameId),
                    'date' => $seen['date'] ?? null, 'start' => $seen['startTime'] ?? null, 'status' => $seen['status'] ?? null,
                ]);
            }
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }

        return (string) $event->getId();
    }

    /**
     * Tells which helper event a match of the team plan is linked to.
     *
     * @param string $gameId Id of the match.
     *
     * @return string|null Id of the helper event, null when the match is free.
     */
    public function eventIdOfGame(string $gameId): ?string
    {
        $statement = $this->connection()->prepare('SELECT event_id FROM helper_event_game WHERE team_event_id = UNHEX(:game)');
        $statement->execute(['game' => Uuid::toHex($gameId)]);
        $id = $statement->fetchColumn();

        return $id === false ? null : Uuid::fromBinary((string) $id);
    }

    /**
     * Registers a helper for an open assignment in one conditional update: nothing happens when somebody else was faster.
     *
     * @param string               $assignmentId Id of the assignment.
     * @param array<string, mixed> $values       helperId, creditedPersonId, substituteName, substitutePhone, ageConfirmed,
     *                                           substituteConfirmed, remark and signedUpAt (UTC `YYYY-MM-DD HH:MM:SS`).
     *
     * @return bool True when the assignment was open and now belongs to the helper.
     */
    public function register(string $assignmentId, array $values): bool
    {
        $hexOrNull = static fn (?string $id): ?string => $id === null ? null : Uuid::toHex($id);
        $statement = $this->connection()->prepare(
            'UPDATE helper_assignment SET helper_id = UNHEX(:helper), credited_person_id = UNHEX(:credit),'
            . ' substitute_name = :sname, substitute_phone = :sphone, age_confirmed = :aconf, substitute_confirmed = :sconf,'
            . " remark = :remark, signed_up_at = :signed, status = 'angemeldet'"
            . ' WHERE id = UNHEX(:id) AND helper_id IS NULL'
        );
        $statement->execute([
            'id' => Uuid::toHex($assignmentId), 'helper' => $hexOrNull($values['helperId']),
            'credit' => $hexOrNull($values['creditedPersonId']), 'sname' => $values['substituteName'],
            'sphone' => $values['substitutePhone'], 'aconf' => (int) $values['ageConfirmed'],
            'sconf' => (int) $values['substituteConfirmed'], 'remark' => $values['remark'], 'signed' => $values['signedUpAt'],
        ]);

        return $statement->rowCount() > 0;
    }

    /**
     * Lists the assignments of a helper together with their events.
     *
     * @param string $personId Id of the helper.
     *
     * @return array<int, array{event: HelperEvent, assignment: HelperAssignment}> The assignments ordered by start.
     */
    public function findAssignmentsOfHelper(string $personId): array
    {
        $statement = $this->connection()->prepare(
            'SELECT DISTINCT e.* FROM helper_event e JOIN helper_shift s ON s.event_id = e.id'
            . ' JOIN helper_assignment a ON a.shift_id = s.id WHERE a.helper_id = UNHEX(:id)'
        );
        $statement->execute(['id' => Uuid::toHex($personId)]);
        $result = [];
        foreach ($statement->fetchAll() as $row) {
            $event = $this->hydrate($row);
            foreach ($event->getShifts() as $shift) {
                foreach ($shift->getAssignments() as $assignment) {
                    if ($assignment->getHelperId() === strtolower($personId)) {
                        $result[] = ['event' => $event, 'assignment' => $assignment];
                    }
                }
            }
        }
        usort($result, static fn (array $a, array $b): int => $a['assignment']->getStartAt() <=> $b['assignment']->getStartAt());

        return $result;
    }

    /**
     * Writes a change of the credit, the status or the helper to the log.
     *
     * @param string      $assignmentId Id of the assignment.
     * @param string      $field        `gutschrift`, `status` or `helfer`.
     * @param string|null $oldValue     Previous value.
     * @param string|null $newValue     New value.
     * @param string|null $changedBy    Id of the person who changed it.
     */
    public function logChange(string $assignmentId, string $field, ?string $oldValue, ?string $newValue, ?string $changedBy): void
    {
        $this->connection()->prepare(
            'INSERT INTO helper_assignment_log (id, assignment_id, field, old_value, new_value, changed_by, changed_at)'
            . ' VALUES (UNHEX(:id), UNHEX(:assignment), :field, :old, :new, UNHEX(:by), UTC_TIMESTAMP())'
        )->execute([
            'id' => Uuid::toHex(Uuid::generate()), 'assignment' => Uuid::toHex($assignmentId), 'field' => $field,
            'old' => $oldValue, 'new' => $newValue, 'by' => $changedBy === null ? null : Uuid::toHex($changedBy),
        ]);
    }

    /**
     * Deletes an event; its shifts and assignments go with it.
     *
     * @param string $id Id of the event.
     *
     * @return bool True when an event was deleted.
     */
    public function delete(string $id): bool
    {
        $statement = $this->connection()->prepare('DELETE FROM helper_event WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);

        return $statement->rowCount() > 0;
    }

    /**
     * Writes the shifts and assignments of an event.
     *
     * @param HelperEvent $event    The event.
     * @param string      $eventHex Hex id of the event.
     */
    private function saveShifts(HelperEvent $event, string $eventHex): void
    {
        $connection = $this->connection();
        $keep       = array_map(static fn (HelperShift $shift): string => Uuid::toHex($shift->getId()), $event->getShifts());
        $existing   = $connection->prepare('SELECT HEX(id) FROM helper_shift WHERE event_id = UNHEX(:id)');
        $existing->execute(['id' => $eventHex]);
        foreach ($existing->fetchAll(PDO::FETCH_COLUMN) as $hex) {
            if (!in_array(strtolower((string) $hex), $keep, true)) {
                $connection->prepare('DELETE FROM helper_shift WHERE id = UNHEX(:id)')->execute(['id' => $hex]);
            }
        }
        $upsert = $connection->prepare(
            'INSERT INTO helper_shift (id, event_id, number, start_time, end_time) VALUES (UNHEX(:id), UNHEX(:event), :number, :start, :end)'
            . ' ON DUPLICATE KEY UPDATE start_time = VALUES(start_time), end_time = VALUES(end_time)'
        );
        foreach ($event->getShifts() as $shift) {
            $upsert->execute([
                'id' => Uuid::toHex($shift->getId()), 'event' => $eventHex, 'number' => $shift->getNumber(),
                'start' => $shift->getStartTime(), 'end' => $shift->getEndTime(),
            ]);
            $this->saveAssignments($shift);
        }
    }

    /**
     * Writes the assignments of a shift.
     *
     * @param HelperShift $shift The shift.
     */
    private function saveAssignments(HelperShift $shift): void
    {
        $connection = $this->connection();
        $shiftHex   = Uuid::toHex($shift->getId());
        $keep       = [];
        foreach ($shift->getAssignments() as $assignment) {
            if ($assignment->getId() === null) {
                $assignment->setId(Uuid::generate());
            }
            $keep[] = Uuid::toHex((string) $assignment->getId());
        }
        $existing = $connection->prepare('SELECT HEX(id) FROM helper_assignment WHERE shift_id = UNHEX(:id)');
        $existing->execute(['id' => $shiftHex]);
        foreach ($existing->fetchAll(PDO::FETCH_COLUMN) as $hex) {
            if (!in_array(strtolower((string) $hex), $keep, true)) {
                $connection->prepare('DELETE FROM helper_assignment WHERE id = UNHEX(:id)')->execute(['id' => $hex]);
            }
        }
        $upsert = $connection->prepare(
            'INSERT INTO helper_assignment (id, shift_id, assignment_type_id, label, start_at, end_at, description, info_url,'
            . ' minimum_age, helper_id, credited_person_id, substitute_name, substitute_phone, age_confirmed,'
            . ' substitute_confirmed, status, remark, signed_up_at) VALUES (UNHEX(:id), UNHEX(:shift), UNHEX(:type), :label,'
            . ' :start, :end, :description, :url, :age, UNHEX(:helper), UNHEX(:credit), :sname, :sphone, :aconf, :sconf,'
            . ' :status, :remark, :signed) ON DUPLICATE KEY UPDATE start_at = VALUES(start_at), end_at = VALUES(end_at),'
            . ' helper_id = VALUES(helper_id), credited_person_id = VALUES(credited_person_id),'
            . ' substitute_name = VALUES(substitute_name), substitute_phone = VALUES(substitute_phone),'
            . ' age_confirmed = VALUES(age_confirmed), substitute_confirmed = VALUES(substitute_confirmed),'
            . ' status = VALUES(status), remark = VALUES(remark), signed_up_at = VALUES(signed_up_at)'
        );
        $groupDelete = $connection->prepare('DELETE FROM helper_assignment_group WHERE assignment_id = UNHEX(:id)');
        $groupInsert = $connection->prepare(
            'INSERT INTO helper_assignment_group (assignment_id, group_id) VALUES (UNHEX(:id), UNHEX(:group))'
        );
        $hexOrNull = static fn (?string $id): ?string => $id === null ? null : Uuid::toHex($id);
        foreach ($shift->getAssignments() as $assignment) {
            $values = $assignment->toStorage();
            $hex    = Uuid::toHex((string) $values['id']);
            $upsert->execute([
                'id' => $hex, 'shift' => $shiftHex, 'type' => $hexOrNull($values['assignmentTypeId']), 'label' => $values['label'],
                'start' => $values['startAt'] . ':00', 'end' => $values['endAt'] . ':00',
                'description' => $values['description'], 'url' => $values['infoUrl'], 'age' => $values['minimumAge'],
                'helper' => $hexOrNull($values['helperId']), 'credit' => $hexOrNull($values['creditedPersonId']),
                'sname' => $values['substituteName'], 'sphone' => $values['substitutePhone'],
                'aconf' => (int) $values['ageConfirmed'], 'sconf' => (int) $values['substituteConfirmed'],
                'status' => $values['status'], 'remark' => $values['remark'], 'signed' => $values['signedUpAt'],
            ]);
            $groupDelete->execute(['id' => $hex]);
            foreach ($values['groupIds'] as $groupId) {
                $groupInsert->execute(['id' => $hex, 'group' => Uuid::toHex($groupId)]);
            }
        }
    }

    /**
     * Builds an event with shifts and assignments from a database row.
     *
     * @param array<string, mixed> $row The row of `helper_event`.
     *
     * @return HelperEvent The event.
     */
    protected function hydrate(array $row): HelperEvent
    {
        $event = new HelperEvent();
        $event->setId(Uuid::fromBinary((string) $row['id']));
        $event->setLabel((string) $row['label']);
        $event->setEventTypeId(Uuid::fromBinary((string) $row['event_type_id']));
        $event->setDate((string) $row['event_date']);
        $event->setTimes(substr((string) $row['start_time'], 0, 5), substr((string) $row['end_time'], 0, 5));
        $event->setSeasonId($row['season_id'] === null ? null : (int) $row['season_id']);
        $event->setLocation($row['location'] === null ? null : (string) $row['location']);
        $event->setRemark($row['remark'] === null ? null : (string) $row['remark']);
        $games = $this->connection()->prepare('SELECT team_event_id, seen_date, seen_start, seen_status FROM helper_event_game WHERE event_id = :id');
        $games->execute(['id' => $row['id']]);
        $gameIds = [];
        $seen    = [];
        foreach ($games->fetchAll() as $game) {
            $gameId    = Uuid::fromBinary((string) $game['team_event_id']);
            $gameIds[] = $gameId;
            if ($game['seen_date'] !== null) {
                $seen[$gameId] = ['date' => (string) $game['seen_date'], 'startTime' => substr((string) $game['seen_start'], 0, 5), 'status' => (string) $game['seen_status']];
            }
        }
        $event->setGameIds($gameIds);
        $event->setSeenGames($seen);
        $event->setReminderDays($row['reminder_days']);
        $event->setReminderSentAt($row['reminder_sent_at'] === null ? null : (string) $row['reminder_sent_at']);
        $event->setStatus((string) $row['status']);

        $shifts    = $this->connection()->prepare('SELECT * FROM helper_shift WHERE event_id = :id ORDER BY number');
        $shifts->execute(['id' => $row['id']]);
        $result    = [];
        $assignmentsOf = $this->connection()->prepare('SELECT * FROM helper_assignment WHERE shift_id = :id ORDER BY start_at, label, id');
        $groupsOf      = $this->connection()->prepare('SELECT group_id FROM helper_assignment_group WHERE assignment_id = :id');
        foreach ($shifts->fetchAll() as $shiftRow) {
            $shift = new HelperShift(
                (int) $shiftRow['number'],
                substr((string) $shiftRow['start_time'], 0, 5),
                substr((string) $shiftRow['end_time'], 0, 5),
                Uuid::fromBinary((string) $shiftRow['id'])
            );
            $assignmentsOf->execute(['id' => $shiftRow['id']]);
            $assignments = [];
            foreach ($assignmentsOf->fetchAll() as $a) {
                $groupsOf->execute(['id' => $a['id']]);
                $binary = static fn (mixed $value): ?string => $value === null ? null : Uuid::fromBinary((string) $value);
                $assignments[] = HelperAssignment::fromStorage([
                    'id' => Uuid::fromBinary((string) $a['id']), 'assignmentTypeId' => $binary($a['assignment_type_id']),
                    'label' => $a['label'], 'startAt' => substr((string) $a['start_at'], 0, 16), 'endAt' => substr((string) $a['end_at'], 0, 16),
                    'description' => $a['description'], 'infoUrl' => $a['info_url'], 'minimumAge' => $a['minimum_age'],
                    'groupIds' => array_map(static fn (string $b): string => Uuid::fromBinary($b), $groupsOf->fetchAll(PDO::FETCH_COLUMN)),
                    'helperId' => $binary($a['helper_id']), 'creditedPersonId' => $binary($a['credited_person_id']),
                    'substituteName' => $a['substitute_name'], 'substitutePhone' => $a['substitute_phone'],
                    'ageConfirmed' => $a['age_confirmed'], 'substituteConfirmed' => $a['substitute_confirmed'],
                    'status' => $a['status'], 'remark' => $a['remark'], 'signedUpAt' => $a['signed_up_at'],
                ]);
            }
            $shift->setAssignments($assignments);
            $result[] = $shift;
        }
        $event->setShifts($result);

        return $event;
    }
}
