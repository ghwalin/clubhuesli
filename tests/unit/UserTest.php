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
        $user->setPassword('geheimes-pw-1234');
        $user->setRoles(['admin']);

        self::assertSame('admin@example.org', $user->getEmail());
        self::assertSame([Role::ADMIN], $user->getRoles());
        self::assertNotSame('geheimes-pw-1234', $user->getPasswordHash());
        self::assertTrue($user->verifyPassword('geheimes-pw-1234'));
        self::assertFalse($user->verifyPassword('falsches-pw-1234'));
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
     * Only the roles admin, office, coach and helper_coordinator are accepted.
     */
    public function testUnknownRoleIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Bitte gültige Rollen wählen (admin, office, coach, sports_manager, helper_coordinator, finance, js_coordinator oder communication)');

        (new User())->setRoles(['admin', 'president']);
    }

    /**
     * Communication writes to everybody, so it needs a passkey or Microsoft.
     */
    public function testCommunicationRequiresAStrongLogin(): void
    {
        $user = new User();
        $user->setRoles(['communication']);

        self::assertTrue($user->requiresStrongLogin());
    }

    /**
     * Admin and office manage persons and see the AHV number; a coach only captures persons.
     */
    public function testRolesAndTheirPermissions(): void
    {
        foreach ([Role::ADMIN, Role::OFFICE] as $role) {
            self::assertTrue($role->mayManagePersons());
            self::assertTrue($role->mayCapturePersons());
            self::assertTrue($role->maySeeAhvNumber());
        }
        self::assertFalse(Role::COACH->mayManagePersons());
        self::assertTrue(Role::COACH->mayCapturePersons());
        self::assertFalse(Role::COACH->maySeeAhvNumber());
        self::assertSame('Coach', Role::COACH->label());
    }

    /**
     * The helper coordinator manages the helper assignments club-wide but no persons; the admin has the
     * same rights, the office and the coach have none for the helpers.
     */
    public function testHelperCoordinatorManagesOnlyTheHelpers(): void
    {
        $role = Role::HELPER_COORDINATOR;
        self::assertSame('helper_coordinator', $role->value);
        self::assertSame('Helferkoordinatorin', $role->label());
        self::assertTrue($role->mayManageHelpers());
        self::assertFalse($role->mayManagePersons());
        self::assertFalse($role->mayCapturePersons());
        self::assertFalse($role->maySeeAhvNumber());
        self::assertTrue(Role::ADMIN->mayManageHelpers());
        self::assertFalse(Role::OFFICE->mayManageHelpers());
        self::assertFalse(Role::COACH->mayManageHelpers());
    }

    /**
     * The helper coordinator needs no strong login and the rights come with the role, not with a team.
     */
    public function testHelperCoordinatorOnUserLevel(): void
    {
        $user = new User();
        $user->setRoles(['helper_coordinator', 'coach']);

        self::assertSame([Role::COACH, Role::HELPER_COORDINATOR], $user->getRoles());
        self::assertTrue($user->mayManageHelpers());
        self::assertFalse($user->mayManagePersons());
        self::assertTrue($user->mayCapturePersons());
        self::assertFalse($user->requiresStrongLogin());

        $office = new User();
        $office->setRoles(['office']);
        self::assertFalse($office->mayManageHelpers());
    }

    /**
     * The payload for the API never contains the password hash.
     */
    public function testPayloadHidesPasswordHash(): void
    {
        $user = new User();
        $user->setEmail('office@example.org');
        $user->setPassword('geheimes-pw-1234');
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
     * Without a role, a password and a Microsoft link the person has no account and no permissions.
     */
    public function testNoRoleAndNoPasswordMeansNoAccount(): void
    {
        $user = new User();

        self::assertFalse($user->hasAccount());
        self::assertFalse($user->hasAnyRole([Role::ADMIN, Role::OFFICE]));
        self::assertFalse($user->mayManagePersons());
        self::assertFalse($user->mayCapturePersons());
        self::assertFalse($user->maySeeAhvNumber());
    }

    /**
     * A password or a Microsoft link makes the account; a role is not needed (basic access).
     */
    public function testPasswordOrMicrosoftLinkMakesTheAccount(): void
    {
        $withPassword = new User();
        $withPassword->setPassword('geheimes-pw-1234');
        $linked = new User();
        $linked->setExternalId('oid-1');

        self::assertTrue($withPassword->hasAccount());
        self::assertSame([], $withPassword->getRoles());
        self::assertFalse($withPassword->mayManagePersons());
        self::assertFalse($withPassword->mayCapturePersons());
        self::assertTrue($linked->hasAccount());
    }

    /**
     * The J+S coordinator logs in like admin and office: passkey or Microsoft, the password only for 14 days.
     */
    public function testJsCoordinatorNeedsAStrongLogin(): void
    {
        $user = new \Clubhuesli\Model\User();
        $user->setRoles(['js_coordinator']);

        self::assertTrue($user->requiresStrongLogin());
        self::assertNotNull($user->getPasswordGraceEnd());
        self::assertTrue($user->maySeeAhvNumber());
    }

    /**
     * The sports manager sees the data of all teams: passkey or Microsoft, the password only for 14 days.
     */
    public function testSportsManagerNeedsAStrongLogin(): void
    {
        $user = new \Clubhuesli\Model\User();
        $user->setRoles(['sports_manager']);
        $now = time();

        self::assertTrue($user->requiresStrongLogin());
        self::assertTrue($user->mayLogInWithPassword(false, $now));
        self::assertFalse($user->mayLogInWithPassword(true, $now));
        self::assertFalse($user->mayLogInWithPassword(false, $now + 15 * 86400));
    }
}
