<?php

declare(strict_types=1);

namespace Clubhuesli\Http;

use Clubhuesli\Dao\UserDao;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;

/**
 * The identity of the current request, without any server-side session.
 *
 * Every request carries its own proof: the access token (JWT) in the header `Authorization: Bearer`. A sign-in during a
 * request is only remembered for that request; the kernel then hands out the tokens ({@see Session::takeLogin()}).
 * The account is read from the database again on every request, so that a deactivated account or changed credentials
 * end the sign-in immediately.
 */
final class Session
{
    /** Login with the password. */
    public const METHOD_PASSWORD = 'password';

    /** Login with a passkey (counts as a fresh, strong login for sensitive changes). */
    public const METHOD_PASSKEY = 'passkey';

    /** Login with the Chilis-Konto at Microsoft (counts as a fresh, strong login). */
    public const METHOD_MICROSOFT = 'microsoft';

    /** Seconds a login with passkey or Microsoft stays «fresh» (replaces the current password). */
    public const FRESH_SECONDS = 300;

    /** @var string|null Way of the sign-in. */
    private ?string $loginMethod = null;

    /** @var int|null Time of the sign-in in seconds since 1970. */
    private ?int $loginAt = null;

    /** @var User|null Account of the current request, loaded on demand. */
    private ?User $currentUser = null;

    /** @var int|null Time of the sign-in in milliseconds since 1970. */
    private ?int $authTime = null;

    /** Seconds an access token is valid. */
    public const ACCESS_TOKEN_SECONDS = 600;

    /** @var array{user: User, method: string, loginAt: int, authMs: int, renewed: bool}|null Sign-in that still needs tokens. */
    private ?array $pendingLogin = null;

    private ?string $bearerUserId = null;

    private bool $bearerRejected = false;

    private ?Jwt $jwt;

    /**
     * @param UserDao  $userDao Data access for accounts.
     * @param Jwt|null $jwt     Service for access tokens; defaults to the one configured in `jwt.secret` (none if unset).
     */
    public function __construct(private readonly UserDao $userDao, ?Jwt $jwt = null)
    {
        $this->jwt = $jwt ?? Jwt::fromConfig();
    }

    /**
     * Takes the identity from the access token of the request (header `Authorization: Bearer`).
     *
     * A token that is invalid or expired makes the request anonymous.
     * Without a token the request is anonymous.
     *
     * @param string|null $token The bearer token of the request.
     */
    public function authenticateBearer(?string $token): void
    {
        $this->bearerUserId   = null;
        $this->bearerRejected = false;
        if ($token === null) {
            return;
        }
        $claims = $this->jwt?->decode($token);
        if ($claims === null || !is_string($claims['sub'] ?? null) || !is_int($claims['atm'] ?? null)) {
            $this->bearerRejected = true;
            $this->currentUser    = null;

            return;
        }
        $this->bearerUserId = $claims['sub'];
        $this->authTime     = $claims['atm'];
        $this->loginMethod  = is_string($claims['method'] ?? null) ? $claims['method'] : null;
        $this->loginAt      = is_int($claims['login_at'] ?? null) ? $claims['login_at'] : null;
        $this->currentUser  = null;
    }

    /**
     * Issues an access token for the current login.
     *
     * @return string|null The token, or null when nobody is logged in or no JWT secret is configured.
     */
    public function accessToken(): ?string
    {
        if ($this->currentUser === null || $this->authTime === null) {
            return null;
        }

        return $this->accessTokenFor($this->currentUser, $this->loginMethod ?? self::METHOD_PASSWORD, $this->loginAt ?? time(), $this->authTime);
    }

    /**
     * Issues an access token for a sign-in (also for a renewal with a refresh token).
     *
     * @param User   $user    The account.
     * @param string $method  `password`, `passkey` or `microsoft`.
     * @param int    $loginAt Unix time of the sign-in.
     * @param int    $authMs  Milliseconds of the sign-in.
     *
     * @return string|null The token, or null when no JWT secret is configured.
     */
    public function accessTokenFor(User $user, string $method, int $loginAt, int $authMs): ?string
    {
        if ($this->jwt === null || $user->getId() === null) {
            return null;
        }
        $now = time();

        return $this->jwt->encode([
            'sub'      => $user->getId(),
            'iat'      => $now,
            'exp'      => $now + self::ACCESS_TOKEN_SECONDS,
            'atm'      => $authMs,
            'method'   => $method,
            'login_at' => $loginAt,
        ]);
    }

    /**
     * Returns the sign-in that happened during this request, once; the kernel then issues the tokens.
     *
     * @return array{user: User, method: string, loginAt: int, authMs: int, renewed: bool}|null The sign-in, or null.
     */
    public function takeLogin(): ?array
    {
        $login              = $this->pendingLogin;
        $this->pendingLogin = null;

        return $login;
    }

    /**
     * Remembers the account as logged in.
     *
     * @param User     $user   The account.
     * @param string   $method Way of the login (`METHOD_PASSWORD`, `METHOD_PASSKEY` or `METHOD_MICROSOFT`).
     * @param int|null $at     Time of the login in seconds since 1970; defaults to now (a parameter for tests).
     */
    public function login(User $user, string $method = self::METHOD_PASSWORD, ?int $at = null): void
    {
        $this->authTime    = (int) floor(microtime(true) * 1000);
        $this->loginMethod = $method;
        $this->loginAt     = $at ?? time();
        $this->bearerRejected = false;
        $this->currentUser  = $user;
        $this->pendingLogin = ['user' => $user, 'method' => $method, 'loginAt' => $this->loginAt, 'authMs' => $this->authTime, 'renewed' => false];
    }

    /**
     * Tells whether the person logged in just now with a passkey or Microsoft. Such a login replaces the
     * current password for sensitive changes, for persons that have no password.
     *
     * @param int $maxAgeSeconds Longest time since the login; defaults to {@see Session::FRESH_SECONDS}.
     *
     * @return bool True for a login with passkey or Microsoft that is not older than that.
     */
    public function hasFreshStrongLogin(int $maxAgeSeconds = self::FRESH_SECONDS): bool
    {
        return in_array($this->loginMethod, [self::METHOD_PASSKEY, self::METHOD_MICROSOFT], true)
            && $this->loginAt !== null && time() - $this->loginAt <= $maxAgeSeconds;
    }

    /**
     * Keeps this sign-in valid after the credentials of the account changed:
     * the other devices are signed out, this one gets new tokens.
     *
     * @param User $user The account whose credentials were just changed (see {@see User::touchCredentials()}).
     */
    public function keepAfterCredentialChange(User $user): void
    {
        $this->authTime = $user->getCredentialsChangedAt() ?? (int) floor(microtime(true) * 1000);
        $this->currentUser  = $user;
        // The other devices are signed out, this one gets new tokens.
        $this->pendingLogin = [
            'user'    => $user,
            'method'  => $this->loginMethod ?? self::METHOD_PASSWORD,
            'loginAt' => $this->loginAt ?? time(),
            'authMs'  => $this->authTime,
            'renewed' => true,
        ];
    }

    /**
     * Ends the sign-in of this request.
     */
    public function logout(): void
    {
        $this->currentUser    = null;
        $this->bearerUserId   = null;
        $this->pendingLogin   = null;
        $this->authTime       = null;
        $this->loginMethod    = null;
        $this->loginAt        = null;
        $this->bearerRejected = true;
    }

    /**
     * Returns the logged-in account.
     *
     * @return User|null The account, or null when nobody is logged in.
     */
    public function getCurrentUser(): ?User
    {
        if ($this->bearerRejected) {
            return null;
        }
        $id = $this->currentUser?->getId() ?? $this->bearerUserId;
        if ($id === null) {
            return null;
        }
        $authTime = $this->authTime ?? 0;

        // The account is read again: a deactivated account or changed credentials end the session.
        $user = $this->userDao->find($id);
        if ($user === null || !$user->isActive()) {
            $this->currentUser = null;

            return null;
        }
        $changed = $user->getCredentialsChangedAt();
        if ($changed !== null && $changed > $authTime) {
            $this->currentUser = null;

            return null;
        }
        $this->currentUser = $user;

        return $user;
    }

    /**
     * Returns the logged-in account or fails.
     *
     * @return User The account.
     *
     * @throws HttpException When nobody is logged in.
     */
    public function requireUser(): User
    {
        $user = $this->getCurrentUser();
        if ($user === null) {
            throw HttpException::unauthorized();
        }

        return $user;
    }

    /**
     * Returns the logged-in account and checks its role.
     *
     * @param array<int, Role> $roles Roles that are allowed.
     *
     * @return User The account.
     *
     * @throws HttpException When nobody is logged in or the role does not match.
     */
    public function requireRole(array $roles): User
    {
        $user = $this->requireUser();
        if (!$user->hasAnyRole($roles)) {
            throw HttpException::forbidden();
        }

        return $user;
    }
}
