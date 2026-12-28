<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * Database access for the audit log: sign-ins and role changes. Passwords and tokens are never stored.
 *
 * An entry is an array with the keys `id`, `loggedAt` (UTC), `kind` (`login`, `role_assigned`, `role_removed`), `personId`,
 * `email`, `actorId`, `method`, `result` and `detail`, `ip`.
 */
class AuditLogDao
{
    /** Days an entry is kept. */
    public const RETENTION_DAYS = 90;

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
     * Writes a sign-in.
     *
     * @param string      $method   `password`, `passkey` or `microsoft`.
     * @param string      $result   `ok`, `wrong`, `locked` or `rejected`.
     * @param string|null $personId Id of the account, when known.
     * @param string|null $email    Entered address, when no account matched.
     * @param string|null $ip       IP address of the request.
     */
    public function logLogin(string $method, string $result, ?string $personId, ?string $email = null, ?string $ip = null): void
    {
        $this->addSafely([
            'kind' => 'login', 'method' => $method, 'result' => $result, 'personId' => $personId,
            'email' => $email === null ? null : mb_substr($email, 0, 150), 'ip' => $ip,
        ]);
    }

    /**
     * Writes a security event of the tokens.
     *
     * @param string      $kind     `token_reuse` (an exchanged refresh token came back) or `logout_all` (sign-out on all devices).
     * @param string|null $personId Id of the person.
     * @param string|null $ip       IP address.
     */
    public function logTokenEvent(string $kind, ?string $personId, ?string $ip = null): void
    {
        $this->addSafely(['kind' => $kind, 'personId' => $personId, 'ip' => $ip]);
    }

    /**
     * Writes the assignment or the removal of a role.
     *
     * @param bool        $assigned True when the role was assigned, false when it was removed.
     * @param string      $personId Id of the person that got or lost the role.
     * @param string|null $actorId  Id of the admin who made the change.
     * @param string      $role     The role (`admin`, `office`, …).
     */
    public function logRoleChange(bool $assigned, string $personId, ?string $actorId, string $role): void
    {
        $this->addSafely([
            'kind' => $assigned ? 'role_assigned' : 'role_removed', 'personId' => $personId, 'actorId' => $actorId, 'detail' => $role,
        ]);
    }

    /**
     * Writes a change of sensitive person data. Only the names of the fields are stored, never the values.
     *
     * @param string      $personId Id of the person whose data changed.
     * @param string|null $actorId  Id of who changed it.
     * @param string      $fields   Names of the changed fields.
     */
    public function logSensitiveChange(string $personId, ?string $actorId, string $fields): void
    {
        $this->addSafely(['kind' => 'sensitive_changed', 'personId' => $personId, 'actorId' => $actorId, 'detail' => mb_substr($fields, 0, 100)]);
    }

    /**
     * Writes that a guardian was linked to a child or that the link was confirmed.
     *
     * @param string      $kind     `guardian_linked` or `guardian_confirmed`.
     * @param string      $childId  Id of the child.
     * @param string|null $actorId  Id of who did it.
     * @param string      $guardian Name of the guardian.
     */
    public function logGuardianship(string $kind, string $childId, ?string $actorId, string $guardian): void
    {
        $this->addSafely(['kind' => $kind, 'personId' => $childId, 'actorId' => $actorId, 'detail' => mb_substr($guardian, 0, 100)]);
    }

    /**
     * Stores an entry; a failure is reported in the server log, but never stops the sign-in or the role change.
     *
     * @param array<string, mixed> $entry The entry, see {@see self::add()}.
     */
    private function addSafely(array $entry): void
    {
        try {
            $this->add($entry);
        } catch (\Throwable $exception) {
            error_log('Protokoll konnte nicht geschrieben werden: ' . $exception->getMessage());
        }
    }

    /**
     * Stores an entry.
     *
     * @param array<string, mixed> $entry Keys `kind` and optionally `method`, `result`, `personId`, `email`, `actorId`, `detail`, `ip`.
     */
    public function add(array $entry): void
    {
        $statement = $this->connection()->prepare(
            'INSERT INTO audit_log (logged_at, kind, person_id, email, actor_id, method, result, detail, ip)'
            . ' VALUES (UTC_TIMESTAMP(), :kind, :personId, :email, :actorId, :method, :result, :detail, :ip)'
        );
        $statement->bindValue('kind', $entry['kind']);
        foreach (['personId', 'actorId'] as $key) {
            $value = $entry[$key] ?? null;
            $statement->bindValue($key, $value === null ? null : (string) hex2bin(Uuid::toHex((string) $value)), $value === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
        }
        foreach (['email', 'method', 'result', 'detail', 'ip'] as $key) {
            $statement->bindValue($key, $entry[$key] ?? null);
        }
        $statement->execute();
    }

    /**
     * Lists the newest entries.
     *
     * @param string|null $personId Only entries of this person (as account or as the one who got the role).
     * @param string|null $result   Only logins with this result.
     * @param string|null $kind     Only this kind.
     * @param int         $limit    Most entries (1 to 500).
     *
     * @return array<int, array<string, mixed>> The entries, newest first.
     */
    public function find(?string $personId = null, ?string $result = null, ?string $kind = null, int $limit = 200): array
    {
        $where  = [];
        $values = [];
        if ($personId !== null) {
            $where[] = 'person_id = UNHEX(:personId)';
            $values['personId'] = Uuid::toHex($personId);
        }
        if ($result !== null) {
            $where[] = 'result = :result';
            $values['result'] = $result;
        }
        if ($kind !== null) {
            $where[] = 'kind = :kind';
            $values['kind'] = $kind;
        }
        $statement = $this->connection()->prepare(
            'SELECT id, logged_at, kind, HEX(person_id) AS person_id, email, HEX(actor_id) AS actor_id, method, result, detail, ip'
            . ' FROM audit_log' . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY id DESC LIMIT ' . max(1, min(500, $limit))
        );
        $statement->execute($values);

        return array_map(static fn (array $row): array => [
            'id'       => (int) $row['id'],
            'loggedAt' => (string) $row['logged_at'],
            'kind'     => (string) $row['kind'],
            'personId' => $row['person_id'] === null ? null : Uuid::fromBinary((string) hex2bin((string) $row['person_id'])),
            'email'    => $row['email'],
            'actorId'  => $row['actor_id'] === null ? null : Uuid::fromBinary((string) hex2bin((string) $row['actor_id'])),
            'method'   => $row['method'],
            'result'   => $row['result'],
            'detail'   => $row['detail'],
            'ip'       => $row['ip'],
        ], $statement->fetchAll());
    }

    /**
     * Deletes the entries that are older than the retention time.
     *
     * @param int $days Age in days; defaults to {@see self::RETENTION_DAYS}.
     *
     * @return int Number of deleted entries.
     */
    public function deleteOlderThan(int $days = self::RETENTION_DAYS): int
    {
        $statement = $this->connection()->prepare('DELETE FROM audit_log WHERE logged_at < (UTC_TIMESTAMP() - INTERVAL :days DAY)');
        $statement->bindValue('days', $days, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount();
    }
}
