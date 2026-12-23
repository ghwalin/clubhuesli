<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Model\Group;
use Clubhuesli\Uuid;
use PDO;

/**
 * Database access for groups and their hierarchy.
 */
class GroupDao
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
     * Returns all groups sorted by name.
     *
     * @return array<int, Group> The groups.
     */
    public function findAll(): array
    {
        $rows = $this->connection()->query('SELECT * FROM club_group ORDER BY name')->fetchAll();

        return array_map(fn (array $row): Group => $this->hydrate($row), $rows);
    }

    /**
     * Finds a group by id.
     *
     * @param string $id Id of the group (UUID).
     *
     * @return Group|null The group, or null when it does not exist or the id is no UUID.
     */
    public function find(string $id): ?Group
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $statement = $this->connection()->prepare('SELECT * FROM club_group WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Finds a group by its unique name.
     *
     * @param string $name Name of the group.
     *
     * @return Group|null The group, or null when it does not exist.
     */
    public function findByName(string $name): ?Group
    {
        $statement = $this->connection()->prepare('SELECT * FROM club_group WHERE name = :name');
        $statement->execute(['name' => $name]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Inserts or updates a group.
     *
     * @param Group $group The group; receives its id when inserted.
     *
     * @return string The id (UUIDv7) of the group.
     */
    public function save(Group $group): string
    {
        $values = [
            'name'   => $group->getName(),
            'type'   => $group->getGroupType()?->value,
            'status' => $group->getStatus()->value,
        ];
        if ($group->getId() === null) {
            $id = Uuid::generate();
            $this->connection()
                ->prepare(
                    'INSERT INTO club_group (id, name, group_type, status)'
                    . ' VALUES (UNHEX(:id), :name, :type, :status)'
                )
                ->execute($values + ['id' => Uuid::toHex($id)]);
            $group->setId($id);
        } else {
            $this->connection()
                ->prepare(
                    'UPDATE club_group SET name = :name, group_type = :type, status = :status'
                    . ' WHERE id = UNHEX(:id)'
                )
                ->execute($values + ['id' => Uuid::toHex((string) $group->getId())]);
        }

        return (string) $group->getId();
    }

    /**
     * Deletes a group together with its hierarchy links and helper quotas. The
     * foreign keys refuse a group that is still referenced elsewhere.
     *
     * @param string $id Id of the group (UUID).
     */
    public function delete(string $id): void
    {
        $connection = $this->connection();
        $hex        = Uuid::toHex($id);
        $connection->beginTransaction();
        try {
            $connection->prepare('DELETE FROM group_hierarchy WHERE parent_id = UNHEX(:parent) OR child_id = UNHEX(:child)')
                ->execute(['parent' => $hex, 'child' => $hex]);
            $connection->prepare('DELETE FROM helper_quota WHERE group_id = UNHEX(:id)')->execute(['id' => $hex]);
            $connection->prepare('DELETE FROM club_group WHERE id = UNHEX(:id)')->execute(['id' => $hex]);
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
    }

    /**
     * Returns when a team reminds of its trainings and matches.
     *
     * @param string $id Id of the team (UUID).
     *
     * @return array{days: array<int, int>, changedOn: string|null} Days before an event (empty: no reminders) and the day
     *         the setting was changed (null: never).
     */
    public function reminderSetting(string $id): array
    {
        $statement = $this->connection()->prepare('SELECT reminder_days, reminder_changed_on FROM club_group WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);
        $row  = $statement->fetch();
        $days = $row === false ? '' : (string) $row['reminder_days'];

        return [
            'days'      => $days === '' ? [] : array_map('intval', explode(',', $days)),
            'changedOn' => $row === false ? null : $row['reminder_changed_on'],
        ];
    }

    /**
     * Stores when a team reminds of its trainings and matches.
     *
     * @param string             $id    Id of the team (UUID).
     * @param array<int, int>    $days  Days before an event; empty switches the reminders off.
     * @param string             $today Day of the change `YYYY-MM-DD`.
     */
    public function saveReminderSetting(string $id, array $days, string $today): void
    {
        $this->connection()
            ->prepare('UPDATE club_group SET reminder_days = :days, reminder_changed_on = :today WHERE id = UNHEX(:id)')
            ->execute(['days' => implode(',', $days), 'today' => $today, 'id' => Uuid::toHex($id)]);
    }

    /**
     * Returns all parent/child links.
     *
     * @return array<int, array{0: string, 1: string}> Pairs of parent id and child id (UUIDs).
     */
    public function findLinks(): array
    {
        $rows = $this->connection()->query('SELECT parent_id, child_id FROM group_hierarchy')->fetchAll();

        return array_map(
            static fn (array $row): array => [Uuid::fromBinary((string) $row['parent_id']), Uuid::fromBinary((string) $row['child_id'])],
            $rows
        );
    }

    /**
     * Links a child group to a parent group.
     *
     * @param string $parentId Id of the parent group (UUID).
     * @param string $childId  Id of the child group (UUID).
     */
    public function addLink(string $parentId, string $childId): void
    {
        $this->connection()
            ->prepare('INSERT INTO group_hierarchy (parent_id, child_id) VALUES (UNHEX(:parent), UNHEX(:child))')
            ->execute(['parent' => Uuid::toHex($parentId), 'child' => Uuid::toHex($childId)]);
    }

    /**
     * Removes the link between a parent and a child group.
     *
     * @param string $parentId Id of the parent group (UUID).
     * @param string $childId  Id of the child group (UUID).
     *
     * @return bool True when a link was removed.
     */
    public function removeLink(string $parentId, string $childId): bool
    {
        if (!Uuid::isValid($parentId) || !Uuid::isValid($childId)) {
            return false;
        }
        $statement = $this->connection()
            ->prepare('DELETE FROM group_hierarchy WHERE parent_id = UNHEX(:parent) AND child_id = UNHEX(:child)');
        $statement->execute(['parent' => Uuid::toHex($parentId), 'child' => Uuid::toHex($childId)]);

        return $statement->rowCount() > 0;
    }

    /**
     * Builds a group from a database row.
     *
     * @param array<string, mixed> $row The row.
     *
     * @return Group The group.
     */
    protected function hydrate(array $row): Group
    {
        $group = new Group();
        $group->setId(Uuid::fromBinary((string) $row['id']));
        $group->setName((string) $row['name']);
        $group->setGroupType((string) $row['group_type']);
        $group->setStatus((string) $row['status']);

        return $group;
    }
}
