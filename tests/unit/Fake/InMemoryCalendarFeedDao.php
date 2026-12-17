<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\CalendarFeedDao;

/**
 * Calendar link DAO keeping the links in memory, used by the API tests.
 */
final class InMemoryCalendarFeedDao extends CalendarFeedDao
{
    /** @var array<string, array{hash: string, createdAt: string}> Links by person id. */
    private array $links = [];

    /**
     * {@inheritDoc}
     */
    public function createdAtOf(string $personId): ?string
    {
        return $this->links[strtolower($personId)]['createdAt'] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    public function findPersonId(string $tokenHash): ?string
    {
        foreach ($this->links as $personId => $link) {
            if ($link['hash'] === $tokenHash) {
                return $personId;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function replace(string $personId, string $tokenHash): void
    {
        $this->links[strtolower($personId)] = ['hash' => $tokenHash, 'createdAt' => gmdate('Y-m-d H:i:s')];
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $personId): bool
    {
        $existed = isset($this->links[strtolower($personId)]);
        unset($this->links[strtolower($personId)]);

        return $existed;
    }
}
