<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

/**
 * Tests the account of the login stub (roles admin and office).
 */
final class UserTest extends TestCase
{
    /**
     * The password is hashed and can be verified.
     */
    public function testPasswordIsHashedAndVerified(): void
    {
        $user = new User();
        $user->setEmail('Admin@Example.ORG');
        $user->setPassword('geheim1234');
        $user->setRoles(['admin']);

        self::assertSame('admin@example.org', $user->getEmail());
        self::assertSame([Role::ADMIN], $user->getRoles());
        self::assertNotSame('geheim1234', $user->getPasswordHash());
        self::assertTrue($user->verifyPassword('geheim1234'));
        self::assertFalse($user->verifyPassword('falsch1234'));
    }

    /**
     * A password shorter than eight characters is rejected.
     */
    public function testShortPasswordIsRejected(): void
    {
        $this->expectException(ValidationException::class);

        (new User())->setPassword('kurz');
    }

    /**
     * Only the two roles of sprint 1 are accepted.
     */
    public function testUnknownRoleIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Bitte gültige Rollen wählen (admin oder office)');

        (new User())->setRoles(['admin', 'coach']);
    }

    /**
     * Both roles of sprint 1 may manage persons and see the AHV number.
     */
    public function testBothRolesManagePersons(): void
    {
        foreach (Role::cases() as $role) {
            self::assertTrue($role->mayManagePersons());
            self::assertTrue($role->maySeeAhvNumber());
        }
    }

    /**
     * The payload for the API never contains the password hash.
     */
    public function testPayloadHidesPasswordHash(): void
    {
        $user = new User();
        $user->setEmail('office@example.org');
        $user->setPassword('geheim1234');
        $user->setRoles(['office']);

        self::assertArrayNotHasKey('passwordHash', $user->toArray());
        self::assertSame('Geschäftsstelle', $user->toArray()['roleLabel']);
    }

    /**
     * Names are compared without regard to case and surrounding blanks.
     */
    public function testNamesAreComparedLeniently(): void
    {
        $user = new User();
        $user->setFirstName('Anna');
        $user->setLastName('Müller');

        self::assertTrue($user->hasName(' anna ', 'MÜLLER'));
        self::assertFalse($user->hasName('Anna', 'Muster'));
    }

    /**
     * An account without a password cannot log in with a password.
     */
    public function testAccountWithoutPasswordRefusesEveryPassword(): void
    {
        self::assertFalse((new User())->verifyPassword('irgendwas123'));
    }

    /**
     * A person may have several roles; duplicates collapse and the order is the one of the enum.
     */
    public function testAPersonMayHaveSeveralRoles(): void
    {
        $user = new User();
        $user->setRoles(['office', Role::ADMIN, 'office']);

        self::assertSame([Role::ADMIN, Role::OFFICE], $user->getRoles());
        self::assertTrue($user->hasRole(Role::OFFICE));
        self::assertTrue($user->hasAnyRole([Role::ADMIN]));
        self::assertSame('Admin, Geschäftsstelle', $user->toArray()['roleLabel']);
        self::assertSame(['admin', 'office'], $user->toArray()['roles']);
    }

    /**
     * Without a role the person has no account and no permissions.
     */
    public function testNoRoleMeansNoAccount(): void
    {
        $user = new User();

        self::assertFalse($user->hasAccount());
        self::assertFalse($user->hasAnyRole([Role::ADMIN, Role::OFFICE]));
        self::assertFalse($user->mayManagePersons());
        self::assertFalse($user->maySeeAhvNumber());
    }
}
