<?php

declare(strict_types=1);

namespace Clubhuesli\Http;

use Clubhuesli\Config;

/**
 * The cookie that carries the refresh token: `HttpOnly`, `Secure` and `SameSite=Strict`, only sent to `/api/auth`.
 *
 * The path is relative to `auth.cookie_path` (the path of the application, `/` by default), so that the application also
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
        return rtrim((string) Config::get('auth.cookie_path', '/'), '/') . '/api/auth';
    }
}
