<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\AuditLogDao;

/**
 * Audit log DAO keeping the entries in memory, used by the API tests.
 */
final class InMemoryAuditLogDao extends AuditLogDao
{
    /** @var array<int, array<string, mixed>> Entries, oldest first. */
    private array $entries = [];

    /** @var int Last id. */
    private int $lastId = 0;

    /**
     * {@inheritDoc}
     */
    public function add(array $entry): void
    {
        $this->entries[] = [
            'id' => ++$this->lastId, 'loggedAt' => gmdate('Y-m-d H:i:s'), 'kind' => $entry['kind'],
            'personId' => isset($entry['personId']) ? strtolower((string) $entry['personId']) : null,
            'email' => $entry['email'] ?? null,
            'actorId' => isset($entry['actorId']) ? strtolower((string) $entry['actorId']) : null,
            'method' => $entry['method'] ?? null, 'result' => $entry['result'] ?? null,
            'detail' => $entry['detail'] ?? null, 'ip' => $entry['ip'] ?? null,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function find(?string $personId = null, ?string $result = null, ?string $kind = null, int $limit = 200): array
    {
        $found = array_values(array_filter($this->entries, static fn (array $entry): bool =>
            ($personId === null || $entry['personId'] === strtolower($personId))
            && ($result === null || $entry['result'] === $result)
            && ($kind === null || $entry['kind'] === $kind)));

        return array_slice(array_reverse($found), 0, max(1, min(500, $limit)));
    }

    /**
     * {@inheritDoc}
     */
    public function deleteOlderThan(int $days = self::RETENTION_DAYS): int
    {
        $limit  = gmdate('Y-m-d H:i:s', time() - $days * 86400);
        $before = count($this->entries);
        $this->entries = array_values(array_filter($this->entries, static fn (array $entry): bool => $entry['loggedAt'] >= $limit));

        return $before - count($this->entries);
    }

    /**
     * Moves an entry back in time (for tests of the retention).
     *
     * @param int $id   Id of the entry.
     * @param int $days Days to move it back.
     */
    public function ageEntry(int $id, int $days): void
    {
        foreach ($this->entries as $index => $entry) {
            if ($entry['id'] === $id) {
                $this->entries[$index]['loggedAt'] = gmdate('Y-m-d H:i:s', time() - $days * 86400);
            }
        }
    }
}
