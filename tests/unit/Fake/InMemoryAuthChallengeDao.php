<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Auth\WebAuthn;
use Clubhuesli\Dao\AuthChallengeDao;

/**
 * Challenges kept in memory, for tests without a database.
 */
final class InMemoryAuthChallengeDao extends AuthChallengeDao
{
    /** @var array<string, array{purpose: string, personId: ?string, ip: ?string, expires: int}> The challenges by value. */
    private array $challenges = [];

    public function __construct()
    {
    }

    /**
     * {@inheritDoc}
     */
    public function issue(string $purpose, ?string $personId = null, ?string $ip = null): string
    {
        $challenge = WebAuthn::newChallenge();
        $this->challenges[$challenge] = [
            'purpose' => $purpose, 'personId' => $personId, 'ip' => $ip, 'expires' => time() + self::LIFETIME_SECONDS,
        ];

        return $challenge;
    }

    /**
     * {@inheritDoc}
     */
    public function consume(string $challenge, string $purpose, ?string $personId = null): bool
    {
        $row = $this->challenges[$challenge] ?? null;
        if ($row === null || $row['purpose'] !== $purpose || $row['personId'] !== $personId || $row['expires'] <= time()) {
            return false;
        }
        unset($this->challenges[$challenge]);

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function countOpen(?string $ip): int
    {
        return count(array_filter(
            $this->challenges,
            static fn (array $row): bool => $ip !== null && $row['ip'] === $ip && $row['expires'] > time()
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function deleteExpired(): int
    {
        $before           = count($this->challenges);
        $this->challenges = array_filter($this->challenges, static fn (array $row): bool => $row['expires'] > time());

        return $before - count($this->challenges);
    }

    /**
     * Lets every challenge expire (for tests).
     */
    public function expireAll(): void
    {
        foreach ($this->challenges as $key => $row) {
            $this->challenges[$key]['expires'] = time() - 1;
        }
    }
}
