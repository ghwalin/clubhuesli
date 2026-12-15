<?php

declare(strict_types=1);

namespace Clubhuesli\Validation;

/**
 * Checks a password against a list of common passwords and simple patterns.
 *
 * The check is deliberately small (no external list): it catches the passwords that
 * attackers try first, such as well known phrases, a common word followed only by digits
 * or symbols, repeated characters and plain number or keyboard runs.
 */
final class CommonPasswords
{
    /** Passwords that are known and used too often (lower case, compared after lower-casing). */
    private const KNOWN = [
        '123456789012', '1234567890123', '12345678901234', '123456789abc', '0123456789012', '987654321098',
        'qwertzuiopasdf', 'qwertzuiopasdfghjkl', 'qwertyuiopasdf', 'qwertyuiopasdfghjkl', 'asdfghjklqwertz',
        'qwertzuiop123', 'qwertyuiop123', 'asdfghjkl123', 'zxcvbnm12345', 'abcdefghijkl', 'abcdefghijklmnop',
        'passwordpassword', 'passwortpasswort', 'passwort1234', 'password1234', 'password12345', 'passwort12345',
        'iloveyou1234', 'ichliebedich', 'ichliebedich1', 'ichliebedich123', 'willkommen123', 'willkommen1234',
        'welcome12345', 'welcome1234', 'changeme1234', 'administrator', 'administrator1', 'administrator123',
        'letmeinletmein', 'trustno1trustno1', 'monkey123456', 'dragon123456', 'football1234', 'fussball1234',
        'volleyball123', 'volleyball1234', 'clubhuesli123', 'clubhuesli1234', 'clubhuesli2024', 'clubhuesli2025',
        'clubhuesli2026', 'chilis123456', 'chilis1234567', 'geheimgeheim', 'geheim123456', 'geheimespasswort',
        'meinpasswort', 'meinpasswort1', 'meinpasswort123', 'mypassword123', 'mypassword1234', 'sommer123456',
        'winter123456', 'fruehling1234', 'herbst123456', 'schweiz123456', 'zuerich123456', 'bern12345678',
        'hallo1234567', 'hallo12345678', 'hallohallohallo', 'test12345678', 'testtesttest', 'testpasswort',
        'secret123456', 'supersecret123', 'superpasswort1', 'abc123456789', 'abcd12345678', 'aaaaaaaaaaaa',
        '111111111111', '000000000000', 'password!1234', 'passwort!1234', 'p@ssw0rd1234', 'passw0rd1234',
    ];

    /** Words that must not stand alone or be followed only by digits and symbols. */
    private const BASE_WORDS = [
        'password', 'passwort', 'geheim', 'willkommen', 'welcome', 'qwertz', 'qwerty', 'iloveyou', 'ichliebedich',
        'letmein', 'administrator', 'changeme', 'football', 'fussball', 'volleyball', 'clubhuesli', 'chilis',
        'hallo', 'sommer', 'winter', 'schweiz', 'monkey', 'dragon', 'abcdef', 'asdfgh', 'master', 'login',
    ];

    /**
     * Tells whether a password is too common to be accepted.
     *
     * @param string $password The clear-text password.
     *
     * @return bool True when the password is on the list or follows one of the simple patterns.
     */
    public static function isCommon(string $password): bool
    {
        $lower = mb_strtolower($password);
        if (in_array($lower, self::KNOWN, true)) {
            return true;
        }
        if (self::isRepetition($lower) || self::isRun($lower)) {
            return true;
        }
        foreach (self::BASE_WORDS as $word) {
            if (str_starts_with($lower, $word) && preg_match('/^[^\p{L}]*$/u', substr($lower, strlen($word))) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks for a single character or a short block repeated over the whole password.
     *
     * @param string $password The lower-case password.
     *
     * @return bool True for passwords such as «aaaaaaaaaaaa» or «abababababab».
     */
    private static function isRepetition(string $password): bool
    {
        $length = mb_strlen($password);
        for ($size = 1; $size <= 3 && $size * 2 <= $length; ++$size) {
            $block = mb_substr($password, 0, $size);
            if (mb_substr(str_repeat($block, intdiv($length, $size) + 1), 0, $length) === $password) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks for a plain run of numbers or letters (ascending or descending).
     *
     * @param string $password The lower-case password.
     *
     * @return bool True for passwords such as «123456789012» or «abcdefghijkl».
     */
    private static function isRun(string $password): bool
    {
        $bytes = array_values(unpack('C*', $password) ?: []);
        if (count($bytes) < 2) {
            return false;
        }
        $step = $bytes[1] - $bytes[0];
        if (abs($step) !== 1) {
            return false;
        }
        foreach ($bytes as $index => $byte) {
            if ($index > 0 && $byte - $bytes[$index - 1] !== $step) {
                return false;
            }
        }

        return true;
    }
}
