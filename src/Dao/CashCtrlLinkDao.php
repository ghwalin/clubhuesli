<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * Links between persons and CashCtrl contacts. There is no foreign key on purpose: the link of a deleted
 * person stays until its contact is marked inactive.
 */
class CashCtrlLinkDao
{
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
     * @return array<string, int> CashCtrl id by person id.
     */
    public function findAll(): array
    {
        $links = [];
        foreach ($this->connection()->query('SELECT person_id, cashctrl_id FROM cashctrl_link')->fetchAll() as $row) {
            $links[Uuid::fromBinary($row['person_id'])] = (int) $row['cashctrl_id'];
        }

        return $links;
    }

    /**
     * Links a person to a contact, replacing an earlier link of the person.
     */
    public function save(string $personId, int $cashCtrlId): void
    {
        $statement = $this->connection()->prepare(
            'INSERT INTO cashctrl_link (person_id, cashctrl_id, synced_at) VALUES (UNHEX(:person), :contact, UTC_TIMESTAMP())'
            . ' ON DUPLICATE KEY UPDATE cashctrl_id = VALUES(cashctrl_id), synced_at = VALUES(synced_at)'
        );
        $statement->execute(['person' => Uuid::toHex($personId), 'contact' => $cashCtrlId]);
    }

    public function delete(string $personId): void
    {
        $this->connection()->prepare('DELETE FROM cashctrl_link WHERE person_id = UNHEX(:person)')
            ->execute(['person' => Uuid::toHex($personId)]);
    }
}
