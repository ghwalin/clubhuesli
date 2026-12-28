<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Config;

/**
 * Proof that a person confirmed its identity a moment ago, so that it does not have to do it again to save what it
 * was just shown. Valid for five minutes, for one account and one person, and only until the credentials change.
 */
final class ConfirmationToken
{
    public const LIFETIME_SECONDS = 300;

    public static function issue(string $userId, string $subjectId, ?int $credentialsChangedAt, ?int $now = null): string
    {
        $expires = ($now ?? time()) + self::LIFETIME_SECONDS;

        return $expires . '.' . self::sign($userId, $subjectId, $credentialsChangedAt, $expires);
    }

    public static function isValid(string $token, string $userId, string $subjectId, ?int $credentialsChangedAt, ?int $now = null): bool
    {
        [$expires, $signature] = array_pad(explode('.', $token, 2), 2, '');

        return ctype_digit($expires) && (int) $expires >= ($now ?? time())
            && hash_equals(self::sign($userId, $subjectId, $credentialsChangedAt, (int) $expires), $signature);
    }

    private static function sign(string $userId, string $subjectId, ?int $credentialsChangedAt, int $expires): string
    {
        $key = hash_hmac('sha256', 'clubhuesli-confirmation', (string) Config::get('jwt.secret', ''), true);

        return hash_hmac('sha256', strtolower("{$userId}|{$subjectId}|") . (int) $credentialsChangedAt . "|{$expires}", $key);
    }
}
