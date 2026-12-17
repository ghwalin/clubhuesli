<?php

declare(strict_types=1);

namespace Clubhuesli\Http;

use Clubhuesli\Config;
use InvalidArgumentException;

/**
 * Minimal JSON Web Token (HS256) for the access token of the stateless authentication.
 *
 * Only HS256 is accepted: the algorithm in the header is checked and never chosen by the token (`alg: none` is rejected).
 */
final class Jwt
{
    /** Minimum length of the secret in bytes. */
    public const MIN_SECRET_LENGTH = 32;

    /**
     * @param string $secret Shared secret, at least 32 characters.
     *
     * @throws InvalidArgumentException When the secret is too short.
     */
    public function __construct(private readonly string $secret)
    {
        if (strlen($secret) < self::MIN_SECRET_LENGTH) {
            throw new InvalidArgumentException('Das JWT-Secret muss mindestens 32 Zeichen lang sein');
        }
    }

    /**
     * Builds the service from `jwt.secret` in the configuration.
     *
     * @return self|null The service, or null when no usable secret is configured.
     */
    public static function fromConfig(): ?self
    {
        $secret = Config::get('jwt.secret');

        return is_string($secret) && strlen($secret) >= self::MIN_SECRET_LENGTH ? new self($secret) : null;
    }

    /**
     * Creates a signed token.
     *
     * @param array<string, mixed> $claims The claims (`sub`, `iat`, `exp`, …).
     *
     * @return string The token `header.payload.signature`.
     */
    public function encode(array $claims): string
    {
        $head = self::base64(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $body = self::base64(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return $head . '.' . $body . '.' . self::base64(hash_hmac('sha256', $head . '.' . $body, $this->secret, true));
    }

    /**
     * Checks signature and expiry and returns the claims.
     *
     * @param string   $token The token.
     * @param int|null $now   Current time (Unix seconds); defaults to now.
     *
     * @return array<string, mixed>|null The claims, or null when the token is invalid or expired.
     */
    public function decode(string $token, ?int $now = null): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$head, $body, $signature] = $parts;
        $header = self::json($head);
        if (($header['alg'] ?? null) !== 'HS256') {
            return null;
        }
        $expected = self::base64(hash_hmac('sha256', $head . '.' . $body, $this->secret, true));
        if (!hash_equals($expected, $signature)) {
            return null;
        }
        $claims = self::json($body);
        if ($claims === null || !is_int($claims['exp'] ?? null) || $claims['exp'] <= ($now ?? time())) {
            return null;
        }

        return $claims;
    }

    /**
     * @param string $data Raw bytes.
     *
     * @return string URL-safe Base64 without padding.
     */
    private static function base64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * @param string $part URL-safe Base64 of a JSON object.
     *
     * @return array<string, mixed>|null The decoded object, or null.
     */
    private static function json(string $part): ?array
    {
        $raw = base64_decode(strtr($part, '-_', '+/'), true);
        $data = $raw === false ? null : json_decode($raw, true);

        return is_array($data) ? $data : null;
    }
}
