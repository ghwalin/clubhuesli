<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

use Clubhuesli\Uuid;
use Clubhuesli\Validation\CommonPasswords;
use Clubhuesli\Validation\ValidationException;
use Clubhuesli\Validation\Validator;

/**
 * The account of a person: every natural person can be a user.
 *
 * The account is not a record of its own. Its id is the id of the person.
 * Password hash, active flag and Microsoft object id are columns of the table
 * `person`, the roles are rows of `person_role`: a person may have several
 * roles. A person has an account as soon as it has a password or a Microsoft link; a role
 * is not needed (basic access). The e-mail address is the one of the person and therefore
 * not unique (families share an address): a login is identified by e-mail
 * address plus first and last name, see `AuthController`.
 */
final class User
{
    /** Minimum length of a password. */
    public const MIN_PASSWORD_LENGTH = 12;

    /** Failed password logins in a row that lock the login. */
    public const MAX_FAILED_ATTEMPTS = 3;

    /** Length of the first lock in seconds (5 minutes); every further lock doubles it. */
    public const FIRST_LOCK_SECONDS = 300;

    /** Longest lock in seconds (24 hours). */
    public const MAX_LOCK_SECONDS = 86400;

    /** Seconds after the assignment of the role admin or office in which the password still works (14 days). */
    public const PASSWORD_GRACE_SECONDS = 1209600;

    /** @var string|null Id (UUID) of the person behind the account. */
    private ?string $id = null;

    /** @var string|null E-mail address of the person (not unique). */
    private ?string $email = null;

    /** @var string|null First name of the person. */
    private ?string $firstName = null;

    /** @var string|null Last name of the person. */
    private ?string $lastName = null;

    /** @var string|null Hash of the password; null when only Microsoft or passkey login is possible. */
    private ?string $passwordHash = null;

    /** @var array<int, Role> Roles of the account, in the order of the enum; empty = the person has no account. */
    private array $roles = [];

    /** @var bool Whether the account may log in. */
    private bool $active = true;

    /** @var string|null Object id (oid) of the linked Microsoft account. */
    private ?string $externalId = null;

    /** @var int|null Milliseconds since 1970 of the last change of password or passkeys; older sessions are ended. */
    private ?int $credentialsChangedAt = null;

    /** @var int Failed password logins in a row since the last success or lock. */
    private int $failedAttempts = 0;

    /** @var int|null Time (seconds since 1970) until which the password login is locked. */
    private ?int $lockedUntil = null;

    /** @var int Number of locks so far; it sets the length of the next one. */
    private int $lockoutLevel = 0;

    /** @var int|null Time (seconds since 1970) since when the person has the role admin or office. */
    private ?int $privilegedSince = null;

    /**
     * Creates the (not yet existing) account of a stored natural person.
     *
     * @param NaturalPerson $person The person; it must be stored.
     *
     * @return self The account without role and password.
     */
    public static function forPerson(NaturalPerson $person): self
    {
        $user = new self();
        $user->setId($person->getId());
        if ($person->getEmail() !== null) {
            $user->setEmail($person->getEmail());
        }
        $user->setFirstName($person->getFirstName());
        $user->setLastName($person->getLastName());

        return $user;
    }

    /**
     * Tells whether the person has an account: a password, a Microsoft link or a role.
     * Without a role the person has the basic access only.
     *
     * @return bool True when the person can be a user.
     */
    public function hasAccount(): bool
    {
        return $this->roles !== [] || $this->passwordHash !== null || $this->externalId !== null;
    }

    /**
     * Returns the id of the account, which is the id of the person.
     *
     * @return string|null The id (UUID), or null for an account that is not linked to a stored person.
     */
    public function getId(): ?string
    {
        return $this->id;
    }

    /**
     * Sets the id of the person behind the account.
     *
     * @param string|null $id The id (UUID).
     *
     * @throws ValidationException When the id is not a UUID.
     */
    public function setId(?string $id): void
    {
        if ($id !== null && !Uuid::isValid($id)) {
            throw new ValidationException('id', 'Ungültige Benutzer-Id');
        }
        $this->id = $id === null ? null : strtolower($id);
    }

    /**
     * Returns the id of the person behind the account (same as the id of the account).
     *
     * @return string|null The person id (UUID).
     */
    public function getPersonId(): ?string
    {
        return $this->id;
    }

    /**
     * Returns the e-mail address of the person.
     *
     * @return string|null The address in lower case.
     */
    public function getEmail(): ?string
    {
        return $this->email;
    }

    /**
     * Sets the e-mail address.
     *
     * @param string|null $email The address.
     *
     * @throws ValidationException When the address is missing or invalid.
     */
    public function setEmail(?string $email): void
    {
        $email = Validator::optionalEmail($email);
        if ($email === null) {
            throw new ValidationException('email', 'Bitte E-Mail-Adresse eingeben');
        }
        $this->email = mb_strtolower($email);
    }

    /**
     * Returns the first name of the person.
     *
     * @return string|null The first name.
     */
    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    /**
     * Sets the first name of the person.
     *
     * @param string|null $firstName The first name.
     */
    public function setFirstName(?string $firstName): void
    {
        $this->firstName = Validator::trimToNull($firstName);
    }

    /**
     * Returns the last name of the person.
     *
     * @return string|null The last name.
     */
    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    /**
     * Sets the last name of the person.
     *
     * @param string|null $lastName The last name.
     */
    public function setLastName(?string $lastName): void
    {
        $this->lastName = Validator::trimToNull($lastName);
    }

    /**
     * Tells whether first and last name equal the given ones (ignoring case and surrounding blanks).
     *
     * @param string $firstName First name to compare.
     * @param string $lastName  Last name to compare.
     *
     * @return bool True when both names match.
     */
    public function hasName(string $firstName, string $lastName): bool
    {
        $normalise = static fn (?string $text): string => mb_strtolower(trim((string) $text));

        return $normalise($this->firstName) === $normalise($firstName)
            && $normalise($this->lastName) === $normalise($lastName);
    }

    /**
     * Returns the full name of the person.
     *
     * @return string «First Last».
     */
    public function getDisplayName(): string
    {
        return trim($this->firstName . ' ' . $this->lastName);
    }

    /**
     * Returns the password hash.
     *
     * @return string|null The hash, or null when the account has no password.
     */
    public function getPasswordHash(): ?string
    {
        return $this->passwordHash;
    }

    /**
     * Sets the password hash (used when loading an account).
     *
     * @param string|null $passwordHash The hash, null for an account without password.
     */
    public function setPasswordHash(?string $passwordHash): void
    {
        $this->passwordHash = Validator::trimToNull($passwordHash);
    }

    /**
     * Hashes and stores a new password.
     *
     * @param string $password The clear-text password.
     *
     * @throws ValidationException When the password is too short or too common.
     */
    public function setPassword(string $password): void
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new ValidationException(
                'password',
                sprintf('Passwort: mindestens %d Zeichen', self::MIN_PASSWORD_LENGTH)
            );
        }
        if (CommonPasswords::isCommon($password)) {
            throw new ValidationException('password', 'Dieses Passwort ist zu häufig');
        }
        $this->setPasswordHash(password_hash($password, PASSWORD_DEFAULT));
    }

    /**
     * Checks a clear-text password against the stored hash.
     *
     * @param string $password The password to check.
     *
     * @return bool True when it matches; always false for an account without password.
     */
    public function verifyPassword(string $password): bool
    {
        $hash = $this->getPasswordHash();

        return $hash !== null && password_verify($password, $hash);
    }

    /**
     * Returns the roles.
     *
     * @return array<int, Role> The roles in the order of the enum; empty when the person has no account.
     */
    public function getRoles(): array
    {
        return $this->roles;
    }

    /**
     * Sets the roles; duplicates are ignored, an empty list means no account.
     *
     * @param array<int, Role|string> $roles The roles or their values (`admin`, `office`, `coach`, `sports_manager`, `helper_coordinator`, `finance`, `js_coordinator`, `communication`).
     *
     * @throws ValidationException When a role is unknown.
     */
    public function setRoles(array $roles): void
    {
        $selected = [];
        foreach ($roles as $role) {
            $resolved = $role instanceof Role ? $role : Role::tryFrom(strtolower(trim((string) $role)));
            if ($resolved === null) {
                throw new ValidationException('roles', 'Bitte gültige Rollen wählen (admin, office, coach, sports_manager, helper_coordinator, finance, js_coordinator oder communication)');
            }
            $selected[$resolved->value] = $resolved;
        }
        $this->roles = array_values(array_filter(
            Role::cases(),
            static fn (Role $case): bool => isset($selected[$case->value])
        ));
        if (!$this->requiresStrongLogin()) {
            $this->privilegedSince = null;
        } elseif ($this->privilegedSince === null) {
            $this->privilegedSince = time();
        }
    }

    /**
     * Starts the period in which the password still works for admin and office anew (after an access reset).
     */
    public function restartPasswordGrace(): void
    {
        $this->privilegedSince = $this->requiresStrongLogin() ? time() : null;
    }

    /**
     * Returns the end of the period in which an admin or office account without passkey and Microsoft link may still
     * log in with the password.
     *
     * @return int|null Seconds since 1970, or null when the roles demand nothing or the period is not known.
     */
    public function getPasswordGraceEnd(): ?int
    {
        return $this->requiresStrongLogin() && $this->privilegedSince !== null ? $this->privilegedSince + self::PASSWORD_GRACE_SECONDS : null;
    }

    /**
     * Tells whether the roles demand a login with passkey or Microsoft (admin, office, finance, J+S coordinator,
     * sports manager and communication).
     *
     * @return bool True for admin, office, finance, J+S coordinator, sports manager and communication.
     */
    public function requiresStrongLogin(): bool
    {
        foreach ($this->roles as $role) {
            if (in_array($role, [Role::ADMIN, Role::OFFICE, Role::FINANCE, Role::JS_COORDINATOR, Role::SPORTS_MANAGER, Role::COMMUNICATION], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tells whether the password may still be used to log in. Accounts with such a role must use a passkey or
     * Microsoft; until they have one, the password works for 14 days after the role was assigned.
     *
     * @param bool $hasPasskey Whether the account has at least one passkey.
     * @param int  $now        The current time in seconds since 1970.
     *
     * @return bool True when the password login is allowed.
     */
    public function mayLogInWithPassword(bool $hasPasskey, int $now): bool
    {
        if (!$this->requiresStrongLogin()) {
            return true;
        }
        if ($hasPasskey || $this->externalId !== null) {
            return false;
        }

        return $this->privilegedSince !== null && $now < $this->privilegedSince + self::PASSWORD_GRACE_SECONDS;
    }

    /**
     * Tells whether the password login is locked after failed attempts.
     *
     * @param int $now The current time in seconds since 1970.
     *
     * @return bool True while the lock lasts.
     */
    public function isLocked(int $now): bool
    {
        return $this->lockedUntil !== null && $now < $this->lockedUntil;
    }

    /**
     * Counts a failed password login. The third one in a row locks the login for 5 minutes; every
     * further lock lasts twice as long, at most 24 hours.
     *
     * @param int $now The current time in seconds since 1970.
     */
    public function registerFailedLogin(int $now): void
    {
        $this->failedAttempts++;
        if ($this->failedAttempts < self::MAX_FAILED_ATTEMPTS) {
            return;
        }
        $seconds = (int) min(self::MAX_LOCK_SECONDS, self::FIRST_LOCK_SECONDS * (2 ** min($this->lockoutLevel, 20)));
        $this->lockedUntil    = $now + $seconds;
        $this->lockoutLevel++;
        $this->failedAttempts = 0;
    }

    /**
     * Resets counter, lock and lock level after a successful password login.
     */
    public function registerSuccessfulLogin(): void
    {
        $this->failedAttempts = 0;
        $this->lockedUntil    = null;
        $this->lockoutLevel   = 0;
    }

    /**
     * Restores the state of the login protection (from the database).
     *
     * @param int      $failedAttempts  Failed attempts in a row.
     * @param int|null $lockedUntil     End of the lock in seconds since 1970.
     * @param int      $lockoutLevel    Number of locks so far.
     * @param int|null $privilegedSince Since when the person has the role admin or office.
     */
    public function restoreLoginState(int $failedAttempts, ?int $lockedUntil, int $lockoutLevel, ?int $privilegedSince): void
    {
        $this->failedAttempts  = $failedAttempts;
        $this->lockedUntil     = $lockedUntil;
        $this->lockoutLevel    = $lockoutLevel;
        $this->privilegedSince = $privilegedSince;
    }

    /**
     * Returns the failed password logins in a row.
     *
     * @return int The number.
     */
    public function getFailedAttempts(): int
    {
        return $this->failedAttempts;
    }

    /**
     * Returns the end of the current lock.
     *
     * @return int|null Seconds since 1970, or null.
     */
    public function getLockedUntil(): ?int
    {
        return $this->lockedUntil;
    }

    /**
     * Returns the number of locks so far.
     *
     * @return int The level.
     */
    public function getLockoutLevel(): int
    {
        return $this->lockoutLevel;
    }

    /**
     * Returns since when the person has the role admin or office.
     *
     * @return int|null Seconds since 1970, or null.
     */
    public function getPrivilegedSince(): ?int
    {
        return $this->privilegedSince;
    }

    /**
     * Tells whether the account has a role.
     *
     * @param Role $role The role.
     *
     * @return bool True when the role is assigned.
     */
    public function hasRole(Role $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    /**
     * Tells whether the account has at least one of the roles. Where a coach is allowed, a sports manager is
     * allowed, too; which teams it applies to is told by {@see \Clubhuesli\Service\MembershipReader::teamIdsCoachedBy()}.
     *
     * @param array<int, Role> $roles The roles.
     *
     * @return bool True when one of them is assigned.
     */
    public function hasAnyRole(array $roles): bool
    {
        if (in_array(Role::COACH, $roles, true) && $this->hasRole(Role::SPORTS_MANAGER)) {
            return true;
        }
        foreach ($roles as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tells whether one of the roles may manage persons.
     *
     * @return bool True when allowed.
     */
    public function mayManagePersons(): bool
    {
        return array_filter($this->roles, static fn (Role $role): bool => $role->mayManagePersons()) !== [];
    }

    /**
     * Tells whether one of the roles may read the contact details of all persons (finance).
     *
     * @return bool True when allowed.
     */
    public function mayReadContacts(): bool
    {
        return array_filter($this->roles, static fn (Role $role): bool => $role->mayReadContacts()) !== [];
    }

    /**
     * Tells whether one of the roles may capture persons (admin, office and coach).
     *
     * @return bool True when allowed.
     */
    public function mayCapturePersons(): bool
    {
        return array_filter($this->roles, static fn (Role $role): bool => $role->mayCapturePersons()) !== [];
    }

    /**
     * Tells whether one of the roles manages the helper assignments (admin and helper coordinator;
     * everybody else is a plain user of the helper assignments, also the office).
     *
     * @return bool True when allowed.
     */
    public function mayManageHelpers(): bool
    {
        return array_filter($this->roles, static fn (Role $role): bool => $role->mayManageHelpers()) !== [];
    }

    /**
     * Tells whether one of the roles may see the AHV number.
     *
     * @return bool True when allowed.
     */
    public function maySeeAhvNumber(): bool
    {
        return array_filter($this->roles, static fn (Role $role): bool => $role->maySeeAhvNumber()) !== [];
    }

    /**
     * Tells whether the account may log in.
     *
     * @return bool True when active.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Activates or deactivates the account.
     *
     * @param bool $active The new state.
     */
    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    /**
     * Returns the object id of the linked Microsoft account.
     *
     * @return string|null The `oid`, or null when no Microsoft account is linked yet.
     */
    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    /**
     * Links a Microsoft account.
     *
     * @param string|null $externalId The `oid` of the account.
     */
    public function setExternalId(?string $externalId): void
    {
        $this->externalId = Validator::trimToNull($externalId);
    }

    /**
     * Returns the time of the last change of the credentials.
     *
     * @return int|null Milliseconds since 1970, or null when they never changed.
     */
    public function getCredentialsChangedAt(): ?int
    {
        return $this->credentialsChangedAt;
    }

    /**
     * Sets the time of the last change of the credentials.
     *
     * @param int|null $milliseconds Milliseconds since 1970.
     */
    public function setCredentialsChangedAt(?int $milliseconds): void
    {
        $this->credentialsChangedAt = $milliseconds;
    }

    /**
     * Remembers that the credentials (password, passkeys) changed just now.
     * Sessions that started before are no longer valid.
     *
     * @return int The time in milliseconds.
     */
    public function touchCredentials(): int
    {
        $this->credentialsChangedAt = (int) floor(microtime(true) * 1000);

        return $this->credentialsChangedAt;
    }

    /**
     * Tells whether the account is managed at Microsoft (Chilis-Konto): it has a
     * linked Microsoft account and no password or passkey of its own.
     *
     * @return bool True when a Microsoft account is linked.
     */
    public function isMicrosoftAccount(): bool
    {
        return $this->externalId !== null;
    }

    /**
     * Returns the account as data for the API (never the password hash).
     *
     * @return array<string, mixed> The data.
     */
    public function toArray(): array
    {
        return [
            'id'          => $this->getId(),
            'personId'    => $this->getPersonId(),
            'email'       => $this->getEmail(),
            'displayName' => $this->getDisplayName(),
            'roles'       => array_map(static fn (Role $role): string => $role->value, $this->roles),
            'roleLabels'  => array_map(static fn (Role $role): string => $role->label(), $this->roles),
            'roleLabel'   => implode(', ', array_map(static fn (Role $role): string => $role->label(), $this->roles)),
            'active'      => $this->isActive(),
        ];
    }
}
