<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Config;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\User;
use Clubhuesli\Service\InvitationService;
use Clubhuesli\Validation\ValidationException;

/**
 * The invitation link of a new person: the person sets its own password with it.
 *
 * Who may capture persons (admin, Geschäftsstelle and coach) creates and sees the
 * link; a coach only for persons it captured itself. Redeeming the link needs no login.
 */
final class InvitationController
{
    /**
     * @param PersonDao         $personDao   Data access for persons.
     * @param UserDao           $userDao     Data access for accounts.
     * @param InvitationService $invitations Issues and checks the links.
     * @param Session           $session     Session of the current request.
     */
    public function __construct(
        private readonly PersonDao $personDao,
        private readonly UserDao $userDao,
        private readonly InvitationService $invitations,
        private readonly Session $session,
    ) {
    }

    /**
     * Creates a new invitation link for a person: `POST /api/persons/{id}/invitation`.
     *
     * Earlier links of the person become invalid. The link is returned in clear text
     * this once; later requests only show the status.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The invitation with `link`, `validUntil` and `createdAt`.
     *
     * @throws HttpException       When nobody is logged in, the role does not fit or the person is unknown.
     * @throws ValidationException When the person is no natural person.
     */
    public function create(Request $request, array $parameters): Response
    {
        $user   = $this->requireInviter();
        $person = $this->loadInvitable((string) $parameters['id'], $user);

        return Response::created(['invitation' => $this->issueFor($person, $user)]);
    }

    /**
     * Creates the invitation of a person that was just captured.
     *
     * @param NaturalPerson $person The new person.
     * @param User          $user   The account that captured it.
     *
     * @return array<string, mixed> The invitation with the link in clear text.
     */
    public function issueFor(NaturalPerson $person, User $user): array
    {
        $personId = (string) $person->getId();
        $issued   = $this->invitations->issue($personId, $user->getId());
        $this->log('Einladung erzeugt', $user, $personId);

        return [
            'status'     => InvitationService::VALID,
            'link'       => self::link($issued['token']),
            'validUntil' => InvitationService::format($issued['validUntil']),
        ];
    }

    /**
     * Returns the invitation status shown in the person list: `active` (the person has a password or a Microsoft
     * link), `open` (valid link), `expired` (link expired, no account yet) or null (never invited).
     *
     * @param string $personId Id of the person (UUID).
     *
     * @return string|null The status.
     */
    public function listStatus(string $personId): ?string
    {
        $account = $this->userDao->find($personId);
        if ($account !== null && ($account->getPasswordHash() !== null || $account->getExternalId() !== null)) {
            return 'active';
        }

        return match ($this->invitations->statusOf($personId)['status']) {
            InvitationService::VALID   => 'open',
            InvitationService::EXPIRED => 'expired',
            default                    => null,
        };
    }

    /**
     * Shows the status of the invitation of a person, never the link: `GET /api/persons/{id}/invitation`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The status (`none`, `valid`, `expired` or `used`) and the times.
     *
     * @throws HttpException       When nobody is logged in, the role does not fit or the person is unknown.
     * @throws ValidationException When the person is no natural person.
     */
    public function show(Request $request, array $parameters): Response
    {
        $user   = $this->requireInviter();
        $person = $this->loadInvitable((string) $parameters['id'], $user);

        return Response::ok(['invitation' => $this->invitations->statusOf((string) $person->getId())]);
    }

    /**
     * Checks a token before the form is shown: `POST /api/auth/invitation/check`.
     *
     * The answer says only whether the token can be used; it never reveals who the
     * invitation is for.
     *
     * @param Request $request Request with `token`.
     *
     * @return Response `{"status": "valid"|"expired"|"used"|"invalid"}`.
     */
    public function check(Request $request): Response
    {
        $status = $this->invitations->inspect($this->tokenOf($request))['status'];

        return Response::ok(['status' => $status]);
    }

    /**
     * Sets the password over an invitation link and logs the person in: `POST /api/auth/invitation/complete`.
     *
     * Body: `token`, `password`, `passwordRepeat` and, for a person without e-mail address,
     * `email` (an account without address cannot log in). The link is used up on success.
     *
     * @param Request $request The request.
     *
     * @return Response The logged-in account.
     *
     * @throws HttpException       When the link is unknown, expired or used, or the account is blocked.
     * @throws ValidationException When the password or the e-mail address is not valid.
     */
    public function complete(Request $request): Response
    {
        $body   = $request->getBody();
        $token  = $this->tokenOf($request);
        $check  = $this->invitations->inspect($token);
        $person = $check['personId'] === null ? null : $this->personDao->find($check['personId']);

        if ($check['status'] === InvitationService::USED) {
            throw new HttpException(410, 'Dieser Einladungslink wurde bereits verwendet. Bitte melden Sie sich an.');
        }
        if ($check['status'] === InvitationService::EXPIRED) {
            throw new HttpException(410, 'Dieser Einladungslink ist abgelaufen. Bitte fordern Sie einen neuen Link an.');
        }
        if ($check['status'] !== InvitationService::VALID || !$person instanceof NaturalPerson) {
            throw new HttpException(404, 'Dieser Einladungslink ist ungültig.');
        }

        $account = $this->userDao->findPerson((string) $person->getId()) ?? User::forPerson($person);
        if (!$account->isActive()) {
            throw HttpException::forbidden('Das Konto ist gesperrt. Bitte wenden Sie sich an die Geschäftsstelle.');
        }

        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        if ($password !== ($body['passwordRepeat'] ?? null)) {
            throw new ValidationException('passwordRepeat', 'Die Passwörter stimmen nicht überein');
        }
        $account->setPassword($password); // minimum length

        $email = $this->emailFor($person, $body);

        if (!$this->invitations->consume((string) $check['id'])) {
            throw new HttpException(410, 'Dieser Einladungslink wurde bereits verwendet. Bitte melden Sie sich an.');
        }
        try {
            if ($email !== null) {
                $this->userDao->changeEmail($account, $email);
            }
            $account->touchCredentials();
            $this->userDao->save($account);
        } catch (\Throwable $exception) {
            $this->invitations->release((string) $check['id']);
            throw $exception;
        }
        $this->log('Einladung eingelöst', $account, (string) $person->getId());
        $this->session->login($account);

        return Response::ok(['user' => $account->toArray()]);
    }

    /**
     * Returns the e-mail address to set when the person has none.
     *
     * @param NaturalPerson        $person The invited person.
     * @param array<string, mixed> $body   Payload of the request.
     *
     * @return string|null The address to store, or null when the person already has one.
     *
     * @throws ValidationException When the person has no address and none was entered.
     */
    private function emailFor(NaturalPerson $person, array $body): ?string
    {
        if ($person->getEmail() !== null) {
            return null;
        }
        $email = $body['email'] ?? null;
        if (!is_string($email) || trim($email) === '') {
            throw new ValidationException('email', 'Bitte E-Mail-Adresse eingeben');
        }
        $probe = new User();
        $probe->setEmail($email); // validates

        return $probe->getEmail();
    }

    /**
     * Reads the token of a request.
     *
     * @param Request $request The request.
     *
     * @return string The token, empty when there is none.
     */
    private function tokenOf(Request $request): string
    {
        $token = $request->getBody()['token'] ?? '';

        return is_string($token) ? trim($token) : '';
    }

    /**
     * Checks that the logged-in account may capture persons.
     *
     * @return User The account.
     *
     * @throws HttpException When nobody is logged in (401) or the role does not fit (403).
     */
    private function requireInviter(): User
    {
        $user = $this->session->requireUser();
        if (!$user->mayCapturePersons()) {
            throw HttpException::forbidden();
        }

        return $user;
    }

    /**
     * Loads a natural person that the account may invite: admin and Geschäftsstelle
     * any person, a coach only persons it captured itself.
     *
     * @param string $id   Id of the person (UUID).
     * @param User   $user The account.
     *
     * @return NaturalPerson The person.
     *
     * @throws HttpException       When the person is unknown or the coach did not capture it.
     * @throws ValidationException When the person is no natural person.
     */
    private function loadInvitable(string $id, User $user): NaturalPerson
    {
        $person = $this->personDao->find($id);
        if ($person === null) {
            throw HttpException::notFound('Person nicht gefunden');
        }
        if (!$user->mayManagePersons() && !$this->invitations->wasIssuedBy($id, (string) $user->getId())) {
            throw HttpException::forbidden();
        }
        if (!$person instanceof NaturalPerson) {
            throw new ValidationException('id', 'Nur natürliche Personen können eingeladen werden');
        }

        return $person;
    }

    /**
     * Builds the link for a token: relative to the application, or absolute when `app.url` is configured.
     *
     * @param string $token The token.
     *
     * @return string The link.
     */
    private static function link(string $token): string
    {
        $base = rtrim((string) Config::get('app.url', ''), '/');

        return ($base === '' ? '' : $base . '/') . '?einladung=' . $token;
    }

    /**
     * Writes a line to the error log (who, when, for whom; never the token).
     *
     * @param string $event    What happened.
     * @param User   $actor    The account that acted.
     * @param string $personId Id of the person concerned.
     */
    private function log(string $event, User $actor, string $personId): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        error_log(sprintf('%s: von %s für %s', $event, $actor->getId(), $personId));
    }
}
