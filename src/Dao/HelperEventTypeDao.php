<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Model\HelperEventType;
use Clubhuesli\Uuid;
use PDO;

/**
 * Database access for the event types (Anlassarten) of the helper assignments and their positions.
 */
class HelperEventTypeDao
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
     * Returns all event types ordered by label.
     *
     * @return array<int, HelperEventType> The types.
     */
    public function findAll(): array
    {
        $rows = $this->connection()->query('SELECT * FROM helper_event_type ORDER BY label')->fetchAll();

        return array_map(fn (array $row): HelperEventType => $this->hydrate($row), $rows);
    }

    /**
     * Finds an event type by id.
     *
     * @param string $id Id of the type (UUID).
     *
     * @return HelperEventType|null The type, or null when it does not exist or the id is no UUID.
     */
    public function find(string $id): ?HelperEventType
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $statement = $this->connection()->prepare('SELECT * FROM helper_event_type WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Finds an event type by its unique label.
     *
     * @param string $label Label of the type.
     *
     * @return HelperEventType|null The type, or null when it does not exist.
     */
    public function findByLabel(string $label): ?HelperEventType
    {
        $statement = $this->connection()->prepare('SELECT * FROM helper_event_type WHERE label = :label');
        $statement->execute(['label' => $label]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Inserts or updates an event type; the positions are replaced as a whole.
     *
     * @param HelperEventType $type The type; receives its id when inserted.
     *
     * @return string The id (UUIDv7) of the type.
     */
    public function save(HelperEventType $type): string
    {
        $connection = $this->connection();
        $connection->beginTransaction();
        try {
            if ($type->getId() === null) {
                $id = Uuid::generate();
                $connection
                    ->prepare('INSERT INTO helper_event_type (id, label, status) VALUES (UNHEX(:id), :label, :status)')
                    ->execute(['id' => Uuid::toHex($id), 'label' => $type->getLabel(), 'status' => $type->getStatus()->value]);
                $type->setId($id);
            } else {
                $connection
                    ->prepare('UPDATE helper_event_type SET label = :label, status = :status WHERE id = UNHEX(:id)')
                    ->execute([
                        'id'     => Uuid::toHex((string) $type->getId()),
                        'label'  => $type->getLabel(),
                        'status' => $type->getStatus()->value,
                    ]);
            }
            $hex = Uuid::toHex((string) $type->getId());
            $connection->prepare('DELETE FROM helper_event_type_position WHERE event_type_id = UNHEX(:id)')
                ->execute(['id' => $hex]);
            $insert = $connection->prepare(
                'INSERT INTO helper_event_type_position (event_type_id, assignment_type_id, quantity)'
                . ' VALUES (UNHEX(:id), UNHEX(:assignment), :quantity)'
            );
            foreach ($type->getPositions() as $position) {
                $insert->execute([
                    'id'         => $hex,
                    'assignment' => Uuid::toHex($position['assignmentTypeId']),
                    'quantity'   => $position['quantity'],
                ]);
            }
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }

        return (string) $type->getId();
    }

    /**
     * Tells whether a captured event uses the event type.
     *
     * @param string $id Id of the type.
     *
     * @return bool True when an event refers to the type.
     */
    public function isInUse(string $id): bool
    {
        $statement = $this->connection()->prepare('SELECT 1 FROM helper_event WHERE event_type_id = UNHEX(:id) LIMIT 1');
        $statement->execute(['id' => Uuid::toHex($id)]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Deletes an event type that nothing refers to; its positions go with it.
     *
     * @param string $id Id of the type.
     *
     * @return bool True when a type was deleted.
     */
    public function delete(string $id): bool
    {
        $statement = $this->connection()->prepare('DELETE FROM helper_event_type WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);

        return $statement->rowCount() > 0;
    }

    /**
     * Builds an event type from a database row and loads its positions.
     *
     * @param array<string, mixed> $row The row.
     *
     * @return HelperEventType The type.
     */
    protected function hydrate(array $row): HelperEventType
    {
        $type = new HelperEventType();
        $type->setId(Uuid::fromBinary((string) $row['id']));
        $type->setLabel((string) $row['label']);
        $type->setStatus((string) $row['status']);

        $statement = $this->connection()->prepare(
            'SELECT p.assignment_type_id, p.quantity FROM helper_event_type_position p'
            . ' JOIN helper_assignment_type t ON t.id = p.assignment_type_id'
            . ' WHERE p.event_type_id = :id ORDER BY t.label'
        );
        $statement->execute(['id' => $row['id']]);
        $positions = [];
        foreach ($statement->fetchAll() as $position) {
            $positions[] = [
                'assignmentTypeId' => Uuid::fromBinary((string) $position['assignment_type_id']),
                'quantity'         => (int) $position['quantity'],
            ];
        }
        $type->setPositions($positions);

        return $type;
    }
}
