<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * E-mail addresses marked as invalid; they get no mails. The mark belongs to the address, not to a person (families
 * share addresses), and ends when no person has the address any more, i.e. when it has been corrected.
 */
class InvalidEmailDao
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
     * Returns the connection.
     *
     * @return PDO The connection.
     */
    private function connection(): PDO
    {
        return $this->connection ??= Database::connection();
    }

    /**
     * Returns the marked addresses, after dropping the marks of addresses that no person has any more.
     *
     * @return array<string, true> The addresses in lower case as keys.
     */
    public function all(): array
    {
        $this->connection()->exec(
            'DELETE FROM invalid_email WHERE NOT EXISTS (SELECT 1 FROM person p'
            . ' WHERE p.email = invalid_email.address OR p.contact_email = invalid_email.address)'
        );
        $addresses = $this->connection()->query('SELECT address FROM invalid_email')->fetchAll(PDO::FETCH_COLUMN);

        return array_fill_keys(array_map(mb_strtolower(...), $addresses), true);
    }

    /**
     * @param string $address  The address.
     * @param string $personId Who marks it.
     */
    public function mark(string $address, string $personId): void
    {
        $this->connection()->prepare('INSERT IGNORE INTO invalid_email (address, marked_by, marked_at) VALUES (:address, UNHEX(:person), NOW())')
            ->execute(['address' => mb_strtolower($address), 'person' => Uuid::toHex($personId)]);
    }

    /**
     * @param string $address The address.
     */
    public function unmark(string $address): void
    {
        $this->connection()->prepare('DELETE FROM invalid_email WHERE address = :address')->execute(['address' => mb_strtolower($address)]);
    }
}
