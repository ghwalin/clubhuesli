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
    // Yearly data check: persons send changes of their data to this address
    // 'data_check' => ['contact' => 'geschaeftsstelle@chilis.ch'],
    // The mail server and CashCtrl are set up by the admin in the application («Einstellungen») and stored in the
    // database; passwords and keys are encrypted with a key derived from jwt.secret (after changing it, enter them again).
    // Locally: python3 bin/smtp_sink.py accepts mails without delivering them (server 127.0.0.1, port 1025, no encryption).
    'debug'     => false,
    // Callout mails: bin/send_mails.php (cron) sends at most this many per run (default 30)
    // 'mail_batch_size' => 30,
    // bin/notify.php (cron, daily) deletes sent mails from the queue after this many days
    // 'mail_retention_days' => 30,
    // … and failed mails after this many days
    // 'mail_failed_retention_days' => 90,

    // Reminder to the helper coordinator: days before the event (default 7), can be overridden per event.
    // 'helper' => ['reminder_days' => 7],
];
