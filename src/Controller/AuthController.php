<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Auth\MicrosoftOAuth;
use Clubhuesli\Auth\WebAuthn;
use Clubhuesli\Config;
use Clubhuesli\Dao\AuditLogDao;
use Clubhuesli\Dao\PasskeyDao;
use Clubhuesli\Dao\RegistrationDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\User;
use Throwable;

/**
 * Login of the persons that have an account (every natural person can have one).
 *
 * Steps: Microsoft, or e-mail address (step 1), name when the address is shared
 * (step 2) and password (step 3). Passkeys follow in a later sprint.
 */
final class AuthController
{
    /**
     * @param UserDao $userDao Data access for accounts.
     * @param Session $session Session of the current request.
     */
    public function __construct(
        private readonly UserDao $userDao,
        private readonly Session $session,
        private readonly ?MicrosoftOAuth $microsoft = null,
        private readonly ?PasskeyDao $passkeyDao = null,
        private readonly ?WebAuthn $webAuthn = null,
        private readonly ?AuditLogDao $auditLog = null,
        private readonly ?RegistrationDao $registrations = null,
    ) {
    }

    /**
     * Writes a sign-in into the audit log (never a password or a token).
     *
     * @param string      $method   `password`, `passkey` or `microsoft`.
     * @param string      $result   `ok`, `wrong`, `locked` or `rejected`.
     * @param User|null   $user     The account, when known.
     * @param string|null $email    Entered address when no account matched.
     */
    private function audit(string $method, string $result, ?User $user, ?string $email = null): void
    {
        if ($result === 'ok' && $user !== null) {
            // A successful sign-in also keeps a self-registered helper from being anonymized after 24 months.
            try {
                ($this->registrations ?? new RegistrationDao())->touchActivity((string) $user->getPersonId());
            } catch (\Throwable $exception) {
                error_log('Aktivität nicht vermerkt: ' . $exception->getMessage());
            }
        }
        ($this->auditLog ?? new AuditLogDao())->logLogin(
            $method,
            $result,
            $user === null ? null : (string) $user->getPersonId(),
            $user === null ? $email : null,
            ($_SERVER['REMOTE_ADDR'] ?? null) === null ? null : (string) $_SERVER['REMOTE_ADDR']
        );
    }

    /** Key under which the challenge of a passkey sign-in is kept in the session. */
    private const PASSKEY_KEY = 'webauthn_login';

    /** Hash that is checked when no account matches, so that the response time does not reveal it. */
    private const DUMMY_HASH = '$2y$10$TkDgPCgtTo4PIrqCA6PIGewjdj53GvqBrdea3sCBmWMJBFzNkdxJq';

    /** Key under which the values of a Microsoft sign-in attempt are kept in the session. */
    private const ATTEMPT_KEY = 'oauth_microsoft';

    /**
     * Sends the browser to the Microsoft sign-in page: `GET /auth/microsoft/login`.
     *
     * @return Response A redirect to Microsoft, or back to the login page when Microsoft is not configured.
     */
    public function microsoftLogin(): Response
    {
        $oauth = $this->oauth();
        if (!$oauth->isConfigured()) {
            return $this->backToLogin('microsoft_not_configured');
        }
        $attempt = MicrosoftOAuth::newAttempt();
        $this->session->put(self::ATTEMPT_KEY, $attempt);

        return Response::redirect($oauth->authorizeUrl($attempt));
    }

    /**
     * Completes the Microsoft sign-in: `GET /auth/microsoft/callback`.
     *
     * The e-mail address of the verified ID token must belong to exactly one
     * active account; otherwise nobody is logged in.
     *
     * @param Request $request Request with `code` and `state` (or `error`).
     *
     * @return Response A redirect to the application.
     */
    public function microsoftCallback(Request $request): Response
    {
        $attempt = $this->session->pull(self::ATTEMPT_KEY);
        $state   = $request->getQueryParam('state', '');
        $code    = $request->getQueryParam('code', '');
        if ($request->getQueryParam('error') !== null) {
            return $this->backToLogin('microsoft_cancelled');
        }
        if (!is_array($attempt) || !is_string($attempt['state'] ?? null) || $state === '' || $code === ''
            || !hash_equals($attempt['state'], (string) $state)) {
            return $this->backToLogin('microsoft_failed');
        }

        try {
            $identity = $this->oauth()->identify((string) $code, $attempt);
        } catch (Throwable) {
            return $this->backToLogin('microsoft_failed');
        }

        $user = $this->findMicrosoftAccount($identity);
        if ($user === null) {
            $this->audit(Session::METHOD_MICROSOFT, 'wrong', null, is_string($identity['email'] ?? null) ? $identity['email'] : null);

            return $this->backToLogin('microsoft_unknown');
        }
        if (!$user->isActive()) {
            $this->audit(Session::METHOD_MICROSOFT, 'locked', $user);

            return $this->backToLogin('microsoft_inactive');
        }
        if ($identity['oid'] !== null && $user->getExternalId() === null) {
            $user->setExternalId($identity['oid']);
            $this->userDao->save($user);
        }

        $this->session->login($user, Session::METHOD_MICROSOFT);
        $this->audit(Session::METHOD_MICROSOFT, 'ok', $user);

        return Response::redirect($this->appUrl());
    }

    /**
     * Logs an account in: `POST /api/auth/login`.
     *
     * @param Request $request Request with `email`, `password` and, for an address shared by several accounts, `firstName` and `lastName`.
     *
     * @return Response The logged-in account.
     *
     * @throws HttpException When the credentials are wrong or the account is inactive.
     */
    public function login(Request $request): Response
    {
        $body      = $request->getBody();
        $email     = is_string($body['email'] ?? null) ? trim($body['email']) : '';
        $password  = is_string($body['password'] ?? null) ? $body['password'] : '';
        $firstName = is_string($body['firstName'] ?? null) ? trim($body['firstName']) : '';
        $lastName  = is_string($body['lastName'] ?? null) ? trim($body['lastName']) : '';

        if ($email === '' || $password === '') {
            throw HttpException::badRequest('Bitte E-Mail-Adresse und Passwort eingeben');
        }

        // The name is always needed, so that unique, shared and unknown addresses look the same.
        $accounts = $firstName !== '' && $lastName !== '' ? array_values(array_filter(
            $this->userDao->findByEmail($email),
            static fn (User $account): bool => $account->hasName($firstName, $lastName)
        )) : [];
        $user = count($accounts) === 1 ? $accounts[0] : null;

        // The same message and the same effort for an unknown account, an ambiguous
        // address and a wrong password, so that no information about existing
        // accounts leaks.
        if ($user === null) {
            password_verify($password, self::DUMMY_HASH);
            $this->audit(Session::METHOD_PASSWORD, 'wrong', null, $email);
            throw HttpException::unauthorized('E-Mail-Adresse oder Passwort ist falsch');
        }
        $now = time();
        if ($user->isLocked($now)) {
            $this->audit(Session::METHOD_PASSWORD, 'locked', $user);
            throw $this->lockedException($user, $now);
        }
        if (!$user->verifyPassword($password)) {
            $user->registerFailedLogin($now);
            $this->userDao->save($user);
            if ($user->isLocked($now)) {
                $this->audit(Session::METHOD_PASSWORD, 'locked', $user);
                throw $this->lockedException($user, $now);
            }
            $this->audit(Session::METHOD_PASSWORD, 'wrong', $user);
            throw HttpException::unauthorized('E-Mail-Adresse oder Passwort ist falsch');
        }
        if (!$user->isActive()) {
            $this->audit(Session::METHOD_PASSWORD, 'locked', $user);
            throw HttpException::forbidden('Dieses Konto ist deaktiviert');
        }
        $hasPasskey = ($this->passkeyDao ?? new PasskeyDao())->findByPerson((string) $user->getId()) !== [];
        if (!$user->mayLogInWithPassword($hasPasskey, $now)) {
            $this->audit(Session::METHOD_PASSWORD, 'rejected', $user);
            throw HttpException::forbidden(
                'Für deine Rolle ist die Anmeldung mit Passkey oder Chilis-Konto nötig. Mit dem Passwort kannst du dich nicht anmelden.'
            );
        }
        $user->registerSuccessfulLogin();
        $this->userDao->save($user);

        $this->session->login($user);
        $this->audit(Session::METHOD_PASSWORD, 'ok', $user);

        return Response::ok(['user' => $user->toArray()]);
    }

    /**
     * Tells the login form which step comes next: `POST /api/auth/identify`.
     *
     * Step 1 of the login asks for the e-mail address. The password login always asks for the name
     * next, whether the address is unique, shared or unknown, so that guessing addresses reveals
     * nothing. The answer is only a hint for the form: `login` checks everything again.
     *
     * @param Request $request Request with `email`.
     *
     * @return Response `{"next": "name"}`.
     *
     * @throws HttpException When the e-mail address is missing.
     */
    public function identify(Request $request): Response
    {
        $body  = $request->getBody();
        $email = is_string($body['email'] ?? null) ? trim($body['email']) : '';
        if ($email === '') {
            throw HttpException::badRequest('Bitte E-Mail-Adresse eingeben');
        }

        return Response::ok(['next' => 'name']);
    }

    /**
     * Starts a sign-in with a passkey: `POST /api/auth/passkey/options`.
     *
     * The device offers its passkeys for this site; no e-mail address is needed.
     *
     * @return Response The options for `navigator.credentials.get()`.
     */
    public function passkeyOptions(): Response
    {
        $challenge = WebAuthn::newChallenge();
        $this->session->put(self::PASSKEY_KEY, ['challenge' => $challenge, 'until' => time() + 300]);

        return Response::ok(['options' => $this->relyingParty()->requestOptions($challenge)]);
    }

    /**
     * Completes the sign-in with a passkey: `POST /api/auth/passkey/verify`.
     *
     * @param Request $request Request with `credential` (the answer of the device).
     *
     * @return Response The logged-in account.
     *
     * @throws HttpException When the passkey is unknown or invalid or the account is inactive.
     */
    public function passkeyLogin(Request $request): Response
    {
        $pending    = $this->session->pull(self::PASSKEY_KEY);
        $credential = $request->getBody()['credential'] ?? null;
        $failure    = HttpException::unauthorized('Die Anmeldung mit dem Passkey ist fehlgeschlagen');
        if (!is_array($pending) || ($pending['until'] ?? 0) < time() || !is_array($credential)) {
            throw $failure;
        }

        try {
            $passkey = ($this->passkeyDao ?? new PasskeyDao())->findByCredentialId(WebAuthn::credentialId($credential));
            if ($passkey === null) {
                throw $failure;
            }
            $handle = WebAuthn::userHandle($credential);
            if ($handle !== null && $handle !== $passkey['personId']) {
                throw $failure;
            }
            $signCount = $this->relyingParty()->verifyAssertion(
                $credential,
                (string) $pending['challenge'],
                (string) $passkey['publicKey'],
                (int) $passkey['signCount']
            );
        } catch (\RuntimeException) {
            throw $failure;
        }

        $user = $this->userDao->find((string) $passkey['personId']);
        if ($user === null) {
            throw $failure;
        }
        if (!$user->isActive()) {
            $this->audit(Session::METHOD_PASSKEY, 'locked', $user);
            throw HttpException::forbidden('Dieses Konto ist deaktiviert');
        }
        ($this->passkeyDao ?? new PasskeyDao())->markUsed((string) $passkey['id'], $signCount);
        $this->session->login($user, Session::METHOD_PASSKEY);
        $this->audit(Session::METHOD_PASSKEY, 'ok', $user);

        return Response::ok(['user' => $user->toArray()]);
    }

    /**
     * Builds the error for a locked password login.
     *
     * @param User $user The account.
     * @param int  $now  The current time in seconds since 1970.
     *
     * @return HttpException The error with the waiting time.
     */
    private function lockedException(User $user, int $now): HttpException
    {
        $minutes = max(1, (int) ceil((($user->getLockedUntil() ?? $now) - $now) / 60));

        return HttpException::tooManyRequests(
            "Zu viele Fehlversuche. Die Anmeldung mit Passwort ist für etwa {$minutes} Minuten gesperrt."
            . ' Passkey und Chilis-Konto funktionieren weiterhin.'
        );
    }

    /**
     * Returns the WebAuthn relying party of this request.
     *
     * @return WebAuthn The relying party.
     */
    private function relyingParty(): WebAuthn
    {
        $config = Config::get('webauthn', []);

        return $this->webAuthn ?? WebAuthn::fromEnvironment($_SERVER, is_array($config) ? $config : []);
    }

    /**
     * Logs the current account out: `POST /api/auth/logout`.
     *
     * @return Response An empty response.
     */
    public function logout(): Response
    {
        $this->session->logout();

        return Response::noContent();
    }

    /**
     * Returns the logged-in account: `GET /api/auth/me`.
     *
     * @return Response The account.
     *
     * @throws HttpException When nobody is logged in.
     */
    public function me(): Response
    {
        return Response::ok(['user' => $this->session->requireUser()->toArray()]);
    }

    /**
     * Finds the account of a Microsoft identity.
     *
     * The linked object id (`oid`) is the stable key. Before the first login the
     * e-mail address is used, but only when exactly one account has it and no other
     * Microsoft account is linked to that account yet.
     *
     * @param array{email: string|null, oid: string|null, name: string|null} $identity The verified identity.
     *
     * @return User|null The account, or null when the identity cannot be assigned.
     */
    private function findMicrosoftAccount(array $identity): ?User
    {
        if ($identity['oid'] !== null) {
            $linked = $this->userDao->findByExternalId($identity['oid']);
            if ($linked !== null) {
                return $linked;
            }
        }
        if ($identity['email'] === null) {
            return null;
        }
        $accounts = $this->userDao->findByEmail($identity['email']);
        if (count($accounts) !== 1) {
            return null;
        }

        return $accounts[0]->getExternalId() === null ? $accounts[0] : null;
    }

    /**
     * Returns the Microsoft client of the configuration.
     *
     * @return MicrosoftOAuth The client.
     */
    private function oauth(): MicrosoftOAuth
    {
        $config = Config::get('oauth.microsoft', []);

        return $this->microsoft ?? new MicrosoftOAuth(is_array($config) ? $config : []);
    }

    /**
     * Redirects to the login page, which shows the message for the code.
     *
     * @param string $code Reason, e.g. `microsoft_unknown`.
     *
     * @return Response The redirect.
     */
    private function backToLogin(string $code): Response
    {
        return Response::redirect($this->appUrl() . '?login_error=' . rawurlencode($code) . '#/login');
    }

    /**
     * Returns the address of the application, derived from the registered redirect address.
     *
     * @return string The address with a trailing slash.
     */
    private function appUrl(): string
    {
        $redirect = (string) Config::get('oauth.microsoft.redirect_uri', '');
        $base     = preg_replace('#auth/microsoft/callback/?$#', '', $redirect);

        return $base === null || $base === '' ? '/' : $base;
    }
}
