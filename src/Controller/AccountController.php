<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\AuditLogDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Validation\ValidationException;

/**
 * Roles of the persons: `GET` and `PUT /api/persons/{id}/account`.
 *
 * Every natural person can have an account (a password or a Microsoft link); a
 * role is not needed for the basic access, and a person may have several roles.
 * Taking away the last role keeps the account. Admins see and change everything.
 * The Geschäftsstelle gives and takes the roles coach and helper coordinator only;
 * the other roles and the account itself (active, password, Microsoft link) stay
 * with the admins, so that it cannot take over an account or make itself admin.
 */
final class AccountController
{
    /** Roles the Geschäftsstelle may give and take. */
    private const OFFICE_ROLES = [Role::COACH, Role::SPORTS_MANAGER, Role::HELPER_COORDINATOR];

    /**
     * @param PersonDao $personDao Data access for persons.
     * @param UserDao   $userDao   Data access for accounts.
     * @param Session   $session   Session of the current request.
     * @param MembershipReader $reader Read service for memberships (the role coach needs a team).
     */
    public function __construct(
        private readonly PersonDao $personDao,
        private readonly UserDao $userDao,
        private readonly Session $session,
        private readonly MembershipReader $reader,
        private readonly ?AuditLogDao $auditLog = null,
    ) {
    }

    /**
     * Returns the account of a person.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The account (`roles` is empty when the person has none) and the available roles.
     *
     * @throws HttpException When the user is neither admin nor Geschäftsstelle or the person is unknown.
     */
    public function show(Request $request, array $parameters): Response
    {
        $actor    = $this->session->requireRole([Role::ADMIN, Role::OFFICE]);
        [, $user] = $this->load((string) $parameters['id']);

        return Response::ok($this->serialise($user, $actor->hasRole(Role::ADMIN)));
    }

    /**
     * Sets roles, active flag and password of a person.
     *
     * Body: `roles` (list of `admin`, `office` and `coach`; an empty list takes all roles away
     * but keeps password and Microsoft link, so the person keeps the basic access),
     * `active` (bool, default true), `password` (optional, empty keeps the password)
     * and `unlinkMicrosoft` (bool). The role `coach` needs a team assignment as coach
     * in the current season. The Geschäftsstelle sends `roles` only: it changes
     * `coach`, `sports_manager` and `helper_coordinator`, the other roles of the person are kept.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The saved account.
     *
     * @throws HttpException       When the user may not make this change or the person is unknown.
     * @throws ValidationException When a rule is violated.
     */
    public function update(Request $request, array $parameters): Response
    {
        $actor           = $this->session->requireRole([Role::ADMIN, Role::OFFICE]);
        $isAdmin         = $actor->hasRole(Role::ADMIN);
        [$person, $user] = $this->load((string) $parameters['id']);
        $body            = $request->getBody();
        $rolesBefore     = array_map(static fn (Role $role): string => $role->value, $user->getRoles());

        $wasActiveAdmin = $user->hasRole(Role::ADMIN) && $user->isActive();
        $activeAdmins   = $this->userDao->countActiveAdmins();
        $roles          = $body['roles'] ?? [];
        if (!is_array($roles)) {
            throw new ValidationException('roles', 'Bitte gültige Rollen wählen (admin, office oder coach)');
        }

        if (!$isAdmin) {
            $roles = $this->officeRoles($user, $roles, $body);
        }

        $hadCoach = $user->hasRole(Role::COACH);
        $user->setRoles($roles);
        if ($user->hasRole(Role::COACH) && !$hadCoach && !$this->reader->isCurrentCoach((string) $person->getId())) {
            throw new ValidationException(
                'roles',
                'Für die Rolle Coach braucht die Person mindestens eine Teamzuordnung als Coach'
            );
        }

        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        if ($password !== '') {
            $user->setPassword($password);
        }
        if (filter_var($body['unlinkMicrosoft'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $user->setExternalId(null);
        }
        if (!$isAdmin) {
            // Active flag and password are not touched.
            if ($user->hasAccount() && $person->getEmail() === null) {
                throw new ValidationException('roles', 'Für ein Konto ist eine E-Mail-Adresse bei der Person nötig');
            }
        } elseif ($user->hasAccount()) {
            if ($person->getEmail() === null) {
                throw new ValidationException('roles', 'Für ein Konto ist eine E-Mail-Adresse bei der Person nötig');
            }
            $user->setActive(!array_key_exists('active', $body) || filter_var($body['active'], FILTER_VALIDATE_BOOLEAN));
        } elseif (array_key_exists('active', $body)) {
            // A person that was invited but has no password yet can be blocked, too.
            $user->setActive(filter_var($body['active'], FILTER_VALIDATE_BOOLEAN));
        }

        $staysActiveAdmin = $user->hasRole(Role::ADMIN) && $user->isActive();
        if ($wasActiveAdmin && !$staysActiveAdmin && $activeAdmins <= 1) {
            throw new ValidationException('roles', 'Es muss mindestens ein aktiver Admin bleiben');
        }

        $this->userDao->save($user);

        // Role changes go to the audit log (who, when, which person, which role).
        $rolesAfter = array_map(static fn (Role $role): string => $role->value, $user->getRoles());
        $audit      = $this->auditLog ?? new AuditLogDao();
        foreach (array_diff($rolesAfter, $rolesBefore) as $role) {
            $audit->logRoleChange(true, (string) $person->getId(), $actor->getPersonId(), $role);
        }
        foreach (array_diff($rolesBefore, $rolesAfter) as $role) {
            $audit->logRoleChange(false, (string) $person->getId(), $actor->getPersonId(), $role);
        }

        return Response::ok($this->serialise($user, $isAdmin));
    }

    /**
     * Limits a change of the Geschäftsstelle to its roles.
     *
     * @param User                 $user  Account as stored.
     * @param array<mixed>         $roles Requested roles.
     * @param array<string, mixed> $body  Body of the request.
     *
     * @return array<int, mixed> The requested roles, plus the roles of the person it may not change.
     *
     * @throws HttpException When the request gives another role or changes the account.
     */
    private function officeRoles(User $user, array $roles, array $body): array
    {
        if (array_intersect_key($body, array_flip(['active', 'password', 'unlinkMicrosoft'])) !== []) {
            throw HttpException::forbidden('Das Konto ändern nur Admins');
        }
        $kept    = array_filter($user->getRoles(), static fn (Role $role): bool => !in_array($role, self::OFFICE_ROLES, true));
        $allowed = array_map(static fn (Role $role): string => $role->value, [...self::OFFICE_ROLES, ...$kept]);
        foreach ($roles as $role) {
            if (!is_string($role) || !in_array($role, $allowed, true)) {
                throw HttpException::forbidden('Du darfst nur die Rollen Coach, Sportchefin und Helferkoordinatorin vergeben');
            }
        }

        return [...array_values($roles), ...array_values($kept)];
    }

    /**
     * Loads a natural person and its account (without role when it has none).
     *
     * @param string $id Id of the person (UUID).
     *
     * @return array{0: NaturalPerson, 1: User} The person and its account.
     *
     * @throws HttpException       When the person does not exist.
     * @throws ValidationException When the person is no natural person.
     */
    private function load(string $id): array
    {
        $person = $this->personDao->find($id);
        if ($person === null) {
            throw HttpException::notFound('Person nicht gefunden');
        }
        if (!$person instanceof NaturalPerson) {
            throw new ValidationException('roles', 'Nur natürliche Personen können ein Konto haben');
        }

        return [$person, $this->userDao->findPerson($id) ?? User::forPerson($person)];
    }

    /**
     * Turns an account into the payload of the API (never the password hash).
     *
     * @param User $user    The account.
     * @param bool $isAdmin Whether an admin asks; the Geschäftsstelle is offered its roles only.
     *
     * @return array<string, mixed> The payload.
     */
    private function serialise(User $user, bool $isAdmin): array
    {
        $available = [];
        foreach ($isAdmin ? Role::cases() : self::OFFICE_ROLES as $case) {
            $available[] = ['value' => $case->value, 'label' => $case->label()];
        }

        return [
            'account' => [
                'roles'            => array_map(static fn (Role $role): string => $role->value, $user->getRoles()),
                'roleLabels'       => array_map(static fn (Role $role): string => $role->label(), $user->getRoles()),
                'active'           => $user->isActive(),
                'hasPassword'      => $user->getPasswordHash() !== null,
                'microsoftLinked'  => $user->getExternalId() !== null,
                'email'            => $user->getEmail(),
            ],
            'availableRoles'   => $available,
            'canManageAccount' => $isAdmin,
        ];
    }
}
