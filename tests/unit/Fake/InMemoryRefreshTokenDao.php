<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\RefreshTokenDao;

/**
 * Refresh tokens kept in memory, for tests without a database.
 */
final class InMemoryRefreshTokenDao extends RefreshTokenDao
{
    /** @var array<string, array<string, mixed>> The rows by hash. */
    private array $rows = [];

    public function __construct()
    {
    }

    /**
     * {@inheritDoc}
     */
    public function add(array $row, int $now): void
    {
        $this->rows[$row['hash']] = $row + ['rotatedAt' => null, 'revokedAt' => null];
    }

    /**
     * {@inheritDoc}
     */
    public function find(string $hash): ?array
    {
        return $this->rows[$hash] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    public function markRotated(string $hash, int $now): bool
    {
        if (!isset($this->rows[$hash]) || $this->rows[$hash]['rotatedAt'] !== null || $this->rows[$hash]['revokedAt'] !== null) {
            return false;
        }
        $this->rows[$hash]['rotatedAt'] = $now;

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function revokeFamily(string $familyId, int $now): void
    {
        foreach ($this->rows as $hash => $row) {
            if ($row['familyId'] === $familyId && $row['revokedAt'] === null) {
                $this->rows[$hash]['revokedAt'] = $now;
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function revokeAllOf(string $personId, int $now): void
    {
        foreach ($this->rows as $hash => $row) {
            if ($row['personId'] === $personId && $row['revokedAt'] === null) {
                $this->rows[$hash]['revokedAt'] = $now;
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function deleteExpired(int $now): int
    {
        $before     = count($this->rows);
        $this->rows = array_filter($this->rows, static fn (array $row): bool => $row['expiresAt'] > $now && !($row['revokedAt'] !== null && $row['revokedAt'] <= $now - 86400));

        return $before - count($this->rows);
    }

    /**
     * Moves the exchange of all tokens back in time (for tests of the reuse detection).
     *
     * @param int $seconds Seconds.
     */
    public function ageRotations(int $seconds): void
    {
        foreach ($this->rows as $hash => $row) {
            if ($row['rotatedAt'] !== null) {
                $this->rows[$hash]['rotatedAt'] = $row['rotatedAt'] - $seconds;
            }
        }
    }

    /**
     * Counts the tokens of a person that are neither revoked nor expired nor rotated (for tests).
     *
     * @param string $personId Id of the person.
     * @param int    $now      Current time.
     *
     * @return int The number of usable tokens.
     */
    public function countUsable(string $personId, int $now): int
    {
        return count(array_filter(
            $this->rows,
            static fn (array $row): bool => $row['personId'] === $personId && $row['revokedAt'] === null && $row['rotatedAt'] === null && $row['expiresAt'] > $now
        ));
    }
}
