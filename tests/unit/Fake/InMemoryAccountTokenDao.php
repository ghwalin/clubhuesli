<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\AccountTokenDao;
use Clubhuesli\Uuid;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Token DAO keeping the invitation tokens in memory, used by the API tests.
 */
final class InMemoryAccountTokenDao extends AccountTokenDao implements TokenFixture
{
    /** @var array<string, array<string, mixed>> Tokens by id. */
    private array $tokens = [];

    /**
     * {@inheritDoc}
     */
    public function add(
        string $personId,
        string $purpose,
        string $tokenHash,
        DateTimeImmutable $validUntil,
        ?string $createdBy,
    ): string {
        $id = Uuid::generate();
        $this->tokens[$id] = [
            'id'         => $id,
            'personId'   => strtolower($personId),
            'purpose'    => $purpose,
            'tokenHash'  => $tokenHash,
            'validUntil' => $validUntil,
            'createdAt'  => new DateTimeImmutable('now', new DateTimeZone('UTC')),
            'createdBy'  => $createdBy === null ? null : strtolower($createdBy),
            'usedAt'     => null,
        ];

        return $id;
    }

    /**
     * {@inheritDoc}
     */
    public function findByHash(string $tokenHash): ?array
    {
        foreach ($this->tokens as $token) {
            if ($token['tokenHash'] === $tokenHash) {
                return $token;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function findLatest(string $personId, string $purpose): ?array
    {
        $latest = null;
        foreach ($this->tokens as $token) {
            if ($token['personId'] === strtolower($personId) && $token['purpose'] === $purpose) {
                $latest = $token;
            }
        }

        return $latest;
    }

    /**
     * {@inheritDoc}
     */
    public function wasCreatedBy(string $personId, string $createdBy): bool
    {
        foreach ($this->tokens as $token) {
            if ($token['personId'] === strtolower($personId) && $token['createdBy'] === strtolower($createdBy)) {
                return true;
            }
        }

        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function discardOpen(string $personId, string $purpose): void
    {
        foreach ($this->tokens as $id => $token) {
            if ($token['personId'] === strtolower($personId) && $token['purpose'] === $purpose && $token['usedAt'] === null) {
                unset($this->tokens[$id]);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function markUsed(string $id): bool
    {
        if (!isset($this->tokens[$id]) || $this->tokens[$id]['usedAt'] !== null) {
            return false;
        }
        $this->tokens[$id]['usedAt'] = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function release(string $id): void
    {
        if (isset($this->tokens[$id])) {
            $this->tokens[$id]['usedAt'] = null;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function purge(DateTimeImmutable $before): void
    {
        foreach ($this->tokens as $id => $token) {
            if ($token['validUntil'] < $before || ($token['usedAt'] !== null && $token['usedAt'] < $before)) {
                unset($this->tokens[$id]);
            }
        }
    }

    /**
     * Makes every token of a person older (test setup: lets an invitation expire).
     *
     * @param string $personId Id of the person.
     * @param int    $hours    Hours to move the creation and the expiry into the past.
     */
    public function age(string $personId, int $hours): void
    {
        foreach ($this->tokens as $id => $token) {
            if ($token['personId'] === strtolower($personId)) {
                $interval                       = new DateInterval('PT' . $hours . 'H');
                $this->tokens[$id]['validUntil'] = $token['validUntil']->sub($interval);
                $this->tokens[$id]['createdAt']  = $token['createdAt']->sub($interval);
            }
        }
    }

    /**
     * Counts the tokens of a person that are still open (not used).
     *
     * @param string $personId Id of the person.
     *
     * @return int The number of unused tokens.
     */
    public function countOpen(string $personId): int
    {
        return count(array_filter(
            $this->tokens,
            static fn (array $token): bool => $token['personId'] === strtolower($personId) && $token['usedAt'] === null
        ));
    }
}
