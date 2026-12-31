<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\DataCheckDao;

/**
 * The data checks in memory.
 */
class InMemoryDataCheckDao extends DataCheckDao
{
    /** @var array<string, array<string, mixed>> Rows by id. */
    private array $rows = [];

    public function __construct()
    {
    }

    /**
     * {@inheritDoc}
     */
    public function all(): array
    {
        $rows = array_values($this->rows);
        usort($rows, static fn (array $a, array $b): int => [$a['year'], $a['sentAt']] <=> [$b['year'], $b['sentAt']]);

        return $rows;
    }

    /**
     * {@inheritDoc}
     */
    public function findByTokenHash(string $tokenHash): ?array
    {
        foreach ($this->rows as $row) {
            if ($row['tokenHash'] === $tokenHash) {
                return $row;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function save(array $row): void
    {
        $this->rows[$row['id']] = $row;
    }
}
