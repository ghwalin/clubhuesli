<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Model\HelperAssignmentType;
use Clubhuesli\Uuid;
use PDO;

/**
 * Database access for the assignment types (Einsatzarten) of the helper assignments and their group requirement.
 */
class HelperAssignmentTypeDao
{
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
     * Returns the connection and opens the shared one on first use.
     *
     * @return PDO The connection.
     */
    private function connection(): PDO
    {
        if ($this->connection === null) {
            $this->connection = Database::connection();
        }

        return $this->connection;
    }

    /**
     * Returns all assignment types ordered by label.
     *
     * @return array<int, HelperAssignmentType> The types.
     */
    public function findAll(): array
    {
        $rows = $this->connection()->query('SELECT * FROM helper_assignment_type ORDER BY label')->fetchAll();

        return array_map(fn (array $row): HelperAssignmentType => $this->hydrate($row), $rows);
    }

    /**
     * Finds an assignment type by id.
     *
     * @param string $id Id of the type (UUID).
     *
     * @return HelperAssignmentType|null The type, or null when it does not exist or the id is no UUID.
     */
    public function find(string $id): ?HelperAssignmentType
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $statement = $this->connection()->prepare('SELECT * FROM helper_assignment_type WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Finds an assignment type by its unique label.
     *
     * @param string $label Label of the type.
     *
     * @return HelperAssignmentType|null The type, or null when it does not exist.
     */
    public function findByLabel(string $label): ?HelperAssignmentType
    {
        $statement = $this->connection()->prepare('SELECT * FROM helper_assignment_type WHERE label = :label');
        $statement->execute(['label' => $label]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Inserts or updates an assignment type together with its groups.
     *
     * @param HelperAssignmentType $type The type; receives its id when inserted.
     *
     * @return string The id (UUIDv7) of the type.
     */
    public function save(HelperAssignmentType $type): string
    {
        $values = [
            'label'       => $type->getLabel(),
            'offset'      => $type->getStartOffsetMinutes(),
            'duration'    => $type->getDurationHours(),
            'description' => $type->getDescription(),
            'url'         => $type->getInfoUrl(),
            'age'         => $type->getMinimumAge(),
            'status'      => $type->getStatus()->value,
        ];
        $connection = $this->connection();
        $connection->beginTransaction();
        try {
            if ($type->getId() === null) {
                $id = Uuid::generate();
                $connection
                    ->prepare(
                        'INSERT INTO helper_assignment_type'
                        . ' (id, label, start_offset_minutes, duration_hours, description, info_url, minimum_age, status)'
                        . ' VALUES (UNHEX(:id), :label, :offset, :duration, :description, :url, :age, :status)'
                    )
                    ->execute($values + ['id' => Uuid::toHex($id)]);
                $type->setId($id);
            } else {
                $connection
                    ->prepare(
                        'UPDATE helper_assignment_type SET label = :label, start_offset_minutes = :offset,'
                        . ' duration_hours = :duration, description = :description, info_url = :url,'
                        . ' minimum_age = :age, status = :status WHERE id = UNHEX(:id)'
                    )
                    ->execute($values + ['id' => Uuid::toHex((string) $type->getId())]);
            }
            $hex = Uuid::toHex((string) $type->getId());
            $connection->prepare('DELETE FROM helper_assignment_type_group WHERE assignment_type_id = UNHEX(:id)')
                ->execute(['id' => $hex]);
            $insert = $connection->prepare(
                'INSERT INTO helper_assignment_type_group (assignment_type_id, group_id) VALUES (UNHEX(:id), UNHEX(:group))'
            );
            foreach ($type->getGroupIds() as $groupId) {
                $insert->execute(['id' => $hex, 'group' => Uuid::toHex($groupId)]);
            }
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }

        return (string) $type->getId();
    }

    /**
     * Tells whether an assignment type is used by an event type or by a generated assignment.
     *
     * @param string $id Id of the type.
     *
     * @return bool True when something refers to the type.
     */
    public function isInUse(string $id): bool
    {
        $hex = Uuid::toHex($id);
        foreach (['helper_event_type_position', 'helper_assignment'] as $table) {
            $statement = $this->connection()->prepare(
                "SELECT 1 FROM {$table} WHERE assignment_type_id = UNHEX(:id) LIMIT 1"
            );
            $statement->execute(['id' => $hex]);
            if ($statement->fetchColumn() !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Deletes an assignment type that nothing refers to.
     *
     * @param string $id Id of the type.
     *
     * @return bool True when a type was deleted.
     */
    public function delete(string $id): bool
    {
        $statement = $this->connection()->prepare('DELETE FROM helper_assignment_type WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);

        return $statement->rowCount() > 0;
    }

    /**
     * Builds an assignment type from a database row and loads its groups.
     *
     * @param array<string, mixed> $row The row.
     *
     * @return HelperAssignmentType The type.
     */
    protected function hydrate(array $row): HelperAssignmentType
    {
        $type = new HelperAssignmentType();
        $type->setId(Uuid::fromBinary((string) $row['id']));
        $type->setLabel((string) $row['label']);
        $type->setStartOffsetMinutes((int) $row['start_offset_minutes']);
        $type->setDurationHours((float) $row['duration_hours']);
        $type->setDescription($row['description'] === null ? null : (string) $row['description']);
        $type->setInfoUrl($row['info_url'] === null ? null : (string) $row['info_url']);
        $type->setMinimumAge($row['minimum_age'] === null ? null : (int) $row['minimum_age']);
        $type->setStatus((string) $row['status']);

        $statement = $this->connection()->prepare(
            'SELECT group_id FROM helper_assignment_type_group WHERE assignment_type_id = :id'
        );
        $statement->execute(['id' => $row['id']]);
        $type->setGroupIds(array_map(
            static fn (string $binary): string => Uuid::fromBinary($binary),
            $statement->fetchAll(PDO::FETCH_COLUMN)
        ));

        return $type;
    }
}
