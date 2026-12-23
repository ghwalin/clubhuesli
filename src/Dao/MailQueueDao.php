<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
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

        return $result;
    }
}
