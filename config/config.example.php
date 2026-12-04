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
    // 'webauthn' => ['rp_id' => 'clubadmin.example.org', 'origin' => 'https://clubadmin.example.org', 'rp_name' => 'Clubadmin'],
    // Einladungslink: Gültigkeit in Stunden (Standard 48) und Adresse der Anwendung für den vollständigen Link
    // 'invitation' => ['ttl_hours' => 48],
    // 'app' => ['url' => 'https://clubadmin.example.org'],
    'debug'     => false,
    'mail_from' => 'club@example.org',
];
