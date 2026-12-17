<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Http\Jwt;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The HS256 access token.
 */
final class JwtTest extends TestCase
{
    private const SECRET = 'abcdefghijklmnopqrstuvwxyz0123456789';

    public function testATokenRoundTrips(): void
    {
        $jwt   = new Jwt(self::SECRET);
        $token = $jwt->encode(['sub' => 'p1', 'exp' => 2000]);

        self::assertSame(['sub' => 'p1', 'exp' => 2000], $jwt->decode($token, 1000));
    }

    public function testAnExpiredTokenIsRefused(): void
    {
        $jwt = new Jwt(self::SECRET);

        self::assertNull($jwt->decode($jwt->encode(['sub' => 'p1', 'exp' => 1000]), 1000));
    }

    public function testATokenWithoutExpiryIsRefused(): void
    {
        $jwt = new Jwt(self::SECRET);

        self::assertNull($jwt->decode($jwt->encode(['sub' => 'p1'])));
    }

    public function testAChangedPayloadOrAnotherSecretIsRefused(): void
    {
        $jwt   = new Jwt(self::SECRET);
        $token = $jwt->encode(['sub' => 'p1', 'exp' => 2000]);
        [$head, , $signature] = explode('.', $token);
        $forged = $head . '.' . rtrim(strtr(base64_encode('{"sub":"admin","exp":2000}'), '+/', '-_'), '=') . '.' . $signature;

        self::assertNull($jwt->decode($forged, 1000));
        self::assertNull((new Jwt(strrev(self::SECRET)))->decode($token, 1000));
    }

    public function testTheAlgorithmNoneIsRefused(): void
    {
        $b64   = static fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $token = $b64('{"alg":"none","typ":"JWT"}') . '.' . $b64('{"sub":"p1","exp":2000}') . '.';

        self::assertNull((new Jwt(self::SECRET))->decode($token, 1000));
    }

    public function testGarbageIsRefused(): void
    {
        $jwt = new Jwt(self::SECRET);

        self::assertNull($jwt->decode('abc'));
        self::assertNull($jwt->decode('a.b.c'));
    }

    public function testAShortSecretIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Jwt('kurz');
    }
}
