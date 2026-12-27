<?php
/**
 * Configuration template. Copy to config/config.php and adjust, or put the
 * secrets into config/config.local.php (both are ignored by git).
 */

declare(strict_types=1);

return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'clubhuesli',
        'user' => 'clubhuesli',
        'pass' => '',
    ],
    // Cookie path of the application (default '/'); in a subdirectory use its path, e.g. '/clubhuesli/public'.
    // The refresh cookie is then only valid below <path>/api/auth.
    // 'auth' => ['cookie_path' => '/'],
    'jwt' => ['secret' => '<mind. 32 Zeichen, z. B. php -r "echo bin2hex(random_bytes(32));">'],
    'oauth' => [
        'microsoft' => [
            'tenant_id'     => '00000000-0000-0000-0000-000000000000',
            'client_id'     => '00000000-0000-0000-0000-000000000000',
            'client_secret' => '...',
            'redirect_uri'  => 'https://clubadmin.example.org/auth/microsoft/callback',
        ],
    ],
    // Passkeys (optional): fixed domain name and origin; otherwise derived from the host of the request
    // 'webauthn' => ['rp_id' => 'clubadmin.example.org', 'origin' => 'https://clubadmin.example.org', 'rp_name' => 'Clubhüsli'],
    // Invitation link: lifetime in hours (default 48) and address of the application for the full link
    // 'invitation' => ['ttl_hours' => 48],
    // Self-registration of helpers: lifetime of the confirmation link in hours (default 48)
    // 'registration' => ['ttl_hours' => 48, 'consent_version' => '2026-12-17', 'retention_months' => 24],
    // Forgot access: lifetime of the link in minutes (default 30)
    // 'recovery' => ['ttl_minutes' => 30],
    // 'app' => ['url' => 'https://clubadmin.example.org'],
    // Sending mail via SMTP (optional; without 'host' the mail system of the server is used).
    // Locally: python3 bin/smtp_sink.py accepts mails without delivering them (stored in var/mails/).
    // 'smtp' => ['host' => '127.0.0.1', 'port' => 1025, 'encryption' => 'none', 'user' => '', 'pass' => ''],
    // Exchange Online: login with OAuth2 instead of a password (see documentation/setup.md «Mailversand»).
    // 'smtp' => [
    //     'host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'starttls', 'user' => 'info@example.org',
    //     'auth' => 'xoauth2', 'tenant_id' => '', 'client_id' => '', 'client_secret' => '',
    // ],
    // CashCtrl synchronisation (needs a PRO subscription): name of the organisation (https://<name>.cashctrl.com) and the
    // key of an API user. 'sequence_number_id' (optional): number range for new contacts without person number.
    // 'cashctrl' => ['organisation' => 'myorg', 'api_key' => '...'],
    'debug'     => false,
    'mail_from' => 'club@example.org',
    // Callout mails: bin/send_mails.php (cron) sends at most this many per run (default 30)
    // 'mail_batch_size' => 30,

    // Reminder to the helper coordinator: days before the event (default 7), can be overridden per event.
    // 'helper' => ['reminder_days' => 7],
];
