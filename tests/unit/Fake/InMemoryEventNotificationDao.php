<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\EventNotificationDao;

/**
 * Log of the reminders kept in memory, used by the tests.
 */
final class InMemoryEventNotificationDao extends EventNotificationDao
{
    /** @var array<string, array{eventId: string, personId: string, days: int, eventStart: string, hash: string|null}> Rows. */
    private array $rows = [];

    /**
     * {@inheritDoc}
     */
    public function sentDays(string $eventId, string $eventStart): array
    {
        $result = [];
        foreach ($this->rows as $row) {
            if ($row['eventId'] === $eventId && $row['eventStart'] === $eventStart) {
                $result[strtolower($row['personId'])][] = $row['days'];
            }
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function record(string $eventId, string $personId, int $daysBefore, string $eventStart, string $sentAt, ?string $tokenHash): bool
    {
        $key = implode('|', [$eventId, strtolower($personId), $daysBefore, $eventStart]);
        if (isset($this->rows[$key])) {
            return false;
        }
        $this->rows[$key] = ['eventId' => $eventId, 'personId' => $personId, 'days' => $daysBefore, 'eventStart' => $eventStart, 'hash' => $tokenHash];

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function findByTokenHash(string $tokenHash): ?array
    {
        foreach ($this->rows as $row) {
            if ($row['hash'] === $tokenHash) {
                return ['eventId' => $row['eventId'], 'personId' => $row['personId'], 'eventStart' => $row['eventStart']];
            }
        }

        return null;
    }
}
