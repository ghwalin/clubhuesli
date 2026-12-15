<?php

declare(strict_types=1);

namespace Clubhuesli\Behat\Mysql;

use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Tests\Fake\AccountFixture;
use PDO;

/**
 * Real account DAO (MySQL) with the set-up methods of the acceptance tests.
 *
 * An account is the person behind it, so setting one up stores a natural person.
 * It starts with one account (default: an admin), like the in-memory DAO.
 */
final class MysqlUserDao extends UserDao implements AccountFixture
{
    /** @var User The first account of this DAO. */
    private User $user;

    /**
     * @param PDO                   $connection Connection to the test database.
     * @param PersonDao             $personDao  Data access for persons.
     * @param string                $email      Login e-mail address.
     * @param string                $password   Clear-text password.
     * @param Role|array<int, Role> $role       Role or roles of the account.
     * @param string                $firstName  First name of the person.
     * @param string                $lastName   Last name of the person.
     */
    public function __construct(
        PDO $connection,
        private readonly PersonDao $personDao,
        string $email = 'admin@example.org',
        string $password = 'geheimes-pw-1234',
        Role|array $role = Role::ADMIN,
        string $firstName = 'Admin',
        string $lastName = 'Example',
    ) {
        parent::__construct($connection);

        $this->user = $this->add($email, $password, $role, $firstName, $lastName);
    }

    /**
     * {@inheritDoc}
     */
    public function add(
        string $email,
        string $password,
        Role|array $role = Role::OFFICE,
        string $firstName = 'Person',
        string $lastName = 'Muster',
    ): User {
        // Like in the in-memory DAO every set-up starts from a new account: an earlier account with the
        // same address and name (of a previous step of the scenario) is replaced, because the login
        // could not tell two of them apart. Its person goes too, so what it created loses its creator.
        foreach ($this->findByEmail($email) as $existing) {
            if ($existing->hasName($firstName, $lastName)) {
                $this->personDao->delete((string) $existing->getId());
            }
        }

        $person = new NaturalPerson();
        $person->setFirstName($firstName);
        $person->setLastName($lastName);
        $person->setEmail($email);
        $id = $this->personDao->save($person);

        $user = $this->findPerson((string) $id);
        $this->setUp($user, $password, $role);

        return $this->findPerson((string) $id);
    }

    /**
     * {@inheritDoc}
     */
    public function addForPerson(NaturalPerson $person, string $password, Role|array $role = []): User
    {
        $user = $this->findPerson((string) $person->getId());
        $this->setUp($user, $password, $role);

        return $this->findPerson((string) $person->getId());
    }

    /**
     * {@inheritDoc}
     */
    public function remove(string $id): void
    {
        $user = $this->findPerson($id);
        if ($user === null) {
            return;
        }
        $user->setPasswordHash(null);
        $user->setExternalId(null);
        $user->setRoles([]);
        $this->save($user);
    }

    /**
     * {@inheritDoc}
     */
    public function getUser(): User
    {
        return $this->findPerson((string) $this->user->getId()) ?? $this->user;
    }

    /**
     * Gives the account a password and roles and stores it.
     *
     * @param User|null             $user     The person as an account candidate.
     * @param string                $password Clear-text password; empty means none.
     * @param Role|array<int, Role> $role     Role or roles.
     */
    private function setUp(?User $user, string $password, Role|array $role): void
    {
        if ($user === null) {
            return;
        }
        if ($password !== '') {
            $user->setPassword($password);
        }
        $user->setRoles(is_array($role) ? $role : [$role]);
        $this->save($user);
    }
}
