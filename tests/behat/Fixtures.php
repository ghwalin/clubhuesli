<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Model\Group;
use Clubhuesli\Model\Membership;
use Clubhuesli\Model\MembershipRole;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\Season;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Model\User;

/**
 * Test data of the browser suite, written into the freshly emptied test schema before every scenario.
 *
 * Names are chosen so that they do not collide with the data the scenarios create themselves
 * (for example the current season «Aktuell» and the group «Funktionäre»). All passwords are `geheimes-pw-1234`.
 *
 * | Person            | E-mail                      | Account                                        |
 * |-------------------|-----------------------------|------------------------------------------------|
 * | Admin Example     | admin@example.org           | role Admin                                     |
 * | Olivia Seedoffice | olivia@seed.example.org     | role Geschäftsstelle                           |
 * | Basil Seedbasis   | basil@seed.example.org      | no role (basic access)                         |
 * | Carla Seedcoach   | carla@seed.example.org      | none; coach of «Seed U18» in «Seed Vorjahr»    |
 * | Peter Seedparent  | peter@seed.example.org      | none; guardian of Pia                          |
 * | Pia Seedplayer    | (none, minor)               | none; player of «Seed U18» in «Seed Vorjahr»   |
 */
final class Fixtures
{
    /** Password of every seeded account. */
    public const PASSWORD = 'geheimes-pw-1234';

    /**
     * Creates the test data.
     *
     * @return User The account of the admin.
     */
    public static function seed(): User
    {
        $persons     = new PersonDao();
        $users       = new UserDao();
        $admin       = self::account($persons, $users, 'Admin', 'Example', 'admin@example.org', [Role::ADMIN]);
        self::account($persons, $users, 'Olivia', 'Seedoffice', 'olivia@seed.example.org', [Role::OFFICE]);
        self::account($persons, $users, 'Basil', 'Seedbasis', 'basil@seed.example.org', []);

        $coach  = $persons->find($persons->save(self::adult('Carla', 'Seedcoach', 'carla@seed.example.org')));
        $parent = self::adult('Peter', 'Seedparent', 'peter@seed.example.org');
        $parentId = $persons->save($parent);
        $pia = TeamMember::fromArray([
            'firstName' => 'Pia',
            'lastName'  => 'Seedplayer',
            'birthDate' => (new \DateTimeImmutable('-12 years'))->format('Y-m-d'),
        ]);
        $pia->setGuardians([$persons->find($parentId)]);
        $playerId = $persons->save($pia);

        $season = Season::fromArray([
            'name'      => 'Seed Vorjahr',
            'startDate' => (new \DateTimeImmutable('-465 days'))->format('Y-m-d'),
            'endDate'   => (new \DateTimeImmutable('-101 days'))->format('Y-m-d'),
        ]);
        $seasonId = (new SeasonDao())->save($season);
        $groupId  = (new GroupDao())->save(Group::fromArray(['name' => 'Seed U18', 'groupType' => 'TEAM']));

        $memberships = new MembershipDao();
        foreach ([[(string) $coach->getId(), MembershipRole::COACH], [$playerId, MembershipRole::PLAYER]] as [$personId, $role]) {
            $membership = new Membership();
            $membership->setGroupId($groupId);
            $membership->setPersonId($personId);
            $membership->setSeasonId($seasonId);
            $membership->setRole($role);
            $memberships->save($membership);
        }

        return $admin;
    }

    /**
     * Stores a natural person with an account.
     *
     * @param PersonDao        $persons   Data access for persons.
     * @param UserDao          $users     Data access for accounts.
     * @param string           $firstName First name.
     * @param string           $lastName  Last name.
     * @param string           $email     E-mail address.
     * @param array<int, Role> $roles     Roles; none = basic access.
     *
     * @return User The account.
     */
    private static function account(
        PersonDao $persons,
        UserDao $users,
        string $firstName,
        string $lastName,
        string $email,
        array $roles,
    ): User {
        $id   = $persons->save(self::adult($firstName, $lastName, $email));
        $user = $users->findPerson($id) ?? throw new \RuntimeException('Person not stored');
        $user->setPassword(self::PASSWORD);
        $user->setRoles($roles);
        $users->save($user);

        return $user;
    }

    /**
     * Builds an adult natural person.
     *
     * @param string $firstName First name.
     * @param string $lastName  Last name.
     * @param string $email     E-mail address.
     *
     * @return NaturalPerson The person (not stored).
     */
    private static function adult(string $firstName, string $lastName, string $email): NaturalPerson
    {
        return NaturalPerson::fromArray(['firstName' => $firstName, 'lastName' => $lastName, 'email' => $email]);
    }
}
