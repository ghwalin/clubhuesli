<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * The yearly data checks: one row per person and year. Times are UTC (`Y-m-d H:i:s`).
 */
class DataCheckDao
{
    /** Columns of a row besides `id` and `personId`, by key of the array. */
    private const COLUMNS = [
        'year' => 'check_year', 'tokenHash' => 'token_hash', 'recipients' => 'recipients', 'expiresAt' => 'expires_at',
        'sentAt' => 'sent_at', 'remindedAt' => 'reminded_at', 'closedAt' => 'closed_at', 'answeredAt' => 'answered_at',
        'answer' => 'answer', 'interruptedAt' => 'interrupted_at', 'announcedAt' => 'announced_at',
        'rejectedAt' => 'rejected_at', 'anonymizedAt' => 'anonymized_at', 'anonymizedBy' => 'anonymized_by',
        'undeliverableAt' => 'undeliverable_at',
    ];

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
     * @return array<int, array<string, mixed>> All rows, the oldest year first. Keys: `id`, `personId` and those of the columns.
     */
    public function all(): array
    {
        return array_map(self::hydrate(...), $this->connection()->query('SELECT * FROM data_check ORDER BY check_year, sent_at')->fetchAll());
    }

    /**
     * @param string $tokenHash SHA-256 of the token of a link.
     *
     * @return array<string, mixed>|null The row, or null.
     */
    public function findByTokenHash(string $tokenHash): ?array
    {
        $statement = $this->connection()->prepare('SELECT * FROM data_check WHERE token_hash = :hash');
        $statement->execute(['hash' => $tokenHash]);
        $row = $statement->fetch();

        return $row === false ? null : self::hydrate($row);
    }

    /**
     * Inserts or updates a row (by its id).
     *
     * @param array<string, mixed> $row A row as {@see all()} returns it.
     */
    public function save(array $row): void
    {
        $values = ['id' => Uuid::toHex($row['id']), 'person_id' => Uuid::toHex($row['personId'])];
        foreach (self::COLUMNS as $key => $column) {
            $values[$column] = $row[$key] ?? null;
        }
        $values['anonymized_by'] = $values['anonymized_by'] === null ? null : Uuid::toHex($values['anonymized_by']);

        $binary       = ['id', 'person_id', 'anonymized_by'];
        $columns      = array_keys($values);
        $placeholders = array_map(static fn (string $c): string => in_array($c, $binary, true) ? "UNHEX(:{$c})" : ":{$c}", $columns);
        $updates      = array_map(static fn (string $c): string => "{$c} = VALUES({$c})", array_values(array_diff($columns, ['id', 'person_id'])));
        $this->connection()->prepare(
            'INSERT INTO data_check (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')'
            . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates)
        )->execute($values);
    }

    /**
     * @param array<string, mixed> $row A row of the table.
     *
     * @return array<string, mixed> The row with the keys of the application.
     */
    private static function hydrate(array $row): array
    {
        $result = ['id' => Uuid::fromBinary($row['id']), 'personId' => Uuid::fromBinary($row['person_id'])];
        foreach (self::COLUMNS as $key => $column) {
            $result[$key] = $row[$column];
        }
        $result['year']         = (int) $result['year'];
        $result['anonymizedBy'] = $result['anonymizedBy'] === null ? null : Uuid::fromBinary($result['anonymizedBy']);

        return $result;
    }
}
