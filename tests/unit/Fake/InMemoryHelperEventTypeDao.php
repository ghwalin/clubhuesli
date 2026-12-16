<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\HelperEventTypeDao;
use Clubhuesli\Model\HelperEventType;
use Clubhuesli\Uuid;

/**
 * Event type DAO keeping its data in memory, used by the tests.
 *
 * It tells the in-memory assignment type DAO which types its positions use, as the foreign key does in the database.
 */
final class InMemoryHelperEventTypeDao extends HelperEventTypeDao
{
    /** @var array<string, HelperEventType> Stored types, keyed by id. */
    private array $types = [];

    /** @var array<string, true> Ids of the event types that a captured event refers to. */
    private array $used = [];

    /**
     * @param InMemoryHelperAssignmentTypeDao|null $assignmentTypes Assignment types that the positions refer to.
     * @param InMemoryHelperEventDao|null          $events          Events that use event types.
     */
    public function __construct(
        private readonly ?InMemoryHelperAssignmentTypeDao $assignmentTypes = null,
        private readonly ?InMemoryHelperEventDao $events = null,
    ) {
        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    public function findAll(): array
    {
        $types = array_values($this->types);
        usort($types, static fn (HelperEventType $a, HelperEventType $b): int => strcmp((string) $a->getLabel(), (string) $b->getLabel()));

        return $types;
    }

    /**
     * {@inheritDoc}
     */
    public function find(string $id): ?HelperEventType
    {
        return $this->types[strtolower($id)] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    public function findByLabel(string $label): ?HelperEventType
    {
        foreach ($this->types as $type) {
            if ($type->getLabel() === $label) {
                return $type;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function save(HelperEventType $type): string
    {
        $id = $type->getId() ?? Uuid::generate();
        $type->setId($id);
        // store a copy so that a later change of the object does not change the stored type
        $copy = new HelperEventType();
        $copy->setId($id);
        $copy->setLabel($type->getLabel());
        $copy->setStatus($type->getStatus());
        $copy->setPositions($type->getPositions());
        $this->types[$id] = $copy;
        foreach ($type->getPositions() as $position) {
            $this->assignmentTypes?->markInUse($position['assignmentTypeId']);
        }

        return $id;
    }

    /**
     * {@inheritDoc}
     */
    public function isInUse(string $id): bool
    {
        return isset($this->used[strtolower($id)]) || ($this->events?->usesEventType($id) ?? false);
    }

    /**
     * Marks an event type as used by a captured event, as the real table would.
     *
     * @param string $id Id of the type.
     */
    public function markInUse(string $id): void
    {
        $this->used[strtolower($id)] = true;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $id): bool
    {
        $found = isset($this->types[strtolower($id)]);
        unset($this->types[strtolower($id)]);

        return $found;
    }
}
