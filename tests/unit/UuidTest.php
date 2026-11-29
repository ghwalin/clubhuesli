<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Uuid;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Tests the UUIDv7 helper used for the primary keys of persons and groups.
 */
final class UuidTest extends TestCase
{
    /**
     * Generated values are version 7 with the RFC variant.
     */
    public function testGenerateProducesVersion7(): void
    {
        $uuid = Uuid::generate();

        self::assertTrue(Uuid::isValid($uuid));
        self::assertSame('7', $uuid[14]);
        self::assertContains($uuid[19], ['8', '9', 'a', 'b']);
    }

    /**
     * The leading timestamp makes later values sort after earlier ones.
     */
    public function testGeneratedValuesAreTimeOrdered(): void
    {
        $first = Uuid::generate();
        usleep(2000);
        $second = Uuid::generate();

        self::assertLessThan(0, strcmp($first, $second));
        self::assertNotSame($first, $second);
    }

    /**
     * Text and binary form convert into each other without loss.
     */
    public function testBinaryRoundTrip(): void
    {
        $uuid   = Uuid::generate();
        $binary = Uuid::toBinary($uuid);

        self::assertSame(16, strlen($binary));
        self::assertSame($uuid, Uuid::fromBinary($binary));
        self::assertSame(str_replace('-', '', $uuid), Uuid::toHex($uuid));
    }

    /**
     * Only the canonical text form is accepted.
     */
    public function testValidation(): void
    {
        self::assertFalse(Uuid::isValid('42'));
        self::assertFalse(Uuid::isValid(42));
        self::assertFalse(Uuid::isValid('018f4c7e3b1a7c2d9e4f0123456789ab'));
        self::assertTrue(Uuid::isValid('018F4C7E-3B1A-7C2D-9E4F-0123456789AB'));

        $this->expectException(InvalidArgumentException::class);
        Uuid::toBinary('not-a-uuid');
    }
}
