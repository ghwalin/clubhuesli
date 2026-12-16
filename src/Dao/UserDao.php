<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;
use PDO;

/**
 * Database access for the accounts. An account is a natural person that has a
 * password, a Microsoft link or a role: the data lives in the columns of the
 * table `person`.
 */
class UserDao
{
    /** Columns and joins that make up an account. */
    private const SELECT = 'SELECT HEX(p.id) AS id, p.email, p.password_hash, p.active, p.external_id, p.credentials_changed_at,'
        . ' p.failed_attempts, p.locked_until, p.lockout_level, p.privileged_since,'
        . ' n.first_name, n.last_name,'
        . ' (SELECT GROUP_CONCAT(r.role) FROM person_role r WHERE r.person_id = p.id) AS roles'
        . ' FROM person p JOIN natural_person n ON n.person_id = p.id';

    /** Condition for the persons that have an account: a password, a Microsoft link or a role (basic access needs no role). */
    private const HAS_ACCOUNT = '(p.password_hash IS NOT NULL OR p.external_id IS NOT NULL'
        . ' OR EXISTS (SELECT 1 FROM person_role r WHERE r.person_id = p.id))';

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
     * Returns the connection and opens the shared one on first use, so that
     * requests which need no database (e.g. an unauthenticated one) do not
     * trigger a connection.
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
     * Returns all accounts that use an e-mail address (persons of a family may share one).
     *
     * @param string $email The e-mail address; case does not matter.
     *
     * @return array<int, User> The accounts, possibly none.
     */
    public function findByEmail(string $email): array
    {
        $statement = $this->connection()->prepare(
            self::SELECT . ' WHERE ' . self::HAS_ACCOUNT . ' AND p.email = :email ORDER BY n.last_name, n.first_name'
        );
        $statement->execute(['email' => mb_strtolower(trim($email))]);

        return array_map($this->hydrate(...), $statement->fetchAll());
    }

    /**
     * Returns all natural persons that use an e-mail address, with or without an account.
     *
     * @param string $email The e-mail address; case does not matter.
     *
     * @return array<int, User> The persons as accounts (see {@see self::hasAccount()} on the account), possibly none.
     */
    public function findPersonsByEmail(string $email): array
    {
        $statement = $this->connection()->prepare(self::SELECT . ' WHERE p.email = :email ORDER BY n.last_name, n.first_name');
        $statement->execute(['email' => mb_strtolower(trim($email))]);

        return array_map($this->hydrate(...), $statement->fetchAll());
    }

    /**
     * Returns all accounts with a role.
     *
     * @param Role $role The role.
     *
     * @return array<int, User> The accounts, possibly none.
     */
    public function findByRole(Role $role): array
    {
        $statement = $this->connection()->prepare(
            self::SELECT . ' WHERE EXISTS (SELECT 1 FROM person_role r WHERE r.person_id = p.id AND r.role = :role)'
            . ' ORDER BY n.last_name, n.first_name'
        );
        $statement->execute(['role' => $role->value]);

        return array_map($this->hydrate(...), $statement->fetchAll());
    }

    /**
     * Returns the account with the given person id.
     *
     * @param string $id Id of the person (UUID).
     *
     * @return User|null The account, or null when unknown or when the person has no account.
     */
    public function find(string $id): ?User
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $statement = $this->connection()->prepare(self::SELECT . ' WHERE ' . self::HAS_ACCOUNT . ' AND p.id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Returns the account that is linked to a Microsoft account.
     *
     * @param string $externalId Object id (`oid`) of the Microsoft account.
     *
     * @return User|null The account, or null when none is linked.
     */
    public function findByExternalId(string $externalId): ?User
    {
        $statement = $this->connection()->prepare(
            self::SELECT . ' WHERE ' . self::HAS_ACCOUNT . ' AND p.external_id = :externalId'
        );
        $statement->execute(['externalId' => $externalId]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Returns a natural person as an account candidate, also when it has no role yet.
     *
     * @param string $id Id of the person (UUID).
     *
     * @return User|null The person with its names and e-mail address, or null when unknown.
     */
    public function findPerson(string $id): ?User
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $statement = $this->connection()->prepare(self::SELECT . ' WHERE p.id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Stores roles, password hash, active flag and Microsoft id of the person behind an account.
     *
     * The e-mail address and the names are data of the person and are not changed here.
     * Two accounts must not have the same e-mail address and the same name, because
     * the login could not tell them apart.
     *
     * @param User $user The account; its id is the id of an existing natural person.
     *
     * @throws ValidationException When the person is unknown or the login would be ambiguous.
     */
    public function save(User $user): void
    {
        $id = $user->getId();
        if ($id === null || $this->findPerson($id) === null) {
            throw new ValidationException('id', 'Die Person zum Konto existiert nicht');
        }
        if ($user->hasAccount()) {
            foreach ($this->findByEmail((string) $user->getEmail()) as $other) {
                if ($other->getId() !== $id && $other->hasName((string) $user->getFirstName(), (string) $user->getLastName())) {
                    throw new ValidationException('email', 'Diese Kombination aus E-Mail-Adresse und Name hat bereits ein Konto');
                }
            }
        }

        $ownTransaction = !$this->connection()->inTransaction();
        if ($ownTransaction) {
            $this->connection()->beginTransaction();
        }
        try {
            $statement = $this->connection()->prepare(
                'UPDATE person SET password_hash = :passwordHash, active = :active,'
                . ' external_id = :externalId, credentials_changed_at = :changedAt, failed_attempts = :failed,'
                . ' locked_until = :lockedUntil, lockout_level = :level, privileged_since = :privileged WHERE id = UNHEX(:id)'
            );
            $statement->execute([
                'passwordHash' => $user->getPasswordHash(),
                'active'       => $user->isActive() ? 1 : 0,
                'externalId'   => $user->getExternalId(),
                'changedAt'    => $user->getCredentialsChangedAt(),
                'failed'       => $user->getFailedAttempts(),
                'lockedUntil'  => $user->getLockedUntil(),
                'level'        => $user->getLockoutLevel(),
                'privileged'   => $user->getPrivilegedSince(),
                'id'           => Uuid::toHex($id),
            ]);

            $this->connection()->prepare('DELETE FROM person_role WHERE person_id = UNHEX(:id)')
                ->execute(['id' => Uuid::toHex($id)]);
            $insert = $this->connection()->prepare('INSERT INTO person_role (person_id, role) VALUES (UNHEX(:id), :role)');
            foreach ($user->getRoles() as $role) {
                $insert->execute(['id' => Uuid::toHex($id), 'role' => $role->value]);
            }

            if ($ownTransaction) {
                $this->connection()->commit();
            }
        } catch (\Throwable $exception) {
            if ($ownTransaction) {
                $this->connection()->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Changes the e-mail address of the person behind an account.
     *
     * @param User   $user  The account.
     * @param string $email The new e-mail address (not unique, but not together with the same name as another account).
     *
     * @throws ValidationException When the combination of address and name is taken.
     */
    public function changeEmail(User $user, string $email): void
    {
        $this->assertEmailAndNameFree($user, $email);
        $statement = $this->connection()->prepare('UPDATE person SET email = :email WHERE id = UNHEX(:id)');
        $statement->execute(['email' => $email, 'id' => Uuid::toHex((string) $user->getId())]);
        $user->setEmail($email);
    }

    /**
     * Makes sure that no other account has the same e-mail address and name.
     *
     * @param User   $user  The account.
     * @param string $email The e-mail address to check.
     *
     * @throws ValidationException When another account has the combination.
     */
    protected function assertEmailAndNameFree(User $user, string $email): void
    {
        $this->assertCombinationFree($user, $email, (string) $user->getFirstName(), (string) $user->getLastName(), 'email');
    }

    /**
     * Makes sure that a new name does not clash with another account that has the
     * same e-mail address, because the login could not tell the two apart.
     *
     * @param User   $user      The account that changes its name.
     * @param string $firstName The new first name.
     * @param string $lastName  The new last name.
     *
     * @throws ValidationException When another account has the combination.
     */
    public function assertNameFree(User $user, string $firstName, string $lastName): void
    {
        if ($user->getEmail() === null) {
            return;
        }
        $this->assertCombinationFree($user, $user->getEmail(), $firstName, $lastName, 'lastName');
    }

    /**
     * Checks that no other account has the combination of e-mail address and name.
     *
     * @param User   $user      The account to leave out.
     * @param string $email     The e-mail address.
     * @param string $firstName The first name.
     * @param string $lastName  The last name.
     * @param string $field     Field named in the error.
     *
     * @throws ValidationException When another account has the combination.
     */
    private function assertCombinationFree(User $user, string $email, string $firstName, string $lastName, string $field): void
    {
        foreach ($this->findByEmail($email) as $other) {
            if ($other->getId() !== $user->getId() && $other->hasName($firstName, $lastName)) {
                throw new ValidationException($field, 'Diese Kombination aus E-Mail-Adresse und Name hat bereits ein Konto');
            }
        }
    }

    /**
     * Counts the active accounts with the role admin.
     *
     * @return int The number of active admins.
     */
    public function countActiveAdmins(): int
    {
        $statement = $this->connection()->query(
            "SELECT COUNT(*) FROM person p JOIN person_role r ON r.person_id = p.id AND r.role = 'admin' WHERE p.active = 1"
        );

        return $statement === false ? 0 : (int) $statement->fetchColumn();
    }

    /**
     * Turns a database row into an account.
     *
     * @param array<string, mixed> $row Row of `person` joined with `natural_person`.
     *
     * @return User The hydrated account.
     */
    protected function hydrate(array $row): User
    {
        $user = new User();
        $user->setId(Uuid::fromBinary((string) hex2bin((string) $row['id'])));
        if ($row['email'] !== null) {
            $user->setEmail((string) $row['email']);
        }
        $user->setFirstName((string) $row['first_name']);
        $user->setLastName((string) $row['last_name']);
        $user->setPasswordHash($row['password_hash'] === null ? null : (string) $row['password_hash']);
        $user->setRoles($row['roles'] === null ? [] : explode(',', (string) $row['roles']));
        $user->setActive((int) $row['active'] === 1);
        $user->setExternalId($row['external_id'] === null ? null : (string) $row['external_id']);
        $user->setCredentialsChangedAt($row['credentials_changed_at'] === null ? null : (int) $row['credentials_changed_at']);
        $user->restoreLoginState(
            (int) $row['failed_attempts'],
            $row['locked_until'] === null ? null : (int) $row['locked_until'],
            (int) $row['lockout_level'],
            $row['privileged_since'] === null ? null : (int) $row['privileged_since']
        );

        return $user;
    }
}
