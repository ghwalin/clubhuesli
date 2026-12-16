<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\RecoveryRequestDao;
use DateTimeImmutable;

/**
 * Request counter kept in memory, used by the tests.
 */
final class InMemoryRecoveryRequestDao extends RecoveryRequestDao
{
    /** @var array<int, array{bucket: string, at: int}> The requests. */
    private array $requests = [];

    public function __construct()
    {
    }

    /**
     * {@inheritDoc}
     */
    public function record(string $bucket): void
    {
        $this->requests[] = ['bucket' => $bucket, 'at' => time()];
    }

    /**
     * {@inheritDoc}
     */
    public function countSince(string $bucket, DateTimeImmutable $since): int
    {
        return count(array_filter(
            $this->requests,
            static fn (array $request): bool => $request['bucket'] === $bucket && $request['at'] >= $since->getTimestamp()
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function purge(DateTimeImmutable $before): void
    {
        $this->requests = array_values(array_filter(
            $this->requests,
            static fn (array $request): bool => $request['at'] >= $before->getTimestamp()
        ));
    }

    /**
     * Moves all requests into the past (test setup: the window of the rate limit passes).
     *
     * @param int $seconds Seconds to move.
     */
    public function age(int $seconds): void
    {
        foreach ($this->requests as $index => $request) {
            $this->requests[$index]['at'] -= $seconds;
        }
    }
}
