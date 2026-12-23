<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\MailQueueDao;

/**
 * Mail queue kept in memory, used by the tests.
 */
final class InMemoryMailQueueDao extends MailQueueDao
{
    /** @var array<int, array{id: int, calloutId: string|null, groupMailId: string|null, to: string, subject: string, body: string, status: string, attempts: int}> Rows. */
    private array $rows = [];

    /** @var int Last used id. */
    private int $lastId = 0;

    public function __construct()
    {
    }

    /**
     * {@inheritDoc}
     */
    public function enqueue(array $mails, ?string $calloutId = null, ?string $groupMailId = null): void
    {
        foreach ($mails as $mail) {
            $id              = ++$this->lastId;
            $this->rows[$id] = ['id' => $id, 'calloutId' => $calloutId, 'groupMailId' => $groupMailId] + $mail + ['status' => self::PENDING, 'attempts' => 0];
        }
    }

    /**
     * {@inheritDoc}
     */
    public function nextPackage(int $limit): array
    {
        $package = [];
        foreach ($this->rows as $row) {
            if ($row['status'] === self::PENDING && count($package) < max(1, $limit)) {
                $package[] = ['id' => $row['id'], 'to' => $row['to'], 'subject' => $row['subject'], 'body' => $row['body'], 'html' => $row['html'] ?? null, 'groupMailId' => $row['groupMailId']];
            }
        }

        return $package;
    }

    /**
     * {@inheritDoc}
     */
    public function markSent(int $id): void
    {
        $this->rows[$id]['status'] = self::SENT;
    }

    /**
     * {@inheritDoc}
     */
    public function markFailed(int $id, string $error, int $maxAttempts): void
    {
        $this->rows[$id]['attempts']++;
        $this->rows[$id]['status'] = $this->rows[$id]['attempts'] >= $maxAttempts ? self::FAILED : self::PENDING;
    }

    /**
     * {@inheritDoc}
     */
    public function statusByCallout(array $calloutIds): array
    {
        $result = [];
        foreach ($calloutIds as $id) {
            $result[$id] = [self::PENDING => 0, self::SENT => 0, self::FAILED => 0];
        }
        foreach ($this->rows as $row) {
            if ($row['calloutId'] !== null && isset($result[$row['calloutId']])) {
                $result[$row['calloutId']][$row['status']]++;
            }
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function statusByGroupMail(array $groupMailIds): array
    {
        $result = [];
        foreach ($groupMailIds as $id) {
            $result[$id] = [self::PENDING => 0, self::SENT => 0, self::FAILED => 0];
        }
        foreach ($this->rows as $row) {
            if ($row['groupMailId'] !== null && isset($result[$row['groupMailId']])) {
                $result[$row['groupMailId']][$row['status']]++;
            }
        }

        return $result;
    }
}
