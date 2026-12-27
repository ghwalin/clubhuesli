<?php

declare(strict_types=1);

namespace Clubhuesli;

/**
 * Application configuration.
 *
 * The built-in defaults are merged with `config/config.php` and then with
 * `config/config.local.php`; both files are optional and later values win.
 */
final class Config
{
    /** @var array<string, mixed>|null Cached configuration values. */
    private static ?array $values = null;

    /**
     * Returns the whole configuration.
     *
     * @return array<string, mixed> The merged configuration.
     */
    public static function all(): array
    {
        if (self::$values === null) {
            $values = [
                'db' => [
                    'host' => '127.0.0.1',
                    'port' => 3306,
                    'name' => 'clubhuesli',
                    'user' => 'clubhuesli',
                    'pass' => '',
                ],
                'db_behat' => [
                    'host' => '127.0.0.1',
                    'port' => 3306,
                    'name' => 'clubhuesli_behat',
                    'user' => 'clubhuesli_behat',
                    'pass' => '',
                ],
                'oauth' => [
                    'microsoft' => [
                        'tenant_id'     => '',
                        'client_id'     => '',
                        'client_secret' => '',
                        'redirect_uri'  => '',
                    ],
                ],
                'webauthn' => [
                    'rp_id'   => '',
                    'origin'  => '',
                    'rp_name' => 'Clubhüsli',
                ],
                'debug'     => false,
                'mail_from' => 'club@example.org',
                'mail_batch_size' => 30,
            ];

            foreach (['config.php', 'config.local.php'] as $file) {
                $path = dirname(__DIR__) . '/config/' . $file;
                if (is_file($path)) {
                    /** @var array<string, mixed> $overrides */
                    $overrides = require $path;
                    $values    = self::merge($values, $overrides);
                }
            }

            // The acceptance tests run against their own schema: with
            // CLUBHUESLI_ENV=behat the `db_behat` section replaces `db`.
            if (getenv('CLUBHUESLI_ENV') === 'behat' && is_array($values['db_behat'] ?? null)) {
                $values['db'] = $values['db_behat'];
                // The browser tests follow the links of the mails relative to the test server.
                unset($values['app']['url']);
                // Never the real CashCtrl: the browser tests use the stand-in started by bin/behat_ui.sh.
                $values['cashctrl'] = ['base_url' => 'http://localhost:8082/api/v1', 'api_key' => 'test'];
            }

            self::$values = $values;
        }

        return self::$values;
    }

    /**
     * Returns a single configuration value.
     *
     * @param string $key     Key, dot-separated for nested values (e.g. `db.host`).
     * @param mixed  $default Value returned when the key is unknown.
     *
     * @return mixed The configuration value or the given default.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::all();
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * Replaces the configuration at runtime (used by tests).
     *
     * @param array<string, mixed>|null $values New values, or null to reload from disk.
     */
    public static function set(?array $values): void
    {
        self::$values = $values;
    }

    /**
     * Merges two configuration arrays recursively.
     *
     * @param array<string, mixed> $base      Base values.
     * @param array<string, mixed> $overrides Overriding values.
     *
     * @return array<string, mixed> The merged values.
     */
    private static function merge(array $base, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key])) {
                $base[$key] = self::merge($base[$key], $value);
                continue;
            }
            $base[$key] = $value;
        }

        return $base;
    }
}
