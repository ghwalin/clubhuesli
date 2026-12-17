<?php

declare(strict_types=1);

namespace Clubhuesli\Auth;

use RuntimeException;

/**
 * Server side of WebAuthn (passkeys): registration and sign-in.
 *
 * Supports the algorithms ES256 (-7) and RS256 (-257). The attestation statement
 * is not verified (attestation «none», the usual choice for passkeys); what is
 * checked is the challenge, the origin, the relying party id, the user presence
 * and, at sign-in, the signature and the counter.
 */
final class WebAuthn
{
    /** Flag «user present». */
    private const FLAG_UP = 0x01;

    /** Flag «attested credential data included». */
    private const FLAG_AT = 0x40;

    /**
     * @param string $rpId   Relying party id: the host name of the application (e.g. `localhost`).
     * @param string $origin Origin of the application as the browser sees it (e.g. `https://club.example.org`).
     * @param string $rpName Name shown on the device.
     */
    public function __construct(
        private readonly string $rpId,
        private readonly string $origin,
        private readonly string $rpName = 'Clubhüsli',
    ) {
    }

    /**
     * Builds the relying party from the current request (host and scheme).
     *
     * @param array<string, mixed> $server The `$_SERVER` array.
     * @param array{rp_id?: string, origin?: string, rp_name?: string} $config Optional fixed values from the configuration.
     *
     * @return self The relying party.
     */
    public static function fromEnvironment(array $server, array $config = []): self
    {
        $host   = (string) ($server['HTTP_HOST'] ?? 'localhost');
        $https  = !in_array(strtolower((string) ($server['HTTPS'] ?? '')), ['', 'off'], true);
        $origin = ($https ? 'https://' : 'http://') . $host;
        $rpId   = preg_replace('/:\d+$/', '', $host) ?? $host;

        return new self(
            (string) ($config['rp_id'] ?? '') !== '' ? (string) $config['rp_id'] : $rpId,
            (string) ($config['origin'] ?? '') !== '' ? (string) $config['origin'] : $origin,
            (string) ($config['rp_name'] ?? '') !== '' ? (string) $config['rp_name'] : 'Clubhüsli',
        );
    }

    /**
     * Creates a random challenge.
     *
     * @return string The challenge as base64url text.
     */
    public static function newChallenge(): string
    {
        return MicrosoftOAuth::base64Url(random_bytes(32));
    }

    /**
     * Builds the options for `navigator.credentials.create()`.
     *
     * @param string               $challenge   Challenge (base64url).
     * @param string               $userHandle  Id of the person (UUID), sent to the device as user id.
     * @param string               $userName    Login name shown on the device (the e-mail address).
     * @param string               $displayName Name of the person.
     * @param array<int, string>   $excluded    Credential ids (base64url) the device already has; it refuses to register them twice.
     *
     * @return array<string, mixed> The options as JSON data.
     */
    public function creationOptions(string $challenge, string $userHandle, string $userName, string $displayName, array $excluded): array
    {
        return [
            'challenge'              => $challenge,
            'rp'                     => ['id' => $this->rpId, 'name' => $this->rpName],
            'user'                   => [
                'id'          => MicrosoftOAuth::base64Url(self::uuidBytes($userHandle)),
                'name'        => $userName,
                'displayName' => $displayName,
            ],
            'pubKeyCredParams'       => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
            'timeout'                => 60000,
            'attestation'            => 'none',
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'preferred'],
            'excludeCredentials'     => array_map(
                static fn (string $id): array => ['type' => 'public-key', 'id' => $id],
                $excluded
            ),
        ];
    }

    /**
     * Builds the options for `navigator.credentials.get()` without a user name: the device offers its passkeys.
     *
     * @param string $challenge Challenge (base64url).
     *
     * @return array<string, mixed> The options as JSON data.
     */
    public function requestOptions(string $challenge): array
    {
        return [
            'challenge'        => $challenge,
            'rpId'             => $this->rpId,
            'timeout'          => 60000,
            'userVerification' => 'preferred',
            'allowCredentials' => [],
        ];
    }

    /**
     * Verifies the answer of the device to a registration and returns the new credential.
     *
     * @param array<string, mixed> $credential        The `PublicKeyCredential` as JSON (`id`, `response.clientDataJSON`, `response.attestationObject`, base64url).
     * @param string               $expectedChallenge The challenge that was issued (base64url).
     *
     * @return array{credentialId: string, publicKey: string, signCount: int} The credential id (binary), the public key (PEM) and the counter.
     *
     * @throws RuntimeException When the answer is not valid.
     */
    public function verifyRegistration(array $credential, string $expectedChallenge): array
    {
        $response = $credential['response'] ?? null;
        if (!is_array($response)) {
            throw new RuntimeException('Ungültige Antwort des Geräts');
        }
        $clientDataJson = self::decodeField($response, 'clientDataJSON');
        $this->checkClientData($clientDataJson, 'webauthn.create', $expectedChallenge);

        $attestation = Cbor::decode(self::decodeField($response, 'attestationObject'));
        if (!is_array($attestation) || !is_string($attestation['authData'] ?? null)) {
            throw new RuntimeException('Ungültige Attestation');
        }
        $auth = self::parseAuthData($attestation['authData']);
        $this->checkAuthData($auth);
        if (($auth['flags'] & self::FLAG_AT) === 0 || $auth['credentialId'] === null || $auth['publicKey'] === null) {
            throw new RuntimeException('Der Passkey fehlt in der Antwort');
        }

        return [
            'credentialId' => $auth['credentialId'],
            'publicKey'    => self::pemFromCose($auth['publicKey']),
            'signCount'    => $auth['signCount'],
        ];
    }

    /**
     * Verifies the answer of the device at sign-in.
     *
     * @param array<string, mixed> $credential        The `PublicKeyCredential` as JSON (`response.clientDataJSON`, `authenticatorData`, `signature`).
     * @param string               $expectedChallenge The challenge that was issued (base64url).
     * @param string               $publicKey         Public key of the credential (PEM).
     * @param int                  $storedSignCount   Counter stored with the credential.
     *
     * @return int The new counter.
     *
     * @throws RuntimeException When the answer is not valid.
     */
    public function verifyAssertion(array $credential, string $expectedChallenge, string $publicKey, int $storedSignCount): int
    {
        $response = $credential['response'] ?? null;
        if (!is_array($response)) {
            throw new RuntimeException('Ungültige Antwort des Geräts');
        }
        $clientDataJson = self::decodeField($response, 'clientDataJSON');
        $this->checkClientData($clientDataJson, 'webauthn.get', $expectedChallenge);

        $authData = self::decodeField($response, 'authenticatorData');
        $auth     = self::parseAuthData($authData);
        $this->checkAuthData($auth);

        $signature = self::decodeField($response, 'signature');
        $key       = openssl_pkey_get_public($publicKey);
        $signed    = $authData . hash('sha256', $clientDataJson, true);
        if ($key === false || openssl_verify($signed, $signature, $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Signatur des Passkeys ist ungültig');
        }

        // A counter that does not grow hints at a cloned authenticator (many passkeys always send 0).
        if (($auth['signCount'] > 0 || $storedSignCount > 0) && $auth['signCount'] <= $storedSignCount) {
            throw new RuntimeException('Der Zähler des Passkeys ist ungültig (möglicherweise ein Duplikat)');
        }

        return $auth['signCount'];
    }

    /**
     * Returns the challenge the device signed (from `clientDataJSON`), used to find the issued challenge.
     *
     * @param array<string, mixed> $credential The `PublicKeyCredential` as JSON.
     *
     * @return string|null The challenge (base64url), or null when the answer has none.
     */
    public static function challengeOf(array $credential): ?string
    {
        $response = $credential['response'] ?? null;
        if (!is_array($response) || !is_string($response['clientDataJSON'] ?? null)) {
            return null;
        }
        $json = MicrosoftOAuth::base64UrlDecode($response['clientDataJSON']);
        $data = $json === null ? null : json_decode($json, true);

        return is_array($data) && is_string($data['challenge'] ?? null) ? $data['challenge'] : null;
    }

    /**
     * Returns the credential id of an answer (base64url decoded), used to look the passkey up.
     *
     * @param array<string, mixed> $credential The `PublicKeyCredential` as JSON.
     *
     * @return string The credential id (binary).
     *
     * @throws RuntimeException When the id is missing.
     */
    public static function credentialId(array $credential): string
    {
        $id = is_string($credential['id'] ?? null) ? MicrosoftOAuth::base64UrlDecode($credential['id']) : null;
        if ($id === null || $id === '') {
            throw new RuntimeException('Ungültige Antwort des Geräts');
        }

        return $id;
    }

    /**
     * Returns the user handle (id of the person) that the device sent at sign-in, if any.
     *
     * @param array<string, mixed> $credential The `PublicKeyCredential` as JSON.
     *
     * @return string|null The person id (UUID), or null when the device sent none.
     */
    public static function userHandle(array $credential): ?string
    {
        $handle = $credential['response']['userHandle'] ?? null;
        if (!is_string($handle) || $handle === '') {
            return null;
        }
        $bytes = MicrosoftOAuth::base64UrlDecode($handle);

        return $bytes !== null && strlen($bytes) === 16 ? \Clubhuesli\Uuid::fromBinary($bytes) : null;
    }

    /**
     * Checks type, challenge and origin of the client data.
     *
     * @param string $clientDataJson The raw JSON of the client data.
     * @param string $type           Expected type.
     * @param string $challenge      Expected challenge (base64url).
     *
     * @throws RuntimeException When something does not match.
     */
    private function checkClientData(string $clientDataJson, string $type, string $challenge): void
    {
        $data = json_decode($clientDataJson, true);
        if (!is_array($data) || ($data['type'] ?? null) !== $type) {
            throw new RuntimeException('Ungültige Client-Daten');
        }
        if (!is_string($data['challenge'] ?? null) || !hash_equals($challenge, $data['challenge'])) {
            throw new RuntimeException('Falsche Challenge');
        }
        if (($data['origin'] ?? null) !== $this->origin) {
            throw new RuntimeException('Falsche Herkunft (origin)');
        }
    }

    /**
     * Checks relying party hash and user presence.
     *
     * @param array{rpIdHash: string, flags: int} $auth The parsed authenticator data.
     *
     * @throws RuntimeException When something does not match.
     */
    private function checkAuthData(array $auth): void
    {
        if (!hash_equals(hash('sha256', $this->rpId, true), $auth['rpIdHash'])) {
            throw new RuntimeException('Falsche RP-ID');
        }
        if (($auth['flags'] & self::FLAG_UP) === 0) {
            throw new RuntimeException('Die Anwesenheit der Person wurde nicht bestätigt');
        }
    }

    /**
     * Splits the authenticator data.
     *
     * @param string $authData The bytes.
     *
     * @return array{rpIdHash: string, flags: int, signCount: int, credentialId: string|null, publicKey: array<int|string, mixed>|null}
     *
     * @throws RuntimeException When the data is too short.
     */
    private static function parseAuthData(string $authData): array
    {
        if (strlen($authData) < 37) {
            throw new RuntimeException('Ungültige Authenticator-Daten');
        }
        $flags     = ord($authData[32]);
        $signCount = (int) unpack('N', substr($authData, 33, 4))[1];
        $result    = [
            'rpIdHash'     => substr($authData, 0, 32),
            'flags'        => $flags,
            'signCount'    => $signCount,
            'credentialId' => null,
            'publicKey'    => null,
        ];

        if (($flags & self::FLAG_AT) !== 0) {
            if (strlen($authData) < 55) {
                throw new RuntimeException('Ungültige Authenticator-Daten');
            }
            $idLength = (int) unpack('n', substr($authData, 53, 2))[1];
            $offset   = 55;
            $result['credentialId'] = substr($authData, $offset, $idLength);
            $offset += $idLength;
            $key = Cbor::decode($authData, $offset);
            $result['publicKey'] = is_array($key) ? $key : null;
        }

        return $result;
    }

    /**
     * Turns a COSE public key into a PEM public key.
     *
     * @param array<int|string, mixed> $cose The decoded COSE key.
     *
     * @return string The key in PEM format.
     *
     * @throws RuntimeException When the key type is not supported.
     */
    private static function pemFromCose(array $cose): string
    {
        $type = $cose[1] ?? null;
        $alg  = $cose[3] ?? null;
        if ($type === 2 && $alg === -7 && ($cose[-1] ?? null) === 1 && is_string($cose[-2] ?? null) && is_string($cose[-3] ?? null)) {
            $point = "\x04" . str_pad($cose[-2], 32, "\0", STR_PAD_LEFT) . str_pad($cose[-3], 32, "\0", STR_PAD_LEFT);
            $der   = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point;

            return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode((string) $der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        }
        if ($type === 3 && $alg === -257 && is_string($cose[-1] ?? null) && is_string($cose[-2] ?? null)) {
            return MicrosoftOAuth::pemFromJwk(MicrosoftOAuth::base64Url($cose[-1]), MicrosoftOAuth::base64Url($cose[-2]));
        }

        throw new RuntimeException('Nicht unterstützter Schlüsseltyp (erlaubt: ES256, RS256)');
    }

    /**
     * Reads a base64url encoded field of the answer.
     *
     * @param array<string, mixed> $response The `response` object.
     * @param string               $name     Field name.
     *
     * @return string The decoded bytes.
     *
     * @throws RuntimeException When the field is missing or invalid.
     */
    private static function decodeField(array $response, string $name): string
    {
        $value = is_string($response[$name] ?? null) ? MicrosoftOAuth::base64UrlDecode($response[$name]) : null;
        if ($value === null) {
            throw new RuntimeException('Ungültige Antwort des Geräts');
        }

        return $value;
    }

    /**
     * Returns the 16 bytes of a UUID.
     *
     * @param string $uuid The UUID.
     *
     * @return string The bytes.
     */
    private static function uuidBytes(string $uuid): string
    {
        return (string) hex2bin(str_replace('-', '', $uuid));
    }
}
