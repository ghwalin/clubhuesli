<?php

declare(strict_types=1);

namespace Clubhuesli\Auth;

use RuntimeException;

/**
 * Sign-in with Microsoft Entra ID (OAuth 2.0 / OpenID Connect).
 *
 * Authorization code flow with PKCE, `state` and `nonce`. The ID token is
 * checked completely: signature (against the JWKS of the tenant), issuer,
 * audience, expiry and nonce. See `documentation/entra-id-oauth.md`.
 */
final class MicrosoftOAuth
{
    /** Host of the Microsoft identity platform. */
    private const HOST = 'https://login.microsoftonline.com';

    /** @var callable(string, string, array<string, string>|null): array{0: int, 1: string} HTTP client: method, URL, form fields. */
    private $http;

    /**
     * @param array{tenant_id?: string, client_id?: string, client_secret?: string, redirect_uri?: string} $config Settings of the app registration.
     * @param callable|null $http Replaces the cURL based HTTP client (used by tests).
     */
    public function __construct(private readonly array $config, ?callable $http = null)
    {
        $this->http = $http ?? self::curl(...);
    }

    /**
     * Tells whether the app registration is configured.
     *
     * @return bool True when tenant, client, secret and redirect URI are set.
     */
    public function isConfigured(): bool
    {
        foreach (['tenant_id', 'client_id', 'client_secret', 'redirect_uri'] as $key) {
            $value = $this->config[$key] ?? '';
            if (!is_string($value) || $value === '' || str_starts_with($value, '00000000-')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Creates the values that belong to one sign-in attempt.
     *
     * @return array{state: string, nonce: string, verifier: string} Random values to keep in the session.
     */
    public static function newAttempt(): array
    {
        return [
            'state'    => self::base64Url(random_bytes(24)),
            'nonce'    => self::base64Url(random_bytes(24)),
            'verifier' => self::base64Url(random_bytes(48)),
        ];
    }

    /**
     * Builds the address of the Microsoft sign-in page.
     *
     * @param array{state: string, nonce: string, verifier: string} $attempt Values of the attempt.
     *
     * @return string The URL to redirect the browser to.
     */
    public function authorizeUrl(array $attempt): string
    {
        return $this->endpoint('authorize') . '?' . http_build_query([
            'client_id'             => $this->config['client_id'] ?? '',
            'response_type'         => 'code',
            'redirect_uri'          => $this->config['redirect_uri'] ?? '',
            'response_mode'         => 'query',
            'scope'                 => 'openid profile email',
            'state'                 => $attempt['state'],
            'nonce'                 => $attempt['nonce'],
            'code_challenge'        => self::base64Url(hash('sha256', $attempt['verifier'], true)),
            'code_challenge_method' => 'S256',
            'prompt'                => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Exchanges the code for an ID token and returns its verified identity.
     *
     * @param string                                                $code    Authorization code from the callback.
     * @param array{state: string, nonce: string, verifier: string} $attempt Values of the attempt.
     *
     * @return array{email: string|null, oid: string|null, name: string|null} The identity.
     *
     * @throws RuntimeException When the exchange or the token validation fails.
     */
    public function identify(string $code, array $attempt): array
    {
        [$status, $body] = ($this->http)('POST', $this->endpoint('token'), [
            'client_id'     => (string) ($this->config['client_id'] ?? ''),
            'client_secret' => (string) ($this->config['client_secret'] ?? ''),
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => (string) ($this->config['redirect_uri'] ?? ''),
            'code_verifier' => $attempt['verifier'],
        ]);
        $data = json_decode($body, true);
        if ($status !== 200 || !is_array($data) || !is_string($data['id_token'] ?? null)) {
            throw new RuntimeException('Token-Austausch fehlgeschlagen (HTTP ' . $status . ')');
        }

        $claims = $this->validate($data['id_token'], $attempt['nonce']);
        $email  = null;
        foreach (['email', 'preferred_username', 'upn'] as $claim) {
            if (is_string($claims[$claim] ?? null) && str_contains($claims[$claim], '@')) {
                $email = mb_strtolower(trim($claims[$claim]));
                break;
            }
        }

        return [
            'email' => $email,
            'oid'   => is_string($claims['oid'] ?? null) ? $claims['oid'] : null,
            'name'  => is_string($claims['name'] ?? null) ? $claims['name'] : null,
        ];
    }

    /**
     * Validates an ID token and returns its claims.
     *
     * @param string $token ID token (JWT).
     * @param string $nonce Expected nonce.
     *
     * @return array<string, mixed> The claims.
     *
     * @throws RuntimeException When the token is not valid.
     */
    public function validate(string $token, string $nonce): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Ungültiges ID-Token');
        }
        $header  = json_decode((string) self::base64UrlDecode($parts[0]), true);
        $claims  = json_decode((string) self::base64UrlDecode($parts[1]), true);
        $signature = self::base64UrlDecode($parts[2]);
        if (!is_array($header) || !is_array($claims) || $signature === null) {
            throw new RuntimeException('Ungültiges ID-Token');
        }
        if (($header['alg'] ?? '') !== 'RS256' || !is_string($header['kid'] ?? null)) {
            throw new RuntimeException('Nicht unterstützter Signaturalgorithmus');
        }

        $key = $this->publicKey($header['kid']);
        if (openssl_verify($parts[0] . '.' . $parts[1], $signature, $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Signatur des ID-Tokens ist ungültig');
        }

        $tenant = (string) ($this->config['tenant_id'] ?? '');
        $now    = time();
        if (($claims['iss'] ?? null) !== self::HOST . '/' . $tenant . '/v2.0') {
            throw new RuntimeException('Falscher Aussteller (iss)');
        }
        if (($claims['aud'] ?? null) !== ($this->config['client_id'] ?? null)) {
            throw new RuntimeException('Falsche Zielgruppe (aud)');
        }
        if (!is_int($claims['exp'] ?? null) || $claims['exp'] < $now - 60) {
            throw new RuntimeException('ID-Token ist abgelaufen');
        }
        if (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > $now + 60)) {
            throw new RuntimeException('ID-Token ist noch nicht gültig');
        }
        if (!is_string($claims['nonce'] ?? null) || !hash_equals($nonce, $claims['nonce'])) {
            throw new RuntimeException('Falsche nonce');
        }

        return $claims;
    }

    /**
     * Returns the public key of the tenant that signed a token.
     *
     * @param string $kid Key id from the token header.
     *
     * @return \OpenSSLAsymmetricKey The key.
     *
     * @throws RuntimeException When the key is unknown.
     */
    private function publicKey(string $kid): \OpenSSLAsymmetricKey
    {
        [$status, $body] = ($this->http)(
            'GET',
            self::HOST . '/' . ($this->config['tenant_id'] ?? '') . '/discovery/v2.0/keys',
            null
        );
        $keys = json_decode($body, true);
        if ($status !== 200 || !is_array($keys['keys'] ?? null)) {
            throw new RuntimeException('Signaturschlüssel konnten nicht geladen werden');
        }
        foreach ($keys['keys'] as $jwk) {
            if (($jwk['kid'] ?? null) === $kid && ($jwk['kty'] ?? null) === 'RSA') {
                $pem = self::pemFromJwk((string) $jwk['n'], (string) $jwk['e']);
                $key = openssl_pkey_get_public($pem);
                if ($key !== false) {
                    return $key;
                }
            }
        }

        throw new RuntimeException('Unbekannter Signaturschlüssel');
    }

    /**
     * Builds a PEM public key from the modulus and exponent of a JWK.
     *
     * @param string $n Modulus, base64url.
     * @param string $e Exponent, base64url.
     *
     * @return string The key in PEM format.
     */
    public static function pemFromJwk(string $n, string $e): string
    {
        $der = static function (int $tag, string $content): string {
            $length = strlen($content);
            $prefix = $length < 128
                ? chr($length)
                : (static fn (string $bytes): string => chr(0x80 | strlen($bytes)) . $bytes)(ltrim(pack('N', $length), "\0"));

            return chr($tag) . $prefix . $content;
        };
        $integer = static function (string $binary) use ($der): string {
            $binary = ltrim($binary, "\0");

            return $der(0x02, (ord($binary[0]) & 0x80) !== 0 ? "\0" . $binary : $binary);
        };

        $rsaKey = $der(0x30, $integer((string) self::base64UrlDecode($n)) . $integer((string) self::base64UrlDecode($e)));
        $algorithm = $der(0x30, $der(0x06, "\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01") . "\x05\x00");
        $info = $der(0x30, $algorithm . $der(0x03, "\0" . $rsaKey));

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($info), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /**
     * Returns an endpoint of the tenant.
     *
     * @param string $name `authorize` or `token`.
     *
     * @return string The URL.
     */
    private function endpoint(string $name): string
    {
        return self::HOST . '/' . ($this->config['tenant_id'] ?? '') . '/oauth2/v2.0/' . $name;
    }

    /**
     * Encodes bytes as base64url without padding.
     *
     * @param string $bytes The bytes.
     *
     * @return string The text.
     */
    public static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * Decodes base64url.
     *
     * @param string $text The text.
     *
     * @return string|null The bytes, or null when the text is invalid.
     */
    public static function base64UrlDecode(string $text): ?string
    {
        $decoded = base64_decode(strtr($text, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }

    /**
     * Sends an HTTP request with cURL.
     *
     * @param string                    $method HTTP method.
     * @param string                    $url    Address.
     * @param array<string, string>|null $form   Form fields for a POST.
     *
     * @return array{0: int, 1: string} Status and body.
     */
    private static function curl(string $method, string $url, ?array $form): array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CUSTOMREQUEST  => $method,
        ]);
        if ($form !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($form));
        }
        $body   = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        return [$status, is_string($body) ? $body : ''];
    }
}
