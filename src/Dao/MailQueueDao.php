<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use DateTimeImmutable;
use PDO;

/**
 * Queue of the outgoing mails. `bin/send_mails.php` takes them in packages; a mail that fails is tried again
 * until it reaches the maximum number of attempts.
 */
class MailQueueDao
{
    /** Status of a mail that waits for its delivery. */
    public const PENDING = 'pending';

    /** Status of a mail that was handed to the mail server. */
    public const SENT = 'sent';

    /** Status of a mail that failed too often. */
    public const FAILED = 'failed';

    /** @var PDO|null The connection used by this DAO; resolved on first use. */
    private ?PDO $connection;

    /**
     * @param PDO|null $connection Connection to use; defaults to the shared one.
     */
    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * Returns the connection.
     *
     * @return PDO The connection.
     */
    private function connection(): PDO
    {
        return $this->connection ??= Database::connection();
    }

    /**
     * Queues mails.
     *
     * @param array<int, array{to: string, subject: string, body: string, html?: string}> $mails The mails.
     * @param string|null                                                   $calloutId Id of the callout they belong to.
     * @param string|null                                                   $groupMailId Id of the group mail they belong to; it holds
     *                                                                                 the HTML, the attachments and the sender.
     */
    public function enqueue(array $mails, ?string $calloutId = null, ?string $groupMailId = null): void
    {
        $insert = $this->connection()->prepare(
            'INSERT INTO mail_queue (callout_id, group_mail_id, recipient, subject, body, html) VALUES (' . ($calloutId === null ? 'NULL' : 'UNHEX(:callout)')
            . ', ' . ($groupMailId === null ? 'NULL' : 'UNHEX(:groupMail)') . ', :recipient, :subject, :body, :html)'
        );
        foreach ($mails as $mail) {
            $values = ['recipient' => $mail['to'], 'subject' => $mail['subject'], 'body' => $mail['body'], 'html' => $mail['html'] ?? null];
            if ($calloutId !== null) {
                $values['callout'] = Uuid::toHex($calloutId);
            }
            if ($groupMailId !== null) {
                $values['groupMail'] = Uuid::toHex($groupMailId);
            }
            $insert->execute($values);
        }
    }

    /**
     * @param array<int, string> $subjects Subjects of the mails.
     * @param DateTimeImmutable  $since    Only mails queued from then on.
     *
     * @return array<int, string> Recipients of those mails that were given up.
     */
    public function failedRecipients(array $subjects, DateTimeImmutable $since): array
    {
        $marks     = implode(', ', array_fill(0, count($subjects), '?'));
        $statement = $this->connection()->prepare(
            "SELECT recipient FROM mail_queue WHERE status = 'failed' AND subject IN ({$marks}) AND UNIX_TIMESTAMP(created_at) >= ?"
        );
        $statement->execute([...array_values($subjects), $since->getTimestamp() - 60]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Returns the next package of mails that wait, the oldest first.
     *
     * @param int $limit Maximum number of mails.
     *
     * @return array<int, array{id: int, to: string, subject: string, body: string, groupMailId: string|null}> The mails.
     */
    public function nextPackage(int $limit): array
    {
        $statement = $this->connection()->prepare('SELECT id, group_mail_id, recipient, subject, body, html FROM mail_queue WHERE status = :status ORDER BY id LIMIT :limit');
        $statement->bindValue('status', self::PENDING);
        $statement->bindValue('limit', max(1, $limit), PDO::PARAM_INT);
        $statement->execute();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'], 'to' => $row['recipient'], 'subject' => $row['subject'], 'body' => $row['body'], 'html' => $row['html'],
            'groupMailId' => $row['group_mail_id'] === null ? null : Uuid::fromBinary($row['group_mail_id']),
        ], $statement->fetchAll());
    }

    /**
     * Marks a mail as sent.
     *
     * @param int $id Id of the mail.
     */
    public function markSent(int $id): void
    {
        $this->connection()->prepare("UPDATE mail_queue SET status = 'sent', sent_at = NOW(), last_error = NULL WHERE id = :id")->execute(['id' => $id]);
    }

    /**
     * Remembers a failed attempt; after the maximum number of attempts the mail is given up.
     *
     * @param int    $id          Id of the mail.
     * @param string $error       What went wrong.
     * @param int    $maxAttempts Number of attempts after which the mail is given up.
     */
    public function markFailed(int $id, string $error, int $maxAttempts): void
    {
        $this->connection()->prepare(
            "UPDATE mail_queue SET attempts = attempts + 1, last_error = :error, status = IF(attempts >= :max, 'failed', 'pending') WHERE id = :id"
        )->execute(['id' => $id, 'error' => mb_substr($error, 0, 250), 'max' => $maxAttempts]);
    }

    /**
     * Deletes the mails that were sent some days ago.
     *
     * @param int $days Age in days.
     *
     * @return int Number of deleted mails.
     */
    public function purgeSent(int $days): int
    {
        return $this->purge(self::SENT, 'sent_at', 'purged_sent', $days);
    }

    /**
     * Deletes the mails that were given up and queued some days ago.
     *
     * @param int $days Age in days.
     *
     * @return int Number of deleted mails.
     */
    public function purgeFailed(int $days): int
    {
        return $this->purge(self::FAILED, 'created_at', 'purged_failed', $days);
    }

    /**
     * Deletes old mails; their number is kept with the group mail or callout, so that the delivery status stays right.
     *
     * @param string $status  Status of the mails.
     * @param string $date    Column that gives the age.
     * @param string $counter Column that keeps the number.
     * @param int    $days    Age in days.
     *
     * @return int Number of deleted mails.
     */
    private function purge(string $status, string $date, string $counter, int $days): int
    {
        $connection = $this->connection();
        $own        = !$connection->inTransaction();
        if ($own) {
            $connection->beginTransaction();
        }
        try {
            // One moment for all statements, so that exactly the counted mails are deleted.
            $before = $connection->query('SELECT NOW() - INTERVAL ' . max(0, $days) . ' DAY')->fetchColumn();
            $old    = "status = '{$status}' AND {$date} <= :before";
            foreach (['group_mail' => 'group_mail_id', 'helper_callout' => 'callout_id'] as $table => $column) {
                $connection->prepare(
                    "UPDATE {$table} t JOIN (SELECT {$column} AS id, COUNT(*) AS number FROM mail_queue WHERE {$old} AND {$column} IS NOT NULL"
                    . " GROUP BY {$column}) q ON q.id = t.id SET t.{$counter} = t.{$counter} + q.number"
                )->execute(['before' => $before]);
            }
            $delete = $connection->prepare("DELETE FROM mail_queue WHERE {$old}");
            $delete->execute(['before' => $before]);
            if ($own) {
                $connection->commit();
            }
        } catch (\Throwable $exception) {
            if ($own) {
                $connection->rollBack();
            }
            throw $exception;
        }

        return $delete->rowCount();
    }

    /**
     * Counts the mails of callouts by status.
     *
     * @param array<int, string> $calloutIds Ids of the callouts.
     *
     * @return array<string, array{pending: int, sent: int, failed: int}> Counts per callout id.
     */
    public function statusByCallout(array $calloutIds): array
    {
        $result = [];
        foreach ($calloutIds as $id) {
            $result[$id] = [self::PENDING => 0, self::SENT => 0, self::FAILED => 0];
        }
        if ($calloutIds === []) {
            return $result;
        }
        $marks     = implode(',', array_fill(0, count($calloutIds), 'UNHEX(?)'));
        $statement = $this->connection()->prepare("SELECT callout_id, status, COUNT(*) AS number FROM mail_queue WHERE callout_id IN ({$marks}) GROUP BY callout_id, status");
        $statement->execute(array_map(static fn (string $id): string => Uuid::toHex($id), $calloutIds));
        foreach ($statement->fetchAll() as $row) {
            $result[Uuid::fromBinary($row['callout_id'])][$row['status']] = (int) $row['number'];
        }

        $purged = $this->connection()->prepare("SELECT id, purged_sent, purged_failed FROM helper_callout WHERE id IN ({$marks})");
        $purged->execute(array_map(static fn (string $id): string => Uuid::toHex($id), $calloutIds));
        foreach ($purged->fetchAll() as $row) {
            $result[Uuid::fromBinary($row['id'])][self::SENT] += (int) $row['purged_sent'];
            $result[Uuid::fromBinary($row['id'])][self::FAILED] += (int) $row['purged_failed'];
        }

        return $result;
    }

    /**
     * Counts the mails of group mails by status.
     *
     * @param array<int, string> $groupMailIds Ids of the group mails.
     *
     * @return array<string, array{pending: int, sent: int, failed: int}> Counts per group mail id.
     */
    public function statusByGroupMail(array $groupMailIds): array
    {
        $result = [];
        foreach ($groupMailIds as $id) {
            $result[$id] = [self::PENDING => 0, self::SENT => 0, self::FAILED => 0];
        }
        if ($groupMailIds === []) {
            return $result;
        }
        $marks     = implode(',', array_fill(0, count($groupMailIds), 'UNHEX(?)'));
        $statement = $this->connection()->prepare("SELECT group_mail_id, status, COUNT(*) AS number FROM mail_queue WHERE group_mail_id IN ({$marks}) GROUP BY group_mail_id, status");
        $statement->execute(array_map(static fn (string $id): string => Uuid::toHex($id), $groupMailIds));
        foreach ($statement->fetchAll() as $row) {
            $result[Uuid::fromBinary($row['group_mail_id'])][$row['status']] = (int) $row['number'];
        }

        $purged = $this->connection()->prepare("SELECT id, purged_sent, purged_failed FROM group_mail WHERE id IN ({$marks})");
        $purged->execute(array_map(static fn (string $id): string => Uuid::toHex($id), $groupMailIds));
        foreach ($purged->fetchAll() as $row) {
            $result[Uuid::fromBinary($row['id'])][self::SENT] += (int) $row['purged_sent'];
            $result[Uuid::fromBinary($row['id'])][self::FAILED] += (int) $row['purged_failed'];
        }

        return $result;
    }
}
