<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\UserDao;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Uuid;

/**
 * Account DAO keeping accounts in memory, used by the API tests.
 *
 * It starts with one account; {@see self::add()} adds more, e.g. persons of a
 * family who share an e-mail address.
 */
final class InMemoryUserDao extends UserDao implements AccountFixture
{
    /** @var array<string, User> Accounts by id. */
    private array $users = [];

    /** @var User The first account of this DAO. */
    private User $user;

    /**
     * @param string $email     Login e-mail address.
     * @param string $password  Clear-text password.
     * @param Role|array<int, Role> $role Role or roles of the account.
     * @param string $firstName First name of the person.
     * @param string $lastName  Last name of the person.
     */
    public function __construct(
        string $email = 'admin@example.org',
        string $password = 'geheimes-pw-1234',
        Role|array $role = Role::ADMIN,
        string $firstName = 'Admin',
        string $lastName = 'Example',
    ) {
        parent::__construct();

        $this->user = $this->add($email, $password, $role, $firstName, $lastName);
    }

    /**
     * Adds an account.
     *
     * @param string $email     Login e-mail address.
     * @param string $password  Clear-text password; an empty string creates an account without password.
     * @param Role|array<int, Role> $role Role or roles of the account.
     * @param string $firstName First name of the person.
     * @param string $lastName  Last name of the person.
     *
     * @return User The new account.
     */
    public function add(
        string $email,
        string $password,
        Role|array $role = Role::OFFICE,
        string $firstName = 'Person',
        string $lastName = 'Muster',
    ): User {
        $user = new User();
        $user->setId(Uuid::generate());
        $user->setEmail($email);
        $user->setFirstName($firstName);
        $user->setLastName($lastName);
        if ($password !== '') {
            $user->setPassword($password);
        }
        $user->setRoles(is_array($role) ? $role : [$role]);
        $this->users[(string) $user->getId()] = $user;

        return $user;
    }

    /**
     * Adds an account for a person that is stored elsewhere (the account gets the id of the person).
     *
     * @param NaturalPerson         $person   The stored person; its names and e-mail address are used.
     * @param string                $password Clear-text password; an empty string creates an account without password.
     * @param Role|array<int, Role> $role     Role or roles; an empty array means no role (basic access).
     *
     * @return User The new account.
     */
    public function addForPerson(NaturalPerson $person, string $password, Role|array $role = []): User
    {
        $user = User::forPerson($person);
        if ($password !== '') {
            $user->setPassword($password);
        }
        $user->setRoles(is_array($role) ? $role : [$role]);
        $this->users[(string) $user->getId()] = $user;

        return $user;
    }

    /**
     * Takes over the accounts of an earlier DAO, as a database keeps them when another user logs in.
     * An account with the same address and name as one of this DAO is replaced, because the login
     * could not tell the two apart.
     *
     * @param self $previous The DAO used so far.
     */
    public function takeOver(self $previous): void
    {
        foreach ($previous->users as $id => $account) {
            foreach ($this->findByEmail((string) $account->getEmail()) as $own) {
                if ($account->hasName((string) $own->getFirstName(), (string) $own->getLastName())) {
                    continue 2;
                }
            }
            $this->users[$id] = $account;
        }
    }

    /**
     * Removes an account without any checks (test setup).
     *
     * @param string $id Id of the account.
     */
    public function remove(string $id): void
    {
        unset($this->users[strtolower($id)]);
    }

    /**
     * Returns the first account of this DAO (the object itself, as used for the session).
     *
     * @return User The account.
     */
    public function getUser(): User
    {
        return $this->user;
    }

    /**
     * {@inheritDoc}
     */
    public function findByEmail(string $email): array
    {
        $email = mb_strtolower(trim($email));

        return array_values(array_map(
            static fn (User $user): User => clone $user,
            array_filter($this->users, static fn (User $user): bool => $user->getEmail() === $email)
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function findPersonsByEmail(string $email): array
    {
        return $this->findByEmail($email);
    }

    /**
     * {@inheritDoc}
     */
    public function findByRole(Role $role): array
    {
        return array_values(array_map(
            static fn (User $user): User => clone $user,
            array_filter($this->users, static fn (User $user): bool => $user->hasRole($role))
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function find(string $id): ?User
    {
        $user = $this->users[strtolower($id)] ?? null;

        return $user === null ? null : clone $user;
    }

    /**
     * {@inheritDoc}
     */
    public function findPerson(string $id): ?User
    {
        return $this->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function findByExternalId(string $externalId): ?User
    {
        foreach ($this->users as $user) {
            if ($user->getExternalId() === $externalId) {
                return clone $user;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function save(User $user): void
    {
        if (!$user->hasAccount()) {
            unset($this->users[(string) $user->getId()]);

            return;
        }
        $this->users[(string) $user->getId()] = clone $user;
    }

    /**
     * {@inheritDoc}
     */
    public function changeEmail(User $user, string $email): void
    {
        $this->assertEmailAndNameFree($user, $email);
        $user->setEmail($email);
        if (isset($this->users[(string) $user->getId()])) {
            $this->users[(string) $user->getId()]->setEmail($email);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function countActiveAdmins(): int
    {
        return count(array_filter(
            $this->users,
            static fn (User $user): bool => $user->hasRole(Role::ADMIN) && $user->isActive()
        ));
    }
}
