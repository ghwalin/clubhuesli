<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\PersonNotificationDao;

/**
 * Notification queue kept in memory, used by the tests.
 */
final class InMemoryPersonNotificationDao extends PersonNotificationDao
{
    /** @var array<int, array{id: int, personId: string, kind: string, createdBy: string, createdAt: string, attempts: int, sent: bool, error: string|null}> Rows. */
    private array $rows = [];

    /** @var int Last used id. */
    private int $lastId = 0;

    public function __construct()
    {
    }

    /**
     * {@inheritDoc}
     */
    public function add(string $personId, string $kind, string $createdBy): void
    {
        foreach ($this->rows as $row) {
            if ($row['personId'] === $personId && $row['kind'] === $kind) {
                return;
            }
        }
        $id = ++$this->lastId;
        $this->rows[$id] = [
            'id' => $id, 'personId' => $personId, 'kind' => $kind, 'createdBy' => $createdBy,
            'createdAt' => date('Y-m-d H:i:s'), 'attempts' => 0, 'sent' => false, 'error' => null,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function findPending(string $kind): array
    {
        $pending = [];
        foreach ($this->rows as $row) {
            if ($row['kind'] === $kind && !$row['sent']) {
                $pending[] = [
                    'id' => $row['id'], 'personId' => $row['personId'], 'createdBy' => $row['createdBy'],
                    'createdAt' => $row['createdAt'], 'attempts' => $row['attempts'],
                ];
            }
        }

        return $pending;
    }

    /**
     * {@inheritDoc}
     */
    public function markSent(int $id): void
    {
        $this->rows[$id]['sent']  = true;
        $this->rows[$id]['error'] = null;
    }

    /**
     * {@inheritDoc}
     */
    public function markFailed(int $id, string $error): void
    {
        $this->rows[$id]['attempts']++;
        $this->rows[$id]['error'] = $error;
    }

    /**
     * Returns the last error of a notification (test helper).
     *
     * @param int $id Id of the notification.
     *
     * @return string|null The error, or null.
     */
    public function errorOf(int $id): ?string
    {
        return $this->rows[$id]['error'] ?? null;
    }
}
