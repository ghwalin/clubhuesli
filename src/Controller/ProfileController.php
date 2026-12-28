<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Auth\MicrosoftOAuth;
use Clubhuesli\Auth\WebAuthn;
use Clubhuesli\Dao\AuthChallengeDao;
use Clubhuesli\Dao\PasskeyDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\AbstractPerson;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Model\User;
use Clubhuesli\Service\ConfirmationToken;
use Clubhuesli\Service\CredentialNotifier;
use Clubhuesli\Service\GuardianshipService;
use Clubhuesli\Service\SensitiveData;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Validation\ValidationException;
use RuntimeException;

/**
 * The own profile of the logged-in person: `/api/me/...`.
 *
 * There is no person id in any path: the endpoints always work with the person
 * of the session. Persons that sign in with the Chilis-Konto (Microsoft) manage
 * their credentials at Microsoft, so they cannot change password or passkeys here.
 *
 * Every logged-in person, with or without a role, edits its own personal data
 * (name, address, phone) and reads its group memberships of the current season.
 */
final class ProfileController
{
    /**
     * @param UserDao    $userDao    Data access for accounts.
     * @param PasskeyDao $passkeyDao Data access for passkeys.
     * @param Session    $session    Session of the current request.
     * @param WebAuthn   $webAuthn   WebAuthn relying party.
     * @param PersonDao  $personDao  Data access for persons (the personal data is the record the office maintains).
     * @param MembershipReader $reader Read service for the memberships of the person.
     * @param CredentialNotifier|null $notifier Tells the person by mail about changes of its ways to log in.
     * @param AuthChallengeDao|null   $challenges Challenges of the passkey registration (single use).
     */
    public function __construct(
        private readonly UserDao $userDao,
        private readonly PasskeyDao $passkeyDao,
        private readonly Session $session,
        private readonly WebAuthn $webAuthn,
        private readonly PersonDao $personDao,
        private readonly MembershipReader $reader,
        private readonly ?CredentialNotifier $notifier = null,
        private readonly ?AuthChallengeDao $challenges = null,
        private readonly ?GuardianshipService $guardianship = null,
        private readonly ?SensitiveData $sensitiveData = null,
    ) {
    }

    /**
     * Returns the profile: `GET /api/me/profile`.
     *
     * @return Response The profile.
     *
     * @throws HttpException When nobody is logged in.
     */
    public function show(): Response
    {
        return Response::ok($this->profile($this->session->requireUser()));
    }

    /**
     * Changes the own personal data: `PUT /api/me/profile`.
     *
     * Body: `currentPassword` (or a login with passkey or Microsoft that is at most five minutes old, for
     * persons without a password) and any of `firstName`, `lastName`, `birthDate` (`YYYY-MM-DD`), `contactEmail`, `phone`, `address`,
     * `zip`, `city` and `country`; keys that are missing stay as they are.
     * Birth date, person number, AHV and J+S number, photo consent and note are not part of it. The e-mail
     * address of the login has its own endpoint. The record is the one the office maintains.
     *
     * @param Request $request The request.
     *
     * @return Response The profile.
     *
     * @throws HttpException       When nobody is logged in or the person is unknown.
     * @throws ValidationException When the confirmation is missing or wrong, a value is invalid or the new name clashes
     *                             with another account that shares the e-mail address.
     */
    public function updatePersonalData(Request $request): Response
    {
        $user = $this->session->requireUser();
        $this->assertConfirmed($user, $request->getBody()['currentPassword'] ?? null);
        $person = $this->personDao->find((string) $user->getId());
        if (!$person instanceof NaturalPerson) {
            throw HttpException::notFound('Person nicht gefunden');
        }

        $changed = $this->applyPersonalData($person, $request->getBody(), true);
        $this->userDao->assertNameFree($user, (string) $person->getFirstName(), (string) $person->getLastName());
        $this->personDao->save($person);

        $user->setFirstName($person->getFirstName());
        $user->setLastName($person->getLastName());
        $this->userDao->save($user);

        if ($changed !== []) {
            $this->notifier?->notify($user, CredentialNotifier::PERSONAL_DATA_CHANGED, implode(', ', $changed));
        }

        return Response::ok($this->profile($user));
    }

    /**
     * Starts the confirmation with a passkey: `POST /api/me/confirm/options`.
     *
     * @return Response The options for `navigator.credentials.get()`.
     */
    public function confirmOptions(): Response
    {
        $user      = $this->session->requireUser();
        $challenge = ($this->challenges ?? new AuthChallengeDao())->issue(
            AuthChallengeDao::PURPOSE_CONFIRM,
            (string) $user->getId(),
            isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null
        );

        return Response::ok(['options' => $this->webAuthn->requestOptions($challenge)]);
    }

    /**
     * Shows the sensitive data of the person or of a minor child after a confirmation: `POST /api/me/sensitive`.
     *
     * @param Request $request Request with `currentPassword` or `credential` (passkey), unless the login with passkey or
     *                         Microsoft is at most five minutes old; `childId` for a child.
     *
     * @return Response `values` and the `token` to save them within five minutes.
     *
     * @throws HttpException       When the person may not act for the child or has no such data.
     * @throws ValidationException When the confirmation is missing or wrong.
     */
    public function revealSensitive(Request $request): Response
    {
        $user   = $this->session->requireUser();
        $body   = $request->getBody();
        $person = $this->teamMember($user, $body['childId'] ?? null);
        if (is_array($body['credential'] ?? null)) {
            $this->assertPasskey($user, $body['credential']);
        } elseif (!$this->session->hasFreshStrongLogin()) {
            $this->assertConfirmed($user, $body['currentPassword'] ?? null);
        }

        return Response::ok([
            'values' => SensitiveData::values($person),
            'token'  => ConfirmationToken::issue((string) $user->getId(), (string) $person->getId(), $user->getCredentialsChangedAt()),
        ]);
    }

    /**
     * Changes the sensitive data of the person or of a minor child: `PUT /api/me/sensitive`.
     *
     * @param Request $request Request with the `token` of {@see self::revealSensitive()}, `childId` for a child, and any
     *                         of `ahvNumber`, `sex`, `nationality` and `motherTongue`.
     *
     * @return Response The values, masked.
     *
     * @throws HttpException       When the person may not act for the child or has no such data.
     * @throws ValidationException When the confirmation ran out or a value is invalid.
     */
    public function updateSensitive(Request $request): Response
    {
        $user   = $this->session->requireUser();
        $body   = $request->getBody();
        $person = $this->teamMember($user, $body['childId'] ?? null);
        $token  = is_string($body['token'] ?? null) ? $body['token'] : '';
        if (!ConfirmationToken::isValid($token, (string) $user->getId(), (string) $person->getId(), $user->getCredentialsChangedAt())) {
            throw new ValidationException('token', 'Die Bestätigung ist abgelaufen, bitte erneut bestätigen');
        }

        $before = SensitiveData::values($person);
        $set    = [
            'ahvNumber'    => $person->setAhvNumber(...),
            'sex'          => $person->setSex(...),
            'nationality'  => $person->setNationality(...),
            'motherTongue' => $person->setMotherTongue(...),
        ];
        foreach ($set as $key => $setter) {
            if (array_key_exists($key, $body)) {
                $setter(is_string($body[$key]) ? $body[$key] : null);
            }
        }
        $this->personDao->save($person);
        $this->sensitiveData?->record($before, $person, $user);

        return Response::ok(['sensitive' => SensitiveData::masked($person)]);
    }

    /**
     * Returns the profile of a minor child: `GET /api/me/children/{id}/profile`.
     *
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response Name, personal data and the masked sensitive data.
     *
     * @throws HttpException When the person may not act for the child.
     */
    public function childProfile(array $parameters): Response
    {
        $child = $this->child($this->session->requireUser(), $parameters['id']);

        return Response::ok(['profile' => $this->describeChild($child)]);
    }

    /**
     * Changes the personal data of a minor child: `PUT /api/me/children/{id}/profile`. Like
     * {@see self::updatePersonalData()}, confirmed by the guardian; the telephone number is optional.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The profile of the child.
     *
     * @throws HttpException       When the person may not act for the child.
     * @throws ValidationException When the confirmation is missing or wrong or a value is invalid.
     */
    public function updateChildProfile(Request $request, array $parameters): Response
    {
        $user  = $this->session->requireUser();
        $child = $this->child($user, $parameters['id']);
        $this->assertConfirmed($user, $request->getBody()['currentPassword'] ?? null);

        $account = $this->userDao->findPerson((string) $child->getId());
        $changed = $this->applyPersonalData($child, $request->getBody(), false);
        if ($account !== null) {
            $this->userDao->assertNameFree($account, (string) $child->getFirstName(), (string) $child->getLastName());
        }
        $this->personDao->save($child);
        if ($changed !== []) {
            $this->notifier?->notify($account ?? User::forPerson($child), CredentialNotifier::PERSONAL_DATA_CHANGED, implode(', ', $changed), null, $user->getDisplayName());
        }

        return Response::ok(['profile' => $this->describeChild($child)]);
    }

    /**
     * Returns the own group and team memberships of the current season, read-only:
     * `GET /api/me/memberships`. Changing them is up to the office.
     *
     * @return Response `memberships` (direct) and `derived` (via child groups).
     *
     * @throws HttpException When nobody is logged in.
     */
    public function memberships(): Response
    {
        $user = $this->session->requireUser();

        return Response::ok($this->reader->currentGroupsOf((string) $user->getId()));
    }

    /**
     * Changes the e-mail address: `PUT /api/me/email`.
     *
     * @param Request $request Request with `email` and `currentPassword`.
     *
     * @return Response The profile.
     *
     * @throws HttpException       When nobody is logged in or the account is managed at Microsoft.
     * @throws ValidationException When the password is wrong or the address is not valid or taken.
     */
    public function changeEmail(Request $request): Response
    {
        $user = $this->requireOwnCredentials();
        $this->assertConfirmed($user, $request->getBody()['currentPassword'] ?? null);

        $email = $request->getBody()['email'] ?? null;
        if (!is_string($email) || trim($email) === '') {
            throw new ValidationException('email', 'Bitte E-Mail-Adresse eingeben');
        }
        $candidate = clone $user;
        $candidate->setEmail($email); // validates and normalises
        $former = $user->getEmail();
        $this->userDao->changeEmail($user, (string) $candidate->getEmail());
        if ($former !== null && strtolower($former) !== strtolower((string) $candidate->getEmail())) {
            $this->notifier?->notify($user, CredentialNotifier::EMAIL_CHANGED, CredentialNotifier::mask((string) $candidate->getEmail()), $former);
        }

        return Response::ok($this->profile($user));
    }

    /**
     * Changes the password: `PUT /api/me/password`.
     *
     * The other sessions of the person end; the current one continues. A person without a password (only a
     * passkey) confirms with a login by passkey that is at most five minutes old instead of `currentPassword`.
     *
     * @param Request $request Request with `currentPassword`, `newPassword` and `newPasswordRepeat`.
     *
     * @return Response The profile.
     *
     * @throws HttpException       When nobody is logged in or the account is managed at Microsoft.
     * @throws ValidationException When a rule is violated.
     */
    public function changePassword(Request $request): Response
    {
        $user = $this->requireOwnCredentials();
        $body = $request->getBody();
        $this->assertConfirmed($user, $body['currentPassword'] ?? null);

        $new = is_string($body['newPassword'] ?? null) ? $body['newPassword'] : '';
        if ($new !== ($body['newPasswordRepeat'] ?? null)) {
            throw new ValidationException('newPasswordRepeat', 'Die Passwörter stimmen nicht überein');
        }
        if ($user->verifyPassword($new)) {
            throw new ValidationException('newPassword', 'Das neue Passwort muss sich vom aktuellen unterscheiden');
        }
        try {
            $user->setPassword($new);
        } catch (ValidationException $exception) {
            throw new ValidationException('newPassword', $exception->getMessage());
        }
        $user->touchCredentials();
        $this->userDao->save($user);
        $this->session->keepAfterCredentialChange($user);
        $this->notifier?->notify($user, CredentialNotifier::PASSWORD_CHANGED);

        return Response::ok($this->profile($user));
    }

    /**
     * Starts the registration of a passkey: `POST /api/me/passkeys/options`.
     *
     * Like every change of the ways to log in it needs a confirmation: the current password, or a fresh login with
     * passkey or Microsoft for a person without a password.
     *
     * @param Request $request Request with `currentPassword`.
     *
     * @return Response The options for `navigator.credentials.create()`.
     *
     * @throws HttpException       When nobody is logged in or the account is managed at Microsoft.
     * @throws ValidationException When the confirmation is missing or wrong.
     */
    public function passkeyOptions(Request $request): Response
    {
        $user      = $this->requireOwnCredentials();
        $this->assertConfirmed($user, $request->getBody()['currentPassword'] ?? null);
        $challenge = ($this->challenges ?? new AuthChallengeDao())->issue(
            AuthChallengeDao::PURPOSE_REGISTER,
            (string) $user->getId(),
            isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null
        );

        $excluded = array_map(
            static fn (array $passkey): string => MicrosoftOAuth::base64Url((string) $passkey['credentialId']),
            $this->passkeyDao->findByPerson((string) $user->getId())
        );

        return Response::ok(['options' => $this->webAuthn->creationOptions(
            $challenge,
            (string) $user->getId(),
            (string) $user->getEmail(),
            $user->getDisplayName(),
            $excluded
        )]);
    }

    /**
     * Stores a new passkey: `POST /api/me/passkeys`.
     *
     * @param Request $request Request with `credential` (the answer of the device), an optional `label` and the
     *                         confirmation `currentPassword` (see {@see self::passkeyOptions()}).
     *
     * @return Response The profile.
     *
     * @throws HttpException       When nobody is logged in or the account is managed at Microsoft.
     * @throws ValidationException When the answer of the device is not valid.
     */
    public function addPasskey(Request $request): Response
    {
        $user      = $this->requireOwnCredentials();
        $this->assertConfirmed($user, $request->getBody()['currentPassword'] ?? null);
        $body      = $request->getBody();
        $credential = is_array($body['credential'] ?? null) ? $body['credential'] : [];
        // The challenge is valid once, for this account only; it is deleted here, whatever the answer is.
        $challenge = WebAuthn::challengeOf($credential);
        if ($challenge === null || !($this->challenges ?? new AuthChallengeDao())->consume($challenge, AuthChallengeDao::PURPOSE_REGISTER, (string) $user->getId())) {
            throw new ValidationException('credential', 'Die Anfrage ist abgelaufen, bitte erneut versuchen');
        }

        $label = isset($body['label']) && is_string($body['label']) ? trim($body['label']) : '';
        if (mb_strlen($label) > 50) {
            throw new ValidationException('label', 'Die Bezeichnung darf höchstens 50 Zeichen lang sein');
        }

        try {
            $verified = $this->webAuthn->verifyRegistration($credential, $challenge);
        } catch (RuntimeException) {
            throw new ValidationException('credential', 'Der Passkey konnte nicht geprüft werden');
        }
        if ($this->passkeyDao->findByCredentialId($verified['credentialId']) !== null) {
            throw new ValidationException('credential', 'Dieser Passkey ist bereits registriert');
        }
        $this->passkeyDao->add((string) $user->getId(), $verified['credentialId'], $verified['publicKey'], $verified['signCount'], $label === '' ? null : $label);
        $this->notifier?->notify($user, CredentialNotifier::PASSKEY_ADDED, $label);

        return Response::created($this->profile($user));
    }

    /**
     * Removes a passkey: `DELETE /api/me/passkeys/{id}`.
     *
     * @param Request               $request    Request with the confirmation `currentPassword`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The profile.
     *
     * @throws HttpException       When nobody is logged in or the passkey is not one of the person.
     * @throws ValidationException When the confirmation is missing or wrong, or it is the last way to log in.
     */
    public function removePasskey(Request $request, array $parameters): Response
    {
        $user      = $this->requireOwnCredentials();
        $this->assertConfirmed($user, $request->getBody()['currentPassword'] ?? null);
        $passkeys  = $this->passkeyDao->findByPerson((string) $user->getId());
        $remaining = ($user->getPasswordHash() !== null ? 1 : 0) + count($passkeys) - 1;
        $owned     = array_filter($passkeys, static fn (array $passkey): bool => $passkey['id'] === strtolower((string) $parameters['id']));
        if ($owned === []) {
            throw HttpException::notFound('Passkey nicht gefunden');
        }
        if ($remaining < 1) {
            throw new ValidationException('passkey', 'Die letzte Anmeldemethode kann nicht entfernt werden');
        }
        $this->passkeyDao->delete((string) $parameters['id'], (string) $user->getId());
        $this->notifier?->notify($user, CredentialNotifier::PASSKEY_REMOVED, (string) (array_values($owned)[0]['label'] ?? ''));

        return Response::ok($this->profile($user));
    }

    /**
     * Takes over the personal data a person or its guardian may change, and validates the result.
     *
     * @param NaturalPerson        $person        The person; changed, but not stored.
     * @param array<string, mixed> $body          The payload; keys that are missing stay as they are.
     * @param bool                 $phoneRequired Whether the telephone number is mandatory.
     *
     * @return array<int, string> Names of what changed.
     *
     * @throws ValidationException When a value is missing or invalid.
     */
    private function applyPersonalData(NaturalPerson $person, array $body, bool $phoneRequired): array
    {
        $before = $person->toArray() + ['firstName' => $person->getFirstName(), 'lastName' => $person->getLastName()];
        $set    = [
            'firstName'       => $person->setFirstName(...),
            'lastName'        => $person->setLastName(...),
            'birthDate'       => $person->setBirthDate(...),
            'contactEmail'    => $person->setContactEmail(...),
            'phone'           => $person->setPhone(...),
            'address'         => $person->setAddress(...),
            'zip'             => $person->setZip(...),
            'city'            => $person->setCity(...),
            'country'         => $person->setCountry(...),
        ];
        $blank = [];
        $mandatory = ['firstName' => 'Vorname', 'lastName' => 'Nachname', 'birthDate' => 'Geburtsdatum'] + ($phoneRequired ? ['phone' => 'Telefonnummer'] : []);
        foreach ($mandatory as $key => $label) {
            if (array_key_exists($key, $body) && trim(is_string($body[$key]) ? $body[$key] : '') === '') {
                $blank[] = ['field' => $key, 'message' => 'Bitte ' . $label . ' erfassen'];
            }
        }
        if ($blank !== []) {
            throw ValidationException::fromErrors($blank);
        }
        foreach ($set as $key => $setter) {
            if (!array_key_exists($key, $body)) {
                continue;
            }
            if ($body[$key] !== null && !is_string($body[$key])) {
                throw new ValidationException($key, 'Ungültiger Wert');
            }
            $setter($body[$key]);
        }

        $required = [
            'firstName' => ['Bitte Vorname erfassen', $person->getFirstName()],
            'lastName'  => ['Bitte Nachname erfassen', $person->getLastName()],
            'birthDate' => ['Bitte Geburtsdatum erfassen', $person->getBirthDate()],
            'phone'     => ['Bitte Telefonnummer erfassen', $person->getPhone()],
        ];
        $errors   = [];
        foreach ($required as $key => [$message, $value]) {
            if (isset($mandatory[$key]) && ($value === null || $value === '')) {
                $errors[] = ['field' => $key, 'message' => $message];
            }
        }
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }

        $person->assertValid();

        $after   = $person->toArray() + ['firstName' => $person->getFirstName(), 'lastName' => $person->getLastName()];
        $labels  = [
            'firstName' => 'Vorname', 'lastName' => 'Nachname', 'birthDate' => 'Geburtsdatum', 'contactEmail' => 'Kontakt-E-Mail', 'phone' => 'Telefon',
            'address' => 'Adresse', 'zip' => 'Adresse', 'city' => 'Adresse', 'country' => 'Adresse',
        ];
        $changed = [];
        foreach ($labels as $key => $label) {
            if (array_key_exists($key, $body) && ($before[$key] ?? null) !== ($after[$key] ?? null)) {
                $changed[$label] = true;
            }
        }

        return array_keys($changed);
    }

    /**
     * Confirms with a passkey of the account.
     *
     * @param array<string, mixed> $credential Answer of the device.
     *
     * @throws ValidationException When it is not valid.
     */
    private function assertPasskey(User $user, array $credential): void
    {
        $failure   = new ValidationException('credential', 'Die Bestätigung mit dem Passkey ist fehlgeschlagen');
        $challenge = WebAuthn::challengeOf($credential);
        if ($challenge === null || !($this->challenges ?? new AuthChallengeDao())->consume($challenge, AuthChallengeDao::PURPOSE_CONFIRM, (string) $user->getId())) {
            throw $failure;
        }
        try {
            $passkey = $this->passkeyDao->findByCredentialId(WebAuthn::credentialId($credential));
            if ($passkey === null || strtolower((string) $passkey['personId']) !== strtolower((string) $user->getId())) {
                throw $failure;
            }
            $signCount = $this->webAuthn->verifyAssertion($credential, $challenge, (string) $passkey['publicKey'], (int) $passkey['signCount']);
        } catch (RuntimeException) {
            throw $failure;
        }
        $this->passkeyDao->markUsed((string) $passkey['id'], $signCount);
    }

    /**
     * @return NaturalPerson The minor child of the logged-in person.
     *
     * @throws HttpException When it is none.
     */
    private function child(User $user, mixed $childId): NaturalPerson
    {
        if (!is_string($childId) || $this->guardianship?->mayActFor((string) $user->getId(), $childId) !== true) {
            throw HttpException::forbidden();
        }
        if (!$this->guardianship->mayMaintain((string) $user->getId(), $childId)) {
            throw HttpException::forbidden('Die Geschäftsstelle hat diese Verknüpfung noch nicht bestätigt. Bis dahin kannst du dein Kind an- und abmelden, das Profil aber nicht sehen.');
        }
        $child = $this->personDao->find(strtolower($childId));

        return $child instanceof NaturalPerson ? $child : throw HttpException::forbidden();
    }

    /**
     * @return TeamMember The logged-in person, or its minor child.
     *
     * @throws HttpException When the person may not act for the child or the data does not exist.
     */
    private function teamMember(User $user, mixed $childId): TeamMember
    {
        $person = $childId === null || $childId === '' ? $this->personDao->find((string) $user->getId()) : $this->child($user, $childId);

        return $person instanceof TeamMember ? $person : throw HttpException::notFound('Für diese Person gibt es keine solchen Daten');
    }

    /**
     * @return array<string, mixed> What a guardian sees of the child.
     */
    private function describeChild(NaturalPerson $child): array
    {
        return [
            'id'          => $child->getId(),
            'displayName' => $child->getDisplayName(),
            'firstName'   => $child->getFirstName(),
            'lastName'    => $child->getLastName(),
            'personal'    => $this->personal($child),
            'sensitive'   => $child instanceof TeamMember ? SensitiveData::masked($child) : null,
        ];
    }

    /**
     * Returns the logged-in account and refuses accounts managed at Microsoft.
     *
     * @return User The account.
     *
     * @throws HttpException When nobody is logged in or a Microsoft account is linked.
     */
    private function requireOwnCredentials(): User
    {
        $user = $this->session->requireUser();
        if ($user->isMicrosoftAccount()) {
            throw HttpException::forbidden('Deine Zugangsdaten werden bei Microsoft verwaltet');
        }

        return $user;
    }

    /**
     * Confirms a sensitive change: with the current password, or, for a person without a password, with a login
     * by passkey or Microsoft that is at most five minutes old.
     *
     * A wrong password counts as a failed login: the third one in a row locks the password (confirmation and login)
     * for 5 minutes, then twice as long each time, at most 24 hours. While it is locked nothing is checked. A
     * correct password resets the counter.
     *
     * @param User  $user     The account.
     * @param mixed $password The password sent by the client.
     *
     * @throws ValidationException When the password is wrong or there is no fresh login.
     * @throws HttpException       When the password is locked after failed attempts (429).
     */
    private function assertConfirmed(User $user, mixed $password): void
    {
        if ($user->getPasswordHash() === null) {
            if (!$this->session->hasFreshStrongLogin()) {
                throw new ValidationException(
                    'currentPassword',
                    'Bitte melde dich erneut mit Passkey oder Microsoft an, um diese Änderung zu bestätigen'
                );
            }

            return;
        }
        $now = time();
        if ($user->isLocked($now)) {
            throw $this->lockedException($user, $now);
        }
        if (!is_string($password) || $password === '') {
            throw new ValidationException('currentPassword', 'Das aktuelle Passwort ist falsch'); // nothing was tried
        }
        if (!$user->verifyPassword($password)) {
            // A wrong password counts like a failed login: the same counter, the same locks.
            $user->registerFailedLogin($now);
            $this->userDao->save($user);
            if ($user->isLocked($now)) {
                throw $this->lockedException($user, $now);
            }

            throw new ValidationException('currentPassword', 'Das aktuelle Passwort ist falsch');
        }
        if ($user->getFailedAttempts() > 0 || $user->getLockoutLevel() > 0) {
            $user->registerSuccessfulLogin();
            $this->userDao->save($user);
        }
    }

    /**
     * Builds the error for a locked password.
     *
     * @param User $user The locked account.
     * @param int  $now  The current time in seconds since 1970.
     *
     * @return HttpException The error (429) with the waiting time.
     */
    private function lockedException(User $user, int $now): HttpException
    {
        $minutes = max(1, (int) ceil((($user->getLockedUntil() ?? $now) - $now) / 60));

        return HttpException::tooManyRequests(
            "Zu viele Fehlversuche. Die Bestätigung mit Passwort ist für etwa {$minutes} Minuten gesperrt."
        );
    }

    /**
     * Builds the profile for the API (never the password hash).
     *
     * @param User $user The account.
     *
     * @return array<string, mixed> The profile.
     */
    private function profile(User $user): array
    {
        $passkeys = array_map(static fn (array $passkey): array => [
            'id'         => $passkey['id'],
            'label'      => $passkey['label'],
            'createdAt'  => $passkey['createdAt'],
            'lastUsedAt' => $passkey['lastUsedAt'],
        ], $this->passkeyDao->findByPerson((string) $user->getId()));

        $person = $this->personDao->find((string) $user->getId());

        return ['profile' => [
            'personal'        => $person instanceof AbstractPerson ? $this->personal($person) : null,
            'firstName'       => $user->getFirstName(),
            'lastName'        => $user->getLastName(),
            'displayName'     => $user->getDisplayName(),
            'email'           => $user->getEmail(),
            'roles'           => array_map(static fn (Role $role): string => $role->value, $user->getRoles()),
            'roleLabels'      => array_map(static fn (Role $role): string => $role->label(), $user->getRoles()),
            'hasPassword'     => $user->getPasswordHash() !== null,
            'microsoftLinked' => $user->isMicrosoftAccount(),
            'passkeys'        => $passkeys,
            'freshLogin'      => $this->session->hasFreshStrongLogin(),
            'passkeyRequiredUntil' => $this->passkeyRequiredUntil($user, $passkeys),
            'details'         => $person instanceof AbstractPerson ? $this->details($person) : null,
            'sensitive'       => $person instanceof TeamMember ? SensitiveData::masked($person) : null,
        ]];
    }

    /**
     * Tells until when an admin or office account without passkey and Microsoft link may still use the password.
     *
     * @param User                             $user     The account.
     * @param array<int, array<string, mixed>> $passkeys The passkeys of the account.
     *
     * @return string|null The end of the period (ISO 8601, UTC), or null when nothing is demanded or missing.
     */
    private function passkeyRequiredUntil(User $user, array $passkeys): ?string
    {
        $end = $user->getPasswordGraceEnd();
        if ($end === null || $passkeys !== [] || $user->isMicrosoftAccount()) {
            return null;
        }

        return gmdate('Y-m-d\TH:i:s\Z', $end);
    }

    /**
     * Returns the personal data a person edits itself.
     *
     * @param AbstractPerson $person The person.
     *
     * @return array<string, string|null> The data.
     */
    private function personal(AbstractPerson $person): array
    {
        $data = $person->toArray();

        return array_intersect_key(
            $data,
            array_flip(['birthDate', 'contactEmail', 'phone', 'address', 'zip', 'city', 'country'])
        );
    }

    /**
     * Returns the data the person sees but cannot change: the office maintains it. The AHV number and the
     * internal note are never part of it.
     *
     * @param AbstractPerson $person The person.
     *
     * @return array<string, mixed> Person number, J+S number, licence number and photo consent (where they exist).
     */
    private function details(AbstractPerson $person): array
    {
        return array_intersect_key(
            $person->toArray(),
            array_flip(['personNumber', 'jsNumber', 'licenseNumber', 'photoConsent'])
        );
    }
}
