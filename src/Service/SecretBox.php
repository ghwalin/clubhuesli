<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Config;
use RuntimeException;

/**
 * Encrypts the secrets stored in the database, so that a copy of the database alone does not reveal them. The key
 * is derived from `jwt.secret` of the configuration file: after changing it the secrets have to be entered again.
 */
final class SecretBox
{
    private const PREFIX = 'v1:';

    private const CIPHER = 'aes-256-gcm';

    private const NONCE_LENGTH = 12;

    private const TAG_LENGTH = 16;

    /**
     * @return bool Whether there is a key to encrypt with.
     */
    public function isAvailable(): bool
    {
        return strlen((string) Config::get('jwt.secret', '')) >= 32;
    }

    public function encrypt(string $secret): string
    {
        $nonce  = random_bytes(self::NONCE_LENGTH);
        $tag    = '';
        $cipher = openssl_encrypt($secret, self::CIPHER, $this->key(), OPENSSL_RAW_DATA, $nonce, $tag, '', self::TAG_LENGTH);
        if ($cipher === false) {
            throw new RuntimeException('Verschlüsseln fehlgeschlagen');
        }

        return self::PREFIX . base64_encode($nonce . $tag . $cipher);
    }

    /**
     * @return string|null The secret, or null when it cannot be decrypted with the current key.
     */
    public function decrypt(string $stored): ?string
    {
        $data = str_starts_with($stored, self::PREFIX) ? base64_decode(substr($stored, strlen(self::PREFIX)), true) : false;
        if (!$this->isAvailable() || $data === false || strlen($data) <= self::NONCE_LENGTH + self::TAG_LENGTH) {
            return null;
        }
        // Fails when the value was changed or the key is another one.
        $secret = openssl_decrypt(
            substr($data, self::NONCE_LENGTH + self::TAG_LENGTH),
            self::CIPHER,
            $this->key(),
            OPENSSL_RAW_DATA,
            substr($data, 0, self::NONCE_LENGTH),
            substr($data, self::NONCE_LENGTH, self::TAG_LENGTH)
        );

        return $secret === false ? null : $secret;
    }

    private function key(): string
    {
        return hash_hmac('sha256', 'clubhuesli-settings', (string) Config::get('jwt.secret', ''), true);
    }
}
