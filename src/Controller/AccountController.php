<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Validation\ValidationException;

/**
 * Roles of the persons: `GET` and `PUT /api/persons/{id}/account`.
 *
 * Every natural person can have an account; at least one role makes it one,
 * and a person may have several roles. Only
 * admins may see and change roles, the Geschäftsstelle may not.
 */
final class AccountController
{
    /**
     * @param PersonDao $personDao Data access for persons.
     * @param UserDao   $userDao   Data access for accounts.
     * @param Session   $session   Session of the current request.
     */
    public function __construct(
        private readonly PersonDao $personDao,
        private readonly UserDao $userDao,
        private readonly Session $session,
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
     * Sets roles, active flag and password of a person, or removes the account.
     *
     * Body: `roles` (list of `admin` and `office`; an empty list removes the account),
     * `active` (bool, default true), `password` (optional, empty keeps the password)
     * and `unlinkMicrosoft` (bool).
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
        $this->session->requireRole([Role::ADMIN]);
        [$person, $user] = $this->load((string) $parameters['id']);
        $body            = $request->getBody();

        $wasActiveAdmin = $user->hasRole(Role::ADMIN) && $user->isActive();
        $activeAdmins   = $this->userDao->countActiveAdmins();
        $roles          = $body['roles'] ?? [];
        if (!is_array($roles)) {
            throw new ValidationException('roles', 'Bitte gültige Rollen wählen (admin oder office)');
        }

        $user->setRoles($roles);
        if (!$user->hasAccount()) {
            $user->removeAccount();
        } else {
            if ($person->getEmail() === null) {
                throw new ValidationException('roles', 'Für ein Konto ist eine E-Mail-Adresse bei der Person nötig');
            }
            $user->setActive(!array_key_exists('active', $body) || filter_var($body['active'], FILTER_VALIDATE_BOOLEAN));

            $password = is_string($body['password'] ?? null) ? $body['password'] : '';
            if ($password !== '') {
                $user->setPassword($password);
            }
            if (filter_var($body['unlinkMicrosoft'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $user->setExternalId(null);
            }
        }

        $staysActiveAdmin = $user->hasRole(Role::ADMIN) && $user->isActive();
        if ($wasActiveAdmin && !$staysActiveAdmin && $activeAdmins <= 1) {
            throw new ValidationException('roles', 'Es muss mindestens ein aktiver Admin bleiben');
        }

        $this->userDao->save($user);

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

        return [$person, $this->userDao->find($id) ?? User::forPerson($person)];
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
