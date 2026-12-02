<?php

declare(strict_types=1);

namespace Clubhuesli\Http;

use Clubhuesli\Dao\UserDao;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;

/**
 * Session handling of the login stub.
 *
 * Sprint 1 keeps the logged-in account in a PHP session cookie (SameSite=Lax).
 * The full authentication described in `Clubadmin.md` – OAuth 2.0 with the
 * Microsoft Identity Platform, passkeys and JWT with refresh tokens – replaces
 * this class in a later sprint.
 */
final class Session
{
    /** Key under which the account id is kept in the session. */
    private const USER_KEY = 'user_id';

    /** Key under which the login time (ms since 1970) is kept in the session. */
    private const AUTH_KEY = 'auth_time';

    /** @var User|null Account of the current request, loaded on demand. */
    private ?User $currentUser = null;

    /** @var int|null Time of the login of this session in milliseconds since 1970. */
    private ?int $authTime = null;

    /**
     * @param UserDao $userDao Data access for accounts.
     */
    public function __construct(private readonly UserDao $userDao)
    {
    }

    /**
     * Starts the session if it is not running yet.
     */
    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (PHP_SAPI === 'cli') {
            return;
        }
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            // Some servers pass HTTPS=off for plain HTTP, which must not set Secure.
            'secure'   => !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['', 'off'], true),
        ]);
        session_start();
    }

    /**
     * Remembers the account as logged in.
     *
     * @param User $user The account.
     */
    public function login(User $user): void
    {
        $this->start();
        $this->authTime = (int) floor(microtime(true) * 1000);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION[self::USER_KEY] = $user->getId();
            $_SESSION[self::AUTH_KEY] = $this->authTime;
        }
        $this->currentUser = $user;
    }

    /**
     * Keeps this session valid after the credentials of the account changed:
     * all older sessions of the account end, this one continues.
     *
     * @param User $user The account whose credentials were just changed (see {@see User::touchCredentials()}).
     */
    public function keepAfterCredentialChange(User $user): void
    {
        $this->authTime = $user->getCredentialsChangedAt() ?? (int) floor(microtime(true) * 1000);
        $this->start();
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::AUTH_KEY] = $this->authTime;
        }
        $this->currentUser = $user;
    }

    /**
     * Keeps a value in the session (e.g. the state of a sign-in attempt).
     *
     * @param string $key   Key.
     * @param mixed  $value Value.
     */
    public function put(string $key, mixed $value): void
    {
        $this->start();
        $_SESSION[$key] = $value;
    }

    /**
     * Returns a value of the session and removes it.
     *
     * @param string $key Key.
     *
     * @return mixed The value, or null when there is none.
     */
    public function pull(string $key): mixed
    {
        $this->start();
        $value = $_SESSION[$key] ?? null;
        unset($_SESSION[$key]);

        return $value;
    }

    /**
     * Ends the session.
     */
    public function logout(): void
    {
        $this->start();
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            session_destroy();
        }
        $this->currentUser = null;
        $this->authTime    = null;
    }

    /**
     * Returns the logged-in account.
     *
     * @return User|null The account, or null when nobody is logged in.
     */
    public function getCurrentUser(): ?User
    {
        $id = $this->currentUser?->getId();
        if ($id === null) {
            $this->start();
            $stored = $_SESSION[self::USER_KEY] ?? null;
            $id     = is_string($stored) ? $stored : null;
        }
        if ($id === null) {
            return null;
        }
        $authTime = $this->authTime ?? (is_int($_SESSION[self::AUTH_KEY] ?? null) ? $_SESSION[self::AUTH_KEY] : 0);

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
