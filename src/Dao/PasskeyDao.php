<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * Database access for the passkeys (WebAuthn credentials) of persons.
 *
 * A passkey is returned as an array with the keys `id`, `personId`, `credentialId`
 * (binary), `publicKey` (PEM), `signCount`, `label`, `createdAt` and `lastUsedAt`.
 */
class PasskeyDao
{
    /** Columns of a passkey. */
    private const SELECT = 'SELECT HEX(id) AS id, HEX(person_id) AS person_id, credential_id, public_key, sign_count,'
        . ' label, created_at, last_used_at FROM passkey';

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
     * Returns the passkeys of a person, oldest first.
     *
     * @param string $personId Id of the person (UUID).
     *
     * @return array<int, array<string, mixed>> The passkeys.
     */
    public function findByPerson(string $personId): array
    {
        $statement = $this->connection()->prepare(self::SELECT . ' WHERE person_id = UNHEX(:id) ORDER BY created_at, id');
        $statement->execute(['id' => Uuid::toHex($personId)]);

        return array_map($this->hydrate(...), $statement->fetchAll());
    }

    /**
     * Finds a passkey by its credential id.
     *
     * @param string $credentialId The credential id (binary).
     *
     * @return array<string, mixed>|null The passkey, or null when unknown.
     */
    public function findByCredentialId(string $credentialId): ?array
    {
        $statement = $this->connection()->prepare(self::SELECT . ' WHERE credential_id = :credentialId');
        $statement->bindValue('credentialId', $credentialId, PDO::PARAM_LOB);
        $statement->execute();
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Stores a new passkey.
     *
     * @param string      $personId     Id of the person (UUID).
     * @param string      $credentialId The credential id (binary).
     * @param string      $publicKey    The public key (PEM).
     * @param int         $signCount    The counter of the device.
     * @param string|null $label        Optional name, e.g. «iPhone von Anna».
     *
     * @return string The id (UUID) of the passkey.
     */
    public function add(string $personId, string $credentialId, string $publicKey, int $signCount, ?string $label): string
    {
        $id        = Uuid::generate();
        $statement = $this->connection()->prepare(
            'INSERT INTO passkey (id, person_id, credential_id, public_key, sign_count, label)'
            . ' VALUES (UNHEX(:id), UNHEX(:personId), :credentialId, :publicKey, :signCount, :label)'
        );
        $statement->bindValue('id', Uuid::toHex($id));
        $statement->bindValue('personId', Uuid::toHex($personId));
        $statement->bindValue('credentialId', $credentialId, PDO::PARAM_LOB);
        $statement->bindValue('publicKey', $publicKey);
        $statement->bindValue('signCount', $signCount, PDO::PARAM_INT);
        $statement->bindValue('label', $label);
        $statement->execute();

        return $id;
    }

    /**
     * Remembers a successful sign-in with a passkey.
     *
     * @param string $id        Id of the passkey (UUID).
     * @param int    $signCount The new counter.
     */
    public function markUsed(string $id, int $signCount): void
    {
        $statement = $this->connection()->prepare(
            'UPDATE passkey SET sign_count = :signCount, last_used_at = CURRENT_TIMESTAMP WHERE id = UNHEX(:id)'
        );
        $statement->execute(['signCount' => $signCount, 'id' => Uuid::toHex($id)]);
    }

    /**
     * Deletes a passkey of a person.
     *
     * @param string $id       Id of the passkey (UUID).
     * @param string $personId Id of the person that owns it (UUID); other persons' passkeys are not touched.
     *
     * @return bool True when a passkey was deleted.
     */
    public function delete(string $id, string $personId): bool
    {
        if (!Uuid::isValid($id)) {
            return false;
        }
        $statement = $this->connection()->prepare('DELETE FROM passkey WHERE id = UNHEX(:id) AND person_id = UNHEX(:personId)');
        $statement->execute(['id' => Uuid::toHex($id), 'personId' => Uuid::toHex($personId)]);

        return $statement->rowCount() > 0;
    }

    /**
     * Deletes all passkeys of a person (access reset).
     *
     * @param string $personId Id of the person (UUID).
     *
     * @return int Number of deleted passkeys.
     */
    public function deleteAllOf(string $personId): int
    {
        if (!Uuid::isValid($personId)) {
            return 0;
        }
        $statement = $this->connection()->prepare('DELETE FROM passkey WHERE person_id = UNHEX(:personId)');
        $statement->execute(['personId' => Uuid::toHex($personId)]);

        return $statement->rowCount();
    }

    /**
     * Turns a database row into a passkey.
     *
     * @param array<string, mixed> $row Row of `passkey`.
     *
     * @return array<string, mixed> The passkey.
     */
    private function hydrate(array $row): array
    {
        return [
            'id'           => Uuid::fromBinary((string) hex2bin((string) $row['id'])),
            'personId'     => Uuid::fromBinary((string) hex2bin((string) $row['person_id'])),
            'credentialId' => (string) $row['credential_id'],
            'publicKey'    => (string) $row['public_key'],
            'signCount'    => (int) $row['sign_count'],
            'label'        => $row['label'] === null ? null : (string) $row['label'],
            'createdAt'    => (string) $row['created_at'],
            'lastUsedAt'   => $row['last_used_at'] === null ? null : (string) $row['last_used_at'],
        ];
    }
}
