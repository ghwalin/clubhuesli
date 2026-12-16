<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\HelperAssignmentTypeDao;
use Clubhuesli\Model\HelperAssignmentType;
use Clubhuesli\Uuid;

/**
 * Assignment type DAO keeping its data in memory, used by the tests.
 */
final class InMemoryHelperAssignmentTypeDao extends HelperAssignmentTypeDao
{
    /** @var array<string, HelperAssignmentType> Stored types, keyed by id. */
    private array $types = [];

    /** @var array<string, true> Ids of the types that an event type or an assignment refers to. */
    private array $used = [];

    /**
     * {@inheritDoc}
     */
    public function findAll(): array
    {
        $types = array_values($this->types);
        usort($types, static fn (HelperAssignmentType $a, HelperAssignmentType $b): int => strcmp((string) $a->getLabel(), (string) $b->getLabel()));

        return $types;
    }

    /**
     * {@inheritDoc}
     */
    public function find(string $id): ?HelperAssignmentType
    {
        return $this->types[strtolower($id)] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    public function findByLabel(string $label): ?HelperAssignmentType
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
    public function save(HelperAssignmentType $type): string
    {
        $id = $type->getId() ?? Uuid::generate();
        $type->setId($id);
        $this->types[$id] = $type;

        return $id;
    }

    /**
     * {@inheritDoc}
     */
    public function isInUse(string $id): bool
    {
        return isset($this->used[strtolower($id)]);
    }

    /**
     * Marks a type as used (by an event type or an assignment), as the real tables would.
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
