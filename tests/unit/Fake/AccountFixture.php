<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;

/**
 * What the acceptance tests need of an account DAO besides the real one: setting up accounts.
 * Implemented in memory ({@see InMemoryUserDao}) and for MySQL (`Clubhuesli\Behat\Mysql\MysqlUserDao`).
 */
interface AccountFixture
{
    /**
     * Returns the first account of this DAO (the one the scenario logs in with).
     *
     * @return User The account.
     */
    public function getUser(): User;

    /**
     * Adds an account (and its person when needed).
     *
     * @param string                $email     Login e-mail address.
     * @param string                $password  Clear-text password; an empty string creates an account without password.
     * @param Role|array<int, Role> $role      Role or roles.
     * @param string                $firstName First name.
     * @param string                $lastName  Last name.
     *
     * @return User The account.
     */
    public function add(string $email, string $password, Role|array $role = Role::OFFICE, string $firstName = 'Person', string $lastName = 'Muster'): User;

    /**
     * Adds an account for a person that is stored elsewhere.
     *
     * @param NaturalPerson         $person   The stored person.
     * @param string                $password Clear-text password; an empty string creates an account without password.
     * @param Role|array<int, Role> $role     Role or roles; an empty array means no role (basic access).
     *
     * @return User The account.
     */
    public function addForPerson(NaturalPerson $person, string $password, Role|array $role = []): User;

    /**
     * Removes an account without any checks (test setup).
     *
     * @param string $id Id of the account.
     */
    public function remove(string $id): void;
}
