<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Uuid;

/**
 * Helper event DAO keeping its data in memory, used by the tests. Events are stored as copies, as a database would.
 */
final class InMemoryHelperEventDao extends HelperEventDao
{
    /** @var array<string, string> Serialised events, keyed by id. */
    private array $events = [];

    /**
     * {@inheritDoc}
     */
    public function findAll(?string $from = null, ?string $status = null): array
    {
        $events = array_map(static fn (string $data): HelperEvent => unserialize($data), array_values($this->events));
        $events = array_values(array_filter(
            $events,
            static fn (HelperEvent $event): bool => ($from === null || (string) $event->getDate() >= $from)
                && ($status === null || $event->getStatus()->value === $status)
        ));
        usort($events, static fn (HelperEvent $a, HelperEvent $b): int => [$a->getDate(), $a->getStartTime(), $a->getLabel()] <=> [$b->getDate(), $b->getStartTime(), $b->getLabel()]);

        return $events;
    }

    /**
     * {@inheritDoc}
     */
    public function find(string $id): ?HelperEvent
    {
        $data = $this->events[strtolower($id)] ?? null;

        return $data === null ? null : unserialize($data);
    }

    /**
     * {@inheritDoc}
     */
    public function findByAssignment(string $assignmentId): ?HelperEvent
    {
        foreach ($this->findAll() as $event) {
            if ($event->shiftOf(strtolower($assignmentId)) !== null) {
                return $event;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function save(HelperEvent $event): string
    {
        $id = $event->getId() ?? Uuid::generate();
        $event->setId($id);
        foreach ($event->getShifts() as $shift) {
            foreach ($shift->getAssignments() as $assignment) {
                $assignment->getId() ?? $assignment->setId(Uuid::generate());
            }
        }
        $this->events[$id] = serialize($event);

        return $id;
    }

    /** @var array<int, array{assignmentId: string, field: string, old: ?string, new: ?string, by: ?string}> Logged changes. */
    private array $log = [];

    /**
     * {@inheritDoc}
     */
    public function eventIdOfGame(string $gameId): ?string
    {
        foreach ($this->events as $id => $data) {
            if (in_array($gameId, unserialize($data)->getGameIds(), true)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function register(string $assignmentId, array $values): bool
    {
        $event = $this->findByAssignment($assignmentId);
        if ($event === null) {
            return false;
        }
        foreach ($event->getShifts() as $shift) {
            $assignments = $shift->getAssignments();
            foreach ($assignments as $index => $assignment) {
                if ($assignment->getId() === strtolower($assignmentId)) {
                    if ($assignment->hasHelper()) {
                        return false;
                    }
                    $assignments[$index] = HelperAssignment::fromStorage(
                        $values + ['status' => 'angemeldet'] + $assignment->toStorage()
                    );
                    $shift->setAssignments($assignments);
                    $this->save($event);

                    return true;
                }
            }
        }

        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function findAssignmentsOfHelper(string $personId): array
    {
        $result = [];
        foreach ($this->findAll() as $event) {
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
     * {@inheritDoc}
     */
    public function logChange(string $assignmentId, string $field, ?string $oldValue, ?string $newValue, ?string $changedBy): void
    {
        $this->log[] = ['assignmentId' => $assignmentId, 'field' => $field, 'old' => $oldValue, 'new' => $newValue, 'by' => $changedBy];
    }

    /**
     * Returns the logged changes of an assignment.
     *
     * @param string $assignmentId Id of the assignment.
     *
     * @return array<int, array{assignmentId: string, field: string, old: ?string, new: ?string, by: ?string}> The entries.
     */
    public function logOf(string $assignmentId): array
    {
        return array_values(array_filter($this->log, static fn (array $entry): bool => $entry['assignmentId'] === $assignmentId));
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $id): bool
    {
        $found = isset($this->events[strtolower($id)]);
        unset($this->events[strtolower($id)]);

        return $found;
    }

    /**
     * Tells whether a captured event uses an event type.
     *
     * @param string $eventTypeId Id of the event type.
     *
     * @return bool True when an event refers to the type.
     */
    public function usesEventType(string $eventTypeId): bool
    {
        foreach ($this->findAll() as $event) {
            if ($event->getEventTypeId() === strtolower($eventTypeId)) {
                return true;
            }
        }

        return false;
    }
}
