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
    // Pfad der Anwendung für die Cookies (Standard '/'); bei Betrieb in einem Unterverzeichnis dessen Pfad, z. B. '/clubhuesli/public'.
    // Das Refresh-Cookie gilt dann nur unter <Pfad>/api/auth.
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
    // Passkeys (optional): fester Domainname und Adresse; sonst vom Host der Anfrage abgeleitet
    // 'webauthn' => ['rp_id' => 'clubadmin.example.org', 'origin' => 'https://clubadmin.example.org', 'rp_name' => 'Clubhüsli'],
    // Einladungslink: Gültigkeit in Stunden (Standard 48) und Adresse der Anwendung für den vollständigen Link
    // 'invitation' => ['ttl_hours' => 48],
    // Selbstregistrierung von Helfern: Gültigkeit des Bestätigungslinks in Stunden (Standard 48)
    // 'registration' => ['ttl_hours' => 48, 'consent_version' => '2026-12-17', 'retention_months' => 24],
    // «Zugang vergessen»: Gültigkeit des Links in Minuten (Standard 30)
    // 'recovery' => ['ttl_minutes' => 30],
    // 'app' => ['url' => 'https://clubadmin.example.org'],
    // E-Mail-Versand über SMTP (optional; ohne 'host' wird das Mailsystem des Servers genutzt).
    // Lokal: python3 bin/smtp_sink.py nimmt Mails an, ohne sie zu versenden (Ablage in var/mails/).
    // 'smtp' => ['host' => '127.0.0.1', 'port' => 1025, 'encryption' => 'none', 'user' => '', 'pass' => ''],
    'debug'     => false,
    'mail_from' => 'club@example.org',
    // Mails der Ausschreibungen: bin/send_mails.php (Cron) versendet pro Lauf höchstens so viele (Standard 30)
    // 'mail_batch_size' => 30,

    // Erinnerung an die Helferkoordinatorin: Tage vor dem Anlass (Standard 7), pro Anlass überschreibbar.
    // 'helper' => ['reminder_days' => 7],
];
