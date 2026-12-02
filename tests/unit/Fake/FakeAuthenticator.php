<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Auth\MicrosoftOAuth;
use OpenSSLAsymmetricKey;

/**
 * A software authenticator for the tests: it answers the WebAuthn options of the
 * server like a device would (ES256 key, attestation «none»).
 */
final class FakeAuthenticator
{
    /** @var OpenSSLAsymmetricKey Private key of the passkey. */
    private OpenSSLAsymmetricKey $key;

    /** @var string Credential id of the passkey (binary). */
    private string $credentialId;

    /** @var string|null User handle (16 bytes) the server gave at registration. */
    private ?string $userHandle = null;

    /** @var int Counter sent with every sign-in. */
    private int $counter = 0;

    /**
     * @param string $rpId   Relying party id the device answers for.
     * @param string $origin Origin the browser reports.
     */
    public function __construct(
        private readonly string $rpId = 'localhost',
        private readonly string $origin = 'http://localhost',
    ) {
        $this->key          = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $this->credentialId = random_bytes(16);
    }

    /**
     * Returns the credential id (base64url), as the server will list it.
     *
     * @return string The id.
     */
    public function credentialId(): string
    {
        return MicrosoftOAuth::base64Url($this->credentialId);
    }

    /**
     * Answers the options of a registration.
     *
     * @param array<string, mixed> $options Options from `POST /me/passkeys/options`.
     * @param string|null          $origin  Origin to report instead of the own one (to test a wrong origin).
     *
     * @return array<string, mixed> The `PublicKeyCredential` as JSON.
     */
    public function register(array $options, ?string $origin = null): array
    {
        $this->userHandle = (string) MicrosoftOAuth::base64UrlDecode((string) $options['user']['id']);
        $details          = openssl_pkey_get_details($this->key);
        $cose             = "\xa5\x01\x02\x03\x26\x20\x01\x21\x58\x20" . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
            . "\x22\x58\x20" . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
        $authData = hash('sha256', $this->rpId, true) . "\x45" . pack('N', $this->counter)
            . str_repeat("\0", 16) . pack('n', strlen($this->credentialId)) . $this->credentialId . $cose;

        // {"fmt": "none", "attStmt": {}, "authData": h'...'}
        $attestation = "\xa3\x63fmt\x64none\x67attStmt\xa0\x68authData\x58" . chr(strlen($authData)) . $authData;

        return [
            'id'       => $this->credentialId(),
            'rawId'    => $this->credentialId(),
            'type'     => 'public-key',
            'response' => [
                'clientDataJSON'    => MicrosoftOAuth::base64Url($this->clientData('webauthn.create', (string) $options['challenge'], $origin)),
                'attestationObject' => MicrosoftOAuth::base64Url($attestation),
            ],
        ];
    }

    /**
     * Answers the options of a sign-in.
     *
     * @param array<string, mixed> $options Options from `POST /auth/passkey/options`.
     * @param bool                 $increase Whether the counter grows (false simulates a cloned authenticator).
     *
     * @return array<string, mixed> The `PublicKeyCredential` as JSON.
     */
    public function sign(array $options, bool $increase = true): array
    {
        if ($increase) {
            $this->counter++;
        }
        $authData       = hash('sha256', $this->rpId, true) . "\x05" . pack('N', $this->counter);
        $clientDataJson = $this->clientData('webauthn.get', (string) $options['challenge'], null);
        openssl_sign($authData . hash('sha256', $clientDataJson, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return [
            'id'       => $this->credentialId(),
            'rawId'    => $this->credentialId(),
            'type'     => 'public-key',
            'response' => [
                'clientDataJSON'    => MicrosoftOAuth::base64Url($clientDataJson),
                'authenticatorData' => MicrosoftOAuth::base64Url($authData),
                'signature'         => MicrosoftOAuth::base64Url($signature),
                'userHandle'        => $this->userHandle === null ? null : MicrosoftOAuth::base64Url($this->userHandle),
            ],
        ];
    }

    /**
     * Builds the client data JSON.
     *
     * @param string      $type      `webauthn.create` or `webauthn.get`.
     * @param string      $challenge Challenge of the server (base64url).
     * @param string|null $origin    Origin to report instead of the own one.
     *
     * @return string The JSON.
     */
    private function clientData(string $type, string $challenge, ?string $origin): string
    {
        return (string) json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin ?? $this->origin]);
    }
}
