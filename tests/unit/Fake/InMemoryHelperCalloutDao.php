<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\HelperCalloutDao;
use Clubhuesli\Uuid;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Callout DAO keeping its data in memory, used by the tests.
 */
final class InMemoryHelperCalloutDao extends HelperCalloutDao
{
    /** @var array<int, array{id: string, callout: array<string, mixed>, recipients: array<int, array<string, mixed>>}> Stored callouts. */
    private array $callouts = [];

    /**
     * {@inheritDoc}
     */
    public function save(array $callout, array $recipients): string
    {
        $id               = Uuid::generate();
        $this->callouts[] = ['id' => $id, 'callout' => $callout, 'recipients' => $recipients];

        return $id;
    }

    /**
     * {@inheritDoc}
     */
    public function findByEvent(string $eventId): array
    {
        $rows = [];
        foreach (array_reverse($this->callouts) as $stored) {
            if ($stored['callout']['eventId'] !== $eventId) {
                continue;
            }
            $rows[] = [
                'id' => $stored['id'], 'includeSatisfiedPlayers' => $stored['callout']['includeSatisfiedPlayers'],
                'includeCoaches' => $stored['callout']['includeCoaches'], 'includeOtherHelpers' => $stored['callout']['includeOtherHelpers'],
                'includeConflicts' => $stored['callout']['includeConflicts'],
                'message' => $stored['callout']['message'], 'sentAt' => $stored['callout']['sentAt'],
                'recipientCount' => count(array_filter($stored['recipients'], static fn (array $row): bool => !$row['excluded'])),
            ];
        }

        return $rows;
    }

    /**
     * {@inheritDoc}
     */
    public function lastSentTo(string $eventId): array
    {
        $last = [];
        foreach ($this->callouts as $stored) {
            if ($stored['callout']['eventId'] !== $eventId) {
                continue;
            }
            foreach ($stored['recipients'] as $row) {
                if (!$row['excluded']) {
                    $last[$row['personId']] = new DateTimeImmutable($stored['callout']['sentAt'], new DateTimeZone('UTC'));
                }
            }
        }

        return $last;
    }

    /**
     * Moves the callouts of an event back in time (test helper for the minimum interval).
     *
     * @param string $eventId Id of the event.
     * @param int    $hours   Hours to move back.
     */
    public function age(string $eventId, int $hours): void
    {
        foreach ($this->callouts as &$stored) {
            if ($stored['callout']['eventId'] === $eventId) {
                $stored['callout']['sentAt'] = (new DateTimeImmutable($stored['callout']['sentAt'], new DateTimeZone('UTC')))
                    ->modify("-{$hours} hours")->format('Y-m-d H:i:s');
            }
        }
    }
}
