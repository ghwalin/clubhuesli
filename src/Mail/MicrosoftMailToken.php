<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

/**
 * Access token of the application for SMTP with Exchange Online (OAuth2 client credentials flow). The token is kept
 * for the lifetime of the object, so one run of the mail queue asks Microsoft only once.
 */
final class MicrosoftMailToken
{
    private const SCOPE = 'https://outlook.office365.com/.default';

    /** @var callable(string, array<string, string>): array{0: int, 1: string} */
    private $http;

    private ?string $token = null;

    private int $expires = 0;

    /**
     * @param array<string, mixed> $settings The `smtp` section with `tenant_id`, `client_id` and `client_secret`.
     * @param callable|null        $http     POSTs a form to an address and returns status and body; default: cURL.
     */
    public function __construct(private readonly array $settings, ?callable $http = null)
    {
        $this->http = $http ?? self::post(...);
    }

    /**
     * @return string A token that is valid for at least another minute.
     *
     * @throws MailAuthException When the configuration is incomplete or Microsoft refuses the request.
     */
    public function get(): string
    {
        if ($this->token !== null && time() < $this->expires) {
            return $this->token;
        }
        foreach (['tenant_id', 'client_id', 'client_secret'] as $key) {
            if ((string) ($this->settings[$key] ?? '') === '') {
                throw new MailAuthException("OAuth2 ist nicht vollständig konfiguriert (smtp.{$key})");
            }
        }
        [$status, $body] = ($this->http)(
            'https://login.microsoftonline.com/' . rawurlencode((string) $this->settings['tenant_id']) . '/oauth2/v2.0/token',
            [
                'grant_type'    => 'client_credentials',
                'client_id'     => (string) $this->settings['client_id'],
                'client_secret' => (string) $this->settings['client_secret'],
                'scope'         => self::SCOPE,
            ]
        );
        $data = json_decode($body, true);
        if ($status !== 200 || !is_string($data['access_token'] ?? null)) {
            // The first line of the description names the reason (e.g. an expired secret).
            $reason = strtok((string) ($data['error_description'] ?? $data['error'] ?? "HTTP {$status}"), "\r\n");

            throw new MailAuthException("Microsoft stellt kein Token aus: {$reason}");
        }
        $this->token   = $data['access_token'];
        $this->expires = time() + (int) ($data['expires_in'] ?? 3600) - 60;

        return $this->token;
    }

    /**
     * @param array<string, string> $form Form fields.
     *
     * @return array{0: int, 1: string} Status (0 when unreachable) and body.
     */
    private static function post(string $url, array $form): array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($form),
        ]);
        $body   = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        return [$status, is_string($body) ? $body : ''];
    }
}
