<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Config;

/**
 * Encrypts the secrets stored in the database, so that a copy of the database alone does not reveal them. The key
 * is derived from `jwt.secret` of the configuration file: after changing it the secrets have to be entered again.
 */
final class SecretBox
{
    private const PREFIX = 'v1:';

    /**
     * @return bool Whether there is a key to encrypt with.
     */
    public function isAvailable(): bool
    {
        return strlen((string) Config::get('jwt.secret', '')) >= 32;
    }

    public function encrypt(string $secret): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, $this->key()));
    }

    /**
     * @return string|null The secret, or null when it cannot be decrypted with the current key.
     */
    public function decrypt(string $stored): ?string
    {
        $data = str_starts_with($stored, self::PREFIX) ? base64_decode(substr($stored, strlen(self::PREFIX)), true) : false;
        if (!$this->isAvailable() || $data === false || strlen($data) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $secret = sodium_crypto_secretbox_open(
            substr($data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key()
        );

        return $secret === false ? null : $secret;
    }

    private function key(): string
    {
        return hash_hmac('sha256', 'clubhuesli-settings', (string) Config::get('jwt.secret', ''), true);
    }
}
