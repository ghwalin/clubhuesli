<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Model\Group;
use Clubhuesli\Uuid;

/**
 * Group DAO keeping its data in memory, used by the tests.
 */
final class InMemoryGroupDao extends GroupDao
{
    /** @var array<string, Group> Stored groups, keyed by id. */
    private array $groups = [];

    /** @var array<int, array{0: string, 1: string}> Parent/child links. */
    private array $links = [];

    /** @var array<string, array{days: array<int, int>, changedOn: string|null}> Reminder settings, keyed by group id. */
    private array $reminders = [];

    /**
     * {@inheritDoc}
     */
    public function reminderSetting(string $id): array
    {
        return $this->reminders[strtolower($id)] ?? ['days' => [10, 5], 'changedOn' => null];
    }

    /**
     * {@inheritDoc}
     */
    public function saveReminderSetting(string $id, array $days, string $today): void
    {
        $this->reminders[strtolower($id)] = ['days' => $days, 'changedOn' => $today];
    }

    /**
     * {@inheritDoc}
     */
    public function findAll(): array
    {
        $groups = array_values($this->groups);
        usort($groups, static fn (Group $a, Group $b): int => strcmp((string) $a->getName(), (string) $b->getName()));

        return $groups;
    }

    /**
     * {@inheritDoc}
     */
    public function find(string $id): ?Group
    {
        return $this->groups[$id] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    public function findByName(string $name): ?Group
    {
        foreach ($this->groups as $group) {
            if ($group->getName() === $name) {
                return $group;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function save(Group $group): string
    {
        $id = $group->getId() ?? Uuid::generate();
        $group->setId($id);
        $this->groups[$id] = $group;

        return $id;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $id): void
    {
        unset($this->groups[$id]);
        $this->links = array_values(array_filter(
            $this->links,
            static fn (array $link): bool => $link[0] !== $id && $link[1] !== $id
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function findLinks(): array
    {
        return $this->links;
    }

    /**
     * {@inheritDoc}
     */
    public function addLink(string $parentId, string $childId): void
    {
        $this->links[] = [$parentId, $childId];
    }

    /**
     * {@inheritDoc}
     */
    public function removeLink(string $parentId, string $childId): bool
    {
        $before      = count($this->links);
        $this->links = array_values(array_filter(
            $this->links,
            static fn (array $link): bool => $link !== [$parentId, $childId]
        ));

        return count($this->links) < $before;
    }
}
