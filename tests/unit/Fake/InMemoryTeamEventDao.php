<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\TeamEvent;
use Clubhuesli\Uuid;

/**
 * Event DAO keeping its data in memory, used by the tests.
 */
final class InMemoryTeamEventDao extends TeamEventDao
{
    /** @var array<string, TeamEvent> Stored events, keyed by id. */
    private array $events = [];

    /**
     * {@inheritDoc}
     */
    public function find(string $id): ?TeamEvent
    {
        return $this->events[strtolower($id)] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    public function findByTeam(string $teamId, ?string $from = null, ?string $to = null, ?EventKind $kind = null): array
    {
        $found = array_filter($this->events, static fn (TeamEvent $event): bool => $event->getTeamId() === $teamId
            && ($from === null || $event->getDate() >= $from)
            && ($to === null || $event->getDate() <= $to)
            && ($kind === null || $event->getKind() === $kind));
        usort($found, static fn (TeamEvent $a, TeamEvent $b): int => [$a->getDate(), $a->getStartTime()] <=> [$b->getDate(), $b->getStartTime()]);

        return array_values($found);
    }

    /**
     * {@inheritDoc}
     */
    public function findSeriesFrom(string $seriesId, string $date, string $startTime): array
    {
        $found = array_filter($this->events, static fn (TeamEvent $event): bool => $event->getSeriesId() === $seriesId
            && ([$event->getDate(), $event->getStartTime()] >= [$date, $startTime]));
        usort($found, static fn (TeamEvent $a, TeamEvent $b): int => [$a->getDate(), $a->getStartTime()] <=> [$b->getDate(), $b->getStartTime()]);

        return array_values($found);
    }

    /**
     * {@inheritDoc}
     */
    public function save(TeamEvent $event): string
    {
        $id = $event->getId() ?? Uuid::generate();
        $event->setId($id);
        $event->setCreatedAt($event->getCreatedAt() ?? date('Y-m-d H:i:s'));
        $this->events[strtolower($id)] = $event;

        return $id;
    }

    /**
     * {@inheritDoc}
     */
    public function saveAll(array $events): void
    {
        foreach ($events as $event) {
            $this->save($event);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $id): bool
    {
        $exists = isset($this->events[strtolower($id)]);
        unset($this->events[strtolower($id)]);

        return $exists;
    }
}
