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
 * Taking away the last role keeps the account. Only admins may see and change
 * roles, the Geschäftsstelle may not.
 */
final class AccountController
{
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
     * @throws HttpException When the user is no admin or the person is unknown or no natural person.
     */
    public function show(Request $request, array $parameters): Response
    {
        $this->session->requireRole([Role::ADMIN]);
        [, $user] = $this->load((string) $parameters['id']);

        return Response::ok($this->serialise($user));
    }

    /**
     * Sets roles, active flag and password of a person.
     *
     * Body: `roles` (list of `admin`, `office` and `coach`; an empty list takes all roles away
     * but keeps password and Microsoft link, so the person keeps the basic access),
     * `active` (bool, default true), `password` (optional, empty keeps the password)
     * and `unlinkMicrosoft` (bool). The role `coach` needs a team assignment as coach
     * in the current season.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The saved account.
     *
     * @throws HttpException       When the user is no admin or the person is unknown.
     * @throws ValidationException When a rule is violated.
     */
    public function update(Request $request, array $parameters): Response
    {
        $actor = $this->session->requireRole([Role::ADMIN]);
        [$person, $user] = $this->load((string) $parameters['id']);
        $body            = $request->getBody();
        $rolesBefore     = array_map(static fn (Role $role): string => $role->value, $user->getRoles());

        $wasActiveAdmin = $user->hasRole(Role::ADMIN) && $user->isActive();
        $activeAdmins   = $this->userDao->countActiveAdmins();
        $roles          = $body['roles'] ?? [];
        if (!is_array($roles)) {
            throw new ValidationException('roles', 'Bitte gültige Rollen wählen (admin, office oder coach)');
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
        if ($user->hasAccount()) {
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

        return Response::ok($this->serialise($user));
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
     * @param User $user The account.
     *
     * @return array<string, mixed> The payload.
     */
    private function serialise(User $user): array
    {
        $available = [];
        foreach (Role::cases() as $case) {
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
            'availableRoles' => $available,
        ];
    }
}
