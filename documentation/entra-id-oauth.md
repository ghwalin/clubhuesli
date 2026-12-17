# Einrichtung: Anmeldung mit Microsoft Entra ID (OAuth 2.0 / OpenID Connect)

Diese Anleitung beschreibt, wie die Schaltfläche «Mit Chilis-Konto anmelden» (Microsoft) eingerichtet wird.
Anforderungen: siehe `../specifications/userstories/3_done/Benutzer_authentifizieren.md`.

## Ablauf

1. Die Person klickt auf der Anmeldeseite auf **«Mit Chilis-Konto anmelden»** → `GET /auth/microsoft/login`.
2. Das Backend erzeugt `state`, `nonce` und einen PKCE-`code_verifier` (in einem signierten, kurzlebigen `HttpOnly`-Cookie gespeichert, ohne Session) und leitet zu Entra ID weiter.
3. Die Person authentifiziert sich bei Microsoft.
4. Microsoft leitet zurück auf `GET /auth/microsoft/callback?code=…&state=…`.
5. Das Backend prüft `state`, tauscht den `code` (mit `code_verifier` und Client Secret) gegen ein ID-Token, validiert Signatur, `iss`, `aud`, `exp` und `nonce`.
6. Die E-Mail-Adresse aus dem ID-Token wird mit der E-Mail-Adresse im Personenprofil verglichen (Gross-/Kleinschreibung egal):
   - **genau ein Treffer** → Anmeldung, Access- und Refresh-Token werden ausgestellt; `externalId` (`oid`) und `lastLoginAt` werden gespeichert.
   - **kein oder mehrere Treffer** → keine Anmeldung, Hinweis «Bitte wende dich an die Geschäftsstelle».
   - Konto `gesperrt` → keine Anmeldung.

> Die Zuordnung funktioniert nur, wenn die E-Mail-Adresse im Profil der Person mit der Entra-ID-Adresse (UPN bzw. `email`) übereinstimmt. Die Geschäftsstelle muss sie entsprechend pflegen.

## 1. App-Registrierung in Entra ID

Voraussetzung: Rolle *Application Administrator* (oder höher) im Microsoft-Entra-Mandanten.

1. [Entra Admin Center](https://entra.microsoft.com) → **Identität → Anwendungen → App-Registrierungen → Neue Registrierung**.
2. **Name:** `Clubadmin`.
3. **Unterstützte Kontotypen:** *Nur Konten in diesem Organisationsverzeichnis* (Single-Tenant).
4. **Umleitungs-URI:** Plattform **Web**, z. B.
   - Produktion: `https://clubadmin.example.org/auth/microsoft/callback`
   - Entwicklung: `http://localhost/clubhuesli/public/auth/microsoft/callback`
   (Entra ID erlaubt `http` nur für `localhost`.)
5. **Registrieren** klicken.
6. Auf der Übersichtsseite notieren:
   - **Anwendungs-(Client-)ID** → `client_id`
   - **Verzeichnis-(Mandanten-)ID** → `tenant_id`

## 2. Client Secret erstellen

1. **Zertifikate & Geheimnisse → Neuer geheimer Clientschlüssel**.
2. Beschreibung `Clubadmin`, Ablauf gemäss Richtlinie (max. 24 Monate).
3. Den **Wert** sofort kopieren; er wird nur einmal angezeigt → `client_secret`.
4. Ablaufdatum im Kalender vermerken. Nach Ablauf funktioniert die Anmeldung nicht mehr, bis ein neues Secret hinterlegt ist.

## 3. API-Berechtigungen

**API-Berechtigungen → Berechtigung hinzufügen → Microsoft Graph → Delegierte Berechtigungen**:

| Berechtigung | Zweck |
|---|---|
| `openid` | OpenID-Connect-Anmeldung |
| `profile` | Name der Person |
| `email` | E-Mail-Adresse |

Es sind keine weiteren Berechtigungen nötig. Optional **Administratorzustimmung erteilen**, damit Benutzer keinen Zustimmungsdialog sehen.

## 4. E-Mail-Claim sicherstellen

Das ID-Token enthält den Claim `email` nicht für jedes Konto (z. B. Konten ohne Postfach). Deshalb:

1. **Tokenkonfiguration → Optionalen Anspruch hinzufügen → Tokentyp: ID** → `email` und `upn` wählen (bei der Rückfrage die Graph-Berechtigung `email` bestätigen).
2. Das Backend verwendet in dieser Reihenfolge: `email`, `preferred_username`, `upn`.

## 5. Zugriff auf Mitglieder beschränken (empfohlen)

Standardmässig können sich alle Benutzer des Mandanten anmelden. Zusätzlich greift die Zuordnung per E-Mail (nicht bekannte Personen werden abgewiesen). Für eine Vorabsperre:

1. **Unternehmensanwendungen → Clubadmin → Eigenschaften → Zuweisung erforderlich? = Ja**.
2. **Benutzer und Gruppen** → Personen oder eine Gruppe zuweisen.

## 6. Konfiguration der Applikation

`config/config.example.php` nach `config/config.local.php` kopieren (nicht im Git) und ausfüllen:

```php
<?php return [
    'db'  => ['host' => 'localhost', 'name' => 'clubhuesli', 'user' => 'clubhuesli', 'pass' => '...'],
    'jwt' => ['secret' => '<mind. 32 Zeichen, z. B. php -r "echo bin2hex(random_bytes(32));">'],
    'oauth' => [
        'microsoft' => [
            'tenant_id'     => '00000000-0000-0000-0000-000000000000',
            'client_id'     => '00000000-0000-0000-0000-000000000000',
            'client_secret' => '...',
            'redirect_uri'  => 'https://clubadmin.example.org/auth/microsoft/callback',
        ],
    ],
];
```

Datenbank: `database/schema.sql` einspielen (Tabellen `person`, `account`, `user_role`, `refresh_token`).
Lokal starten: `php -S localhost:8000 -t public public/index.php` (benötigt `composer install` für den Autoloader und die PHP-Erweiterungen `pdo_mysql`, `curl`, `openssl`).

Implementierte Endpunkte:

| Endpunkt | Zweck |
|---|---|
| `GET /auth/microsoft/login[?return=/pfad]` | Weiterleitung zu Entra ID (Code Flow + PKCE, `state`, `nonce`) |
| `GET /auth/microsoft/callback` | Code-Tausch, ID-Token-Prüfung, Zuordnung per E-Mail, Weiterleitung auf `/views/login-complete.html#refresh_token=…` |
| `POST /auth/refresh` | Neues Access-Token (2 Min.) und rotiertes Refresh-Token (30 Tage) |
| `POST /auth/logout` | Refresh-Token-Familie widerrufen |
| `GET /me` | Geschützt (Bearer-Token), `401` ohne gültiges Token |

Es wird kein Konto automatisch angelegt: Die Person muss ein Konto (Rolle) haben, also mindestens eine Rolle in der Tabelle `person_role`. Beim ersten Login wird die Entra-ID-`oid` in `person.external_id` gespeichert; danach gilt die `oid` als Schlüssel, und ein anderes Microsoft-Konto kann dieses Konto nicht übernehmen.

Abgeleitete Endpunkte (v2.0):

| Zweck | URL |
|---|---|
| Authorize | `https://login.microsoftonline.com/{tenant_id}/oauth2/v2.0/authorize` |
| Token | `https://login.microsoftonline.com/{tenant_id}/oauth2/v2.0/token` |
| Schlüssel (JWKS) | `https://login.microsoftonline.com/{tenant_id}/discovery/v2.0/keys` |
| Issuer | `https://login.microsoftonline.com/{tenant_id}/v2.0` |

Die `redirect_uri` muss **exakt** mit der in Entra ID registrierten übereinstimmen.

## 7. Test

1. Person mit Entra-ID-E-Mail-Adresse im System erfassen (E-Mail identisch zum UPN).
2. Anmeldeseite öffnen, «Mit Chilis-Konto anmelden» klicken, anmelden → Weiterleitung in die Applikation.
3. Negativtest: mit einem Konto ohne passende Person → Hinweis an die Geschäftsstelle, keine Sitzung.

## Fehlersuche

| Meldung | Ursache / Lösung |
|---|---|
| `AADSTS50011` redirect URI mismatch | `redirect_uri` stimmt nicht mit der Registrierung überein (Schema, Host, Pfad, Slash). |
| `AADSTS7000215` invalid client secret | Falscher Wert (statt Secret-ID kopiert) oder Secret abgelaufen. |
| `AADSTS700016` application not found | `client_id`/`tenant_id` falsch, oder Single-Tenant-App wird mit fremdem Konto verwendet. |
| `AADSTS50105` user not assigned | «Zuweisung erforderlich» aktiv, Benutzer nicht zugewiesen. |
| Anmeldung ok, aber «nicht zugeordnet» | E-Mail im Profil weicht vom UPN/`email` ab, ist doppelt vorhanden oder fehlt im ID-Token (Abschnitt 4). |

## Sicherheit

- Authorization Code Flow mit PKCE, `state` und `nonce` prüfen; ID-Token-Signatur gegen JWKS validieren.
- Client Secret nur serverseitig, nie im Frontend oder im Git.
- Ausschliesslich HTTPS (ausser `localhost`).
- Zuordnung nur anhand der E-Mail aus dem **signierten** ID-Token, nie aus Request-Parametern.
- Anmeldungen und Fehlschläge loggen, ohne Tokens.
