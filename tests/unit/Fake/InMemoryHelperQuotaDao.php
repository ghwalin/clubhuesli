<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\HelperQuotaDao;

/**
 * Quota DAO keeping its data in memory, used by the tests.
 */
final class InMemoryHelperQuotaDao extends HelperQuotaDao
{
    /** @var array<int, array<string, int>> Numbers per season and team. */
    private array $quotas = [];

    /** @var array<int, array<string, array{required: int, reason: string|null}>> Overrides per season and player. */
    private array $overrides = [];

    /**
     * {@inheritDoc}
     */
    public function quotasOf(int $seasonId): array
    {
        return $this->quotas[$seasonId] ?? [];
    }

    /**
     * {@inheritDoc}
     */
    public function saveQuota(int $seasonId, string $groupId, int $required): void
    {
        $this->quotas[$seasonId][strtolower($groupId)] = $required;
    }

    /**
     * {@inheritDoc}
     */
    public function overridesOf(int $seasonId): array
    {
        return $this->overrides[$seasonId] ?? [];
    }

    /**
     * {@inheritDoc}
     */
    public function saveOverride(int $seasonId, string $personId, int $required, ?string $reason): void
    {
        $this->overrides[$seasonId][strtolower($personId)] = ['required' => $required, 'reason' => $reason];
    }

    /**
     * {@inheritDoc}
     */
    public function deleteOverride(int $seasonId, string $personId): bool
    {
        $found = isset($this->overrides[$seasonId][strtolower($personId)]);
        unset($this->overrides[$seasonId][strtolower($personId)]);

        return $found;
    }
}
