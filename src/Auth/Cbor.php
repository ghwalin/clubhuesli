<?php

declare(strict_types=1);

namespace Clubhuesli\Auth;

use RuntimeException;

/**
 * Minimal CBOR decoder (RFC 8949) for the data of WebAuthn: unsigned and negative
 * integers, byte and text strings, arrays, maps, tags and the simple values.
 */
final class Cbor
{
    /**
     * Decodes the first CBOR item of a byte string.
     *
     * @param string $data   The bytes.
     * @param int    $offset Position where the item starts; set to the position after it.
     *
     * @return mixed The item: int, string, array (lists and maps), bool or null.
     *
     * @throws RuntimeException When the data is truncated or uses an unsupported feature.
     */
    public static function decode(string $data, int &$offset = 0): mixed
    {
        $initial = self::byte($data, $offset);
        $major   = $initial >> 5;
        $info    = $initial & 0x1f;

        if ($major === 7) {
            return match ($info) {
                20      => false,
                21      => true,
                22, 23  => null,
                default => throw new RuntimeException('Nicht unterstützter CBOR-Wert'),
            };
        }

        $length = self::length($data, $offset, $info);

        return match ($major) {
            0       => $length,
            1       => -1 - $length,
            2       => self::slice($data, $offset, $length),
            3       => self::slice($data, $offset, $length),
            4       => self::decodeList($data, $offset, $length),
            5       => self::decodeMap($data, $offset, $length),
            6       => self::decode($data, $offset),
            default => throw new RuntimeException('Nicht unterstützter CBOR-Typ'),
        };
    }

    /**
     * Reads one byte.
     *
     * @param string $data   The bytes.
     * @param int    $offset Position; advanced by one.
     *
     * @return int The byte.
     */
    private static function byte(string $data, int &$offset): int
    {
        if ($offset >= strlen($data)) {
            throw new RuntimeException('CBOR-Daten sind abgeschnitten');
        }

        return ord($data[$offset++]);
    }

    /**
     * Reads the length or value that follows the initial byte.
     *
     * @param string $data   The bytes.
     * @param int    $offset Position; advanced past the length.
     * @param int    $info   Additional information of the initial byte.
     *
     * @return int The value.
     */
    private static function length(string $data, int &$offset, int $info): int
    {
        if ($info < 24) {
            return $info;
        }
        $size = match ($info) {
            24      => 1,
            25      => 2,
            26      => 4,
            27      => 8,
            default => throw new RuntimeException('Nicht unterstützte CBOR-Länge'),
        };
        $value = 0;
        for ($i = 0; $i < $size; $i++) {
            $value = ($value << 8) | self::byte($data, $offset);
        }

        return $value;
    }

    /**
     * Reads a number of bytes.
     *
     * @param string $data   The bytes.
     * @param int    $offset Position; advanced by the length.
     * @param int    $length Number of bytes.
     *
     * @return string The bytes.
     */
    private static function slice(string $data, int &$offset, int $length): string
    {
        if ($length < 0 || $offset + $length > strlen($data)) {
            throw new RuntimeException('CBOR-Daten sind abgeschnitten');
        }
        $bytes   = substr($data, $offset, $length);
        $offset += $length;

        return $bytes;
    }

    /**
     * Decodes the items of an array.
     *
     * @param string $data   The bytes.
     * @param int    $offset Position; advanced past the array.
     * @param int    $count  Number of items.
     *
     * @return array<int, mixed> The items.
     */
    private static function decodeList(string $data, int &$offset, int $count): array
    {
        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = self::decode($data, $offset);
        }

        return $items;
    }

    /**
     * Decodes the pairs of a map.
     *
     * @param string $data   The bytes.
     * @param int    $offset Position; advanced past the map.
     * @param int    $count  Number of pairs.
     *
     * @return array<int|string, mixed> The pairs.
     */
    private static function decodeMap(string $data, int &$offset, int $count): array
    {
        $map = [];
        for ($i = 0; $i < $count; $i++) {
            $key = self::decode($data, $offset);
            if (!is_int($key) && !is_string($key)) {
                throw new RuntimeException('Nicht unterstützter CBOR-Schlüssel');
            }
            $map[$key] = self::decode($data, $offset);
        }

        return $map;
    }
}
