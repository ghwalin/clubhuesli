<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Config;
use Clubhuesli\Dao\SettingDao;
use Clubhuesli\Validation\ValidationException;

/**
 * Settings of the mail server and of CashCtrl. A section saved in the application replaces the one of the
 * configuration file; as long as it was never saved, the file still applies.
 *
 * Secrets are stored encrypted and never leave the server: {@see overview()} only tells whether one is set.
 */
final class SettingsService
{
    public const TRANSPORT_SYSTEM = 'system';
    public const TRANSPORT_PASSWORD = 'password';
    public const TRANSPORT_OAUTH2 = 'oauth2';

    private const ENCRYPTIONS = ['none', 'starttls', 'ssl'];

    public function __construct(private readonly SettingDao $dao, private readonly SecretBox $box = new SecretBox())
    {
    }

    /**
     * @return array{from: string, smtp: array<string, mixed>} Sender and the settings of the SMTP server; `smtp`
     *         is empty when the mail system of the server is used.
     */
    public function mail(): array
    {
        $stored = $this->dao->find('mail');
        if ($stored === null) {
            return ['from' => (string) Config::get('mail_from', ''), 'smtp' => (array) Config::get('smtp', [])];
        }
        $smtp = (array) ($stored['smtp'] ?? []);
        foreach (['pass', 'client_secret'] as $secret) {
            if (isset($smtp[$secret])) {
                $smtp[$secret] = (string) $this->box->decrypt((string) $smtp[$secret]);
            }
        }

        return ['from' => (string) ($stored['from'] ?? ''), 'smtp' => $smtp];
    }

    /**
     * @return array{organisation: string, api_key: string, sequence_number_id: int|null}
     */
    public function cashCtrl(): array
    {
        $stored = $this->dao->find('cashctrl') ?? (array) Config::get('cashctrl', []);
        $key    = (string) ($stored['api_key'] ?? '');
        if ($this->dao->find('cashctrl') !== null && $key !== '') {
            $key = (string) $this->box->decrypt($key);
        }

        return [
            'organisation'       => (string) ($stored['organisation'] ?? ''),
            'api_key'            => $key,
            'sequence_number_id' => (int) ($stored['sequence_number_id'] ?? 0) ?: null,
        ];
    }

    /**
     * @return array<string, array<string, mixed>> Both sections for the view, without any secret.
     */
    public function overview(): array
    {
        $mail     = $this->mail();
        $smtp     = $mail['smtp'];
        $cashCtrl = $this->cashCtrl();
        $stored   = $this->dao->find('mail');
        $storedCc = $this->dao->find('cashctrl');

        return [
            'mail' => [
                'saved'           => $stored !== null,
                'transport'       => self::transportOf($smtp),
                'from'            => $mail['from'],
                'host'            => (string) ($smtp['host'] ?? ''),
                'port'            => isset($smtp['port']) ? (int) $smtp['port'] : null,
                'encryption'      => (string) ($smtp['encryption'] ?? 'none'),
                'user'            => (string) ($smtp['user'] ?? ''),
                'passSet'         => ($smtp['pass'] ?? '') !== '',
                'tenantId'        => (string) ($smtp['tenant_id'] ?? ''),
                'clientId'        => (string) ($smtp['client_id'] ?? ''),
                'clientSecretSet' => ($smtp['client_secret'] ?? '') !== '',
                // Stored, but not readable any more: the key has changed.
                'secretLost'      => (isset($stored['smtp']['pass']) && ($smtp['pass'] ?? '') === '')
                    || (isset($stored['smtp']['client_secret']) && ($smtp['client_secret'] ?? '') === ''),
            ],
            'cashctrl' => [
                'saved'            => $storedCc !== null,
                'organisation'     => $cashCtrl['organisation'],
                'sequenceNumberId' => $cashCtrl['sequence_number_id'],
                'apiKeySet'        => $cashCtrl['api_key'] !== '',
                'secretLost'       => ($storedCc['api_key'] ?? '') !== '' && $cashCtrl['api_key'] === '',
            ],
        ];
    }

    /**
     * Saves the mail server. An empty secret keeps the current one, but only as long as the server and the account
     * stay the same: otherwise a stored password could be sent to a different server.
     *
     * @param array<string, mixed> $data     `transport`, `from` and, for SMTP, `host`, `port`, `encryption`, `user`,
     *                                       `pass` or `tenantId`, `clientId`, `clientSecret`.
     * @param string|null          $personId Who saves.
     *
     * @throws ValidationException When a value is missing or invalid.
     */
    public function saveMail(array $data, ?string $personId): void
    {
        $transport = self::text($data, 'transport');
        if (!in_array($transport, [self::TRANSPORT_SYSTEM, self::TRANSPORT_PASSWORD, self::TRANSPORT_OAUTH2], true)) {
            throw new ValidationException('transport', 'Bitte eine Versandart wählen');
        }
        $from = self::text($data, 'from');
        if (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('from', 'Bitte eine gültige Absenderadresse eingeben');
        }
        if ($transport === self::TRANSPORT_SYSTEM) {
            $this->dao->save('mail', ['from' => $from, 'smtp' => []], $personId);

            return;
        }

        $host = self::text($data, 'host');
        if (preg_match('/^[A-Za-z0-9.\-]{1,255}$/', $host) !== 1) {
            throw new ValidationException('host', 'Bitte den Namen des Mailservers eingeben');
        }
        $port = filter_var($data['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false) {
            throw new ValidationException('port', 'Bitte einen Port zwischen 1 und 65535 eingeben');
        }
        $encryption = self::text($data, 'encryption');
        if (!in_array($encryption, self::ENCRYPTIONS, true)) {
            throw new ValidationException('encryption', 'Bitte eine Verschlüsselung wählen');
        }
        $smtp    = ['host' => $host, 'port' => $port, 'encryption' => $encryption, 'user' => self::text($data, 'user')];
        $current = $this->mail()['smtp'];
        $same    = static function (array $entered, array $keys) use ($current): bool {
            foreach ($keys as $key) {
                if ((string) ($entered[$key] ?? '') !== (string) ($current[$key] ?? '')) {
                    return false;
                }
            }

            return true;
        };

        if ($transport === self::TRANSPORT_PASSWORD) {
            if ($smtp['user'] !== '') {
                $smtp['pass'] = $this->secret(
                    $data,
                    'pass',
                    $same($smtp, ['host', 'encryption', 'user']) ? (string) ($current['pass'] ?? '') : '',
                    'Bitte das Passwort eingeben'
                );
            }
        } else {
            if ($encryption === 'none' && !in_array($host, ['127.0.0.1', 'localhost'], true)) {
                throw new ValidationException('encryption', 'OAuth2 braucht eine verschlüsselte Verbindung');
            }
            $smtp['auth'] = 'xoauth2';
            foreach (['tenant_id' => 'tenantId', 'client_id' => 'clientId'] as $key => $field) {
                $smtp[$key] = self::text($data, $field);
                if ($smtp[$key] === '') {
                    throw new ValidationException($field, 'Bitte ausfüllen');
                }
            }
            $smtp['client_secret'] = $this->secret(
                $data,
                'clientSecret',
                $same($smtp, ['host', 'encryption', 'tenant_id', 'client_id']) ? (string) ($current['client_secret'] ?? '') : '',
                'Bitte das Client-Secret eingeben'
            );
        }
        $this->dao->save('mail', ['from' => $from, 'smtp' => $smtp], $personId);
    }

    /**
     * Saves the access to CashCtrl. An empty organisation switches the synchronisation off and drops the key; an
     * empty key keeps the current one.
     *
     * @param array<string, mixed> $data     `organisation`, `apiKey`, `sequenceNumberId`.
     * @param string|null          $personId Who saves.
     *
     * @throws ValidationException When a value is missing or invalid.
     */
    public function saveCashCtrl(array $data, ?string $personId): void
    {
        $organisation = self::text($data, 'organisation');
        if ($organisation === '') {
            $this->dao->save('cashctrl', ['organisation' => '', 'api_key' => ''], $personId);

            return;
        }
        if (preg_match('/^[A-Za-z0-9\-]{1,63}$/', $organisation) !== 1) {
            throw new ValidationException('organisation', 'Nur der Name aus https://<name>.cashctrl.com (Buchstaben, Ziffern, -)');
        }
        $number = self::text($data, 'sequenceNumberId');
        if ($number !== '' && preg_match('/^[1-9][0-9]{0,8}$/', $number) !== 1) {
            throw new ValidationException('sequenceNumberId', 'Bitte eine positive Zahl eingeben');
        }
        $key = $this->secret($data, 'apiKey', $this->cashCtrl()['api_key'], 'Bitte den API-Key eingeben');
        $this->dao->save('cashctrl', [
            'organisation'       => $organisation,
            'api_key'            => $key,
            'sequence_number_id' => $number === '' ? null : (int) $number,
        ], $personId);
    }

    /**
     * @param array<string, mixed> $data    Entered values.
     * @param string               $current Secret kept when nothing is entered; empty when it must not be kept.
     *
     * @return string The encrypted secret.
     */
    private function secret(array $data, string $field, string $current, string $missing): string
    {
        $entered = is_string($data[$field] ?? null) ? $data[$field] : '';
        $secret  = $entered !== '' ? $entered : $current;
        if ($secret === '') {
            throw new ValidationException($field, $missing);
        }
        if (!$this->box->isAvailable()) {
            throw new ValidationException($field, 'Zum Verschlüsseln fehlt jwt.secret (mind. 32 Zeichen) in config.php');
        }

        return $this->box->encrypt($secret);
    }

    /** @param array<string, mixed> $smtp */
    private static function transportOf(array $smtp): string
    {
        if (($smtp['host'] ?? '') === '') {
            return self::TRANSPORT_SYSTEM;
        }

        return strtolower((string) ($smtp['auth'] ?? '')) === 'xoauth2' ? self::TRANSPORT_OAUTH2 : self::TRANSPORT_PASSWORD;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return string The trimmed value; control characters would allow to inject commands into the mail dialogue.
     */
    private static function text(array $data, string $field): string
    {
        $value = is_scalar($data[$field] ?? null) ? trim((string) $data[$field]) : '';
        if (preg_match('/[\x00-\x1F\x7F<>]/', $value) === 1) {
            throw new ValidationException($field, 'Ungültige Zeichen');
        }

        return $value;
    }
}
