<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;
use PDOException;

/**
 * Settings the administrator maintains in the application, one row per section (e.g. `mail`).
 */
class SettingDao
{
    /** SQLSTATE «table does not exist». */
    private const NO_TABLE = '42S02';

    private ?PDO $connection;

    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    private function connection(): PDO
    {
        return $this->connection ??= Database::connection();
    }

    /**
     * @return array<string, mixed>|null The stored values, or null when the section was never saved.
     */
    public function find(string $section): ?array
    {
        try {
            $statement = $this->connection()->prepare('SELECT value FROM setting WHERE name = :name');
            $statement->execute(['name' => $section]);
        } catch (PDOException $exception) {
            // Before the migration the values of the configuration file keep working.
            if ($exception->getCode() === self::NO_TABLE) {
                return null;
            }
            throw $exception;
        }
        $value = $statement->fetchColumn();

        return is_string($value) ? (array) json_decode($value, true) : null;
    }

    /**
     * @param array<string, mixed> $value    Values of the section; secrets already encrypted.
     * @param string|null          $personId Who saved them.
     */
    public function save(string $section, array $value, ?string $personId): void
    {
        $statement = $this->connection()->prepare(
            'INSERT INTO setting (name, value, updated_at, updated_by) VALUES (:name, :value, UTC_TIMESTAMP(), UNHEX(:person))'
            . ' ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)'
        );
        $statement->execute([
            'name'   => $section,
            'value'  => json_encode($value, JSON_THROW_ON_ERROR),
            'person' => $personId === null ? null : Uuid::toHex($personId),
        ]);
    }
}
