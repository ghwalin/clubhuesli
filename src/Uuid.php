<?php

declare(strict_types=1);

namespace Clubhuesli;

use InvalidArgumentException;

/**
 * UUID version 7 (RFC 9562) helpers.
 *
 * The application works with the canonical text form
 * (`018f4c7e-3b1a-7c2d-9e4f-0123456789ab`); the database stores the same value
 * as BINARY(16). UUIDv7 starts with a millisecond timestamp, so new keys are
 * ordered by creation time and keep the primary key index compact.
 */
final class Uuid
{
    /** Pattern of the canonical text form (any version, lower or upper case). */
    private const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * Generates a new UUIDv7.
     *
     * @return string The UUID in canonical text form (lower case).
     */
    public static function generate(): string
    {
        $milliseconds = (int) floor(microtime(true) * 1000);
        $bytes        = substr(pack('J', $milliseconds), 2) . random_bytes(10);

        // Version 7 in the high nibble of byte 6, variant 10xx in byte 8.
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x70);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return self::fromBinary($bytes);
    }

    /**
     * Tells whether a value is a UUID in canonical text form.
     *
     * @param mixed $value The value to check.
     *
     * @return bool True when the value is a UUID string.
     */
    public static function isValid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    /**
     * Converts the text form to the 16 bytes stored in the database.
     *
     * @param string $uuid The UUID in canonical text form.
     *
     * @return string The 16 raw bytes.
     *
     * @throws InvalidArgumentException When the value is not a UUID.
     */
    public static function toBinary(string $uuid): string
    {
        if (!self::isValid($uuid)) {
            throw new InvalidArgumentException('Ungültige UUID');
        }

        return (string) hex2bin(str_replace('-', '', $uuid));
    }

    /**
     * Converts the text form to 32 hex digits, for `UNHEX(:id)` in SQL. Binding
     * hex text instead of raw bytes keeps the statements independent of the
     * connection's character set.
     *
     * @param string $uuid The UUID in canonical text form.
     *
     * @return string The 32 hex digits in lower case.
     *
     * @throws InvalidArgumentException When the value is not a UUID.
     */
    public static function toHex(string $uuid): string
    {
        if (!self::isValid($uuid)) {
            throw new InvalidArgumentException('Ungültige UUID');
        }

        return strtolower(str_replace('-', '', $uuid));
    }

    /**
     * Converts the 16 bytes stored in the database to the text form.
     *
     * @param string $binary The 16 raw bytes.
     *
     * @return string The UUID in canonical text form (lower case).
     *
     * @throws InvalidArgumentException When the value is not 16 bytes long.
     */
    public static function fromBinary(string $binary): string
    {
        if (strlen($binary) !== 16) {
            throw new InvalidArgumentException('Ungültige binäre UUID');
        }

        return (string) preg_replace(
            '/^(.{8})(.{4})(.{4})(.{4})(.{12})$/',
            '$1-$2-$3-$4-$5',
            bin2hex($binary)
        );
    }
}
