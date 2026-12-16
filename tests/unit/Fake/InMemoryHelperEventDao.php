<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\HelperEventDao;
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
