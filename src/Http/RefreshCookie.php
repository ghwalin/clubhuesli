<?php

declare(strict_types=1);

namespace Clubhuesli\Http;

use Clubhuesli\Config;

/**
 * The cookie that carries the refresh token: `HttpOnly`, `Secure` and `SameSite=Strict`, only sent to `/api/auth`.
 *
 * The path is relative to `auth.cookie_path` (the path of the application; derived from the script path when not configured), so that the application also
 * works in a sub-directory.
 */
final class RefreshCookie
{
    /** Name of the cookie. */
    public const NAME = 'refresh_token';

    /**
     * Returns the response with the cookie that holds a refresh token.
     *
     * @param Response $response The response.
     * @param string   $token    The refresh token (clear text).
     *
     * @return Response The response with the cookie, valid as long as the token.
     */
    public static function set(Response $response, string $token): Response
    {
        return $response->withCookie(self::NAME, $token, time() + \Clubhuesli\Service\RefreshTokenService::LIFETIME_SECONDS, self::path(), 'Strict');
    }

    /**
     * Returns the response with the cookie deleted.
     *
     * @param Response $response The response.
     *
     * @return Response The response that deletes the cookie.
     */
    public static function clear(Response $response): Response
    {
        return $response->withCookie(self::NAME, '', 1, self::path(), 'Strict');
    }

    /**
     * Returns the path of the cookie.
     *
     * @return string `<cookie_path>/api/auth`.
     */
    public static function path(): string
    {
        return self::basePath() . '/api/auth';
    }

    /**
     * Returns the path of the application without trailing slash (empty for the root).
     *
     * `auth.cookie_path` when configured, otherwise derived from the script path (`/clubhuesli/public/api/index.php`
     * gives `/clubhuesli/public`). When the web server rewrites to `public/` and the browser uses the address without
     * it (`/clubhuesli/api/…`), the path without `public/` is returned: the browser only sends a cookie back to the
     * address it uses.
     *
     * @return string The path.
     */
    public static function basePath(): string
    {
        $base = Config::get('auth.cookie_path');
        if (!is_string($base)) {
            $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
            $base   = str_ends_with($script, '/api/index.php') ? substr($script, 0, -strlen('/api/index.php')) : '/';
            if (str_ends_with($base, '/public')) {
                $root = substr($base, 0, -strlen('/public'));
                $uri  = (string) ($_SERVER['REQUEST_URI'] ?? '');
                if (str_starts_with($uri, $root . '/') && !str_starts_with($uri, $base . '/')) {
                    $base = $root;
                }
            }
        }

        return rtrim($base, '/');
    }
}
