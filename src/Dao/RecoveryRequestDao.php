<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Counts the requests of «Zugang vergessen» per IP address and per account (table `recovery_request`), so that the
 * form cannot be used to flood a mailbox. A request is stored under a bucket, the SHA-256 of the IP address or of
 * the account id; never the address itself. All times are UTC.
 */
class RecoveryRequestDao
{
    /** Format of a stored date and time. */
    private const FORMAT = 'Y-m-d H:i:s';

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
     * Records a request.
     *
     * @param string $bucket Hash of the IP address or the account.
     */
    public function record(string $bucket): void
    {
        $this->connection()->prepare('INSERT INTO recovery_request (bucket, created_at) VALUES (:bucket, :now)')
            ->execute(['bucket' => $bucket, 'now' => gmdate(self::FORMAT)]);
    }

    /**
     * Counts the requests of a bucket since a moment.
     *
     * @param string            $bucket Hash of the IP address or the account.
     * @param DateTimeImmutable $since  Start of the window.
     *
     * @return int The number of requests.
     */
    public function countSince(string $bucket, DateTimeImmutable $since): int
    {
        $statement = $this->connection()->prepare(
            'SELECT COUNT(*) FROM recovery_request WHERE bucket = :bucket AND created_at >= :since'
        );
        $statement->execute([
            'bucket' => $bucket,
            'since'  => $since->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
        ]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Deletes the requests that are older than a moment.
     *
     * @param DateTimeImmutable $before Requests before this moment are deleted.
     */
    public function purge(DateTimeImmutable $before): void
    {
        $this->connection()->prepare('DELETE FROM recovery_request WHERE created_at < :before')
            ->execute(['before' => $before->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT)]);
    }
}
