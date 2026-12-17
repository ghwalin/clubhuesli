---
name: Zustandslose Authentifizierung mit JWT
about: Serverseitige PHP-Session durch Access- und Refresh-Token ersetzen (RESTful)
title: "[Story] Zustandslose_Authentifizierung_JWT"
labels: ["user-story"]
assignees: []
---
## 📖 User Story

**Als** Betreiber der Applikation
**möchte ich** auf serverseitige Sessions verzichten und stattdessen kurzlebige Access-Token mit rotierenden Refresh-Token einsetzen,
**damit** die API zustandslos und echt RESTful ist und Anmeldungen kontrolliert erneuert und widerrufen werden können.

> **Status (17.12.2026):** Alle fünf Etappen umgesetzt. Etappe 1: `Jwt` (HS256), Header `Authorization: Bearer` (`Request::getBearerToken`), `Session::authenticateBearer` und `accessToken()`; Passwort- und Passkey-Login liefern `accessToken` und `expiresIn`; ein ungültiger Token macht die Anfrage anonym, auch bei vorhandener Session; Tests `tests/unit/JwtTest.php`, `BearerAuthTest.php`. Die Session läuft parallel weiter.
>
> **Etappe 2 umgesetzt:** Passkey-Challenges liegen in `auth_challenge` (einmal verwendbar, 5 Minuten, Zweck und Person geprüft, höchstens 30 offene pro IP-Adresse, `429`); das Gerät schickt die Challenge ohnehin in `clientDataJSON` zurück, daher ist sie selbst der Schlüssel und die Schnittstelle bleibt unverändert. Der Microsoft-Versuch (`state`, `nonce`, PKCE) liegt in einem signierten `HttpOnly`-Cookie `ms_attempt` (10 Minuten, wird beim Callback gelöscht), Pfad aus `auth.cookie_path`. `Session::put`/`pull` werden nicht mehr benutzt (Entfernen in Etappe 5). Szenarien 9 und 10 sind erfüllt.
>
> **Etappe 3 umgesetzt:** Tabelle `refresh_token` (nur SHA-256, Familie, Rotation, 10 Tage gleitend), `RefreshTokenService`, `POST /auth/refresh`, `POST /auth/logout` (widerruft die Familie des Geräts) und `POST /auth/logout/all`. Jede Anmeldung (Passwort, Passkey, Microsoft, Einladung, Registrierung) und jede Zugangsdaten-Änderung setzt das Cookie `refresh_token` (`HttpOnly`, `Secure`, `SameSite=Strict`, Pfad `<auth.cookie_path>/api/auth`) und liefert den Access-Token; der Kernel hängt beides an (`ApiKernel::withTokens`). CSRF-Schutz über den Header `X-Requested-With` und eine Prüfung des `Origin`. Wiederverwendung (nach mehr als 15 Sekunden) widerruft die Familie und erscheint im Protokoll (`token_reuse`, `logout_all`; `audit_log.kind` ist erweitert).
>
> **Etappe 4 umgesetzt:** `public/js/api.js` hält den Access-Token nur im Speicher und sendet ihn als `Authorization: Bearer`; bei `401` (und 30 Sekunden vor Ablauf) erneuert ein einziger gemeinsamer Aufruf `auth/refresh`, bei mehreren Tabs nacheinander über Web Locks, dann wird die Anfrage einmal wiederholt. Der Seitenstart ersetzt `auth/me` durch `restore()` (Refresh-Cookie; solange es Sessions gibt, fällt es auf `auth/me` zurück). Endet die Anmeldung, geht die App zur Anmeldeseite und danach zurück zur gemerkten Seite; andere Tabs erfahren es über `BroadcastChannel`. Profil → Zugangsdaten → «Geräte» hat die Schaltfläche «Auf allen Geräten abmelden». Browser-Test: `tests/behat/ui/anmeldung_token.feature` (UI-Suite 58 Szenarien grün). 
>
> **Etappe 5 umgesetzt (Abschluss):** `Session` ist zustandslos (kein `session_start`, kein Session-Cookie, kein `$_SESSION`, `put`/`pull` entfernt); die Identität kommt nur aus dem Bearer-Token oder dem Login des laufenden Requests. Ein Login ohne gültiges `jwt.secret` bricht mit `500` ab; ein Fehler beim Ausstellen des Refresh-Tokens stoppt den Login nicht mehr stillschweigend. Der Fallback auf `auth/me` im Frontend und `api.me()` sind entfernt. Alle angemeldeten Personen müssen sich beim Einspielen einmal neu anmelden.

## 🧭 Kontext & Hintergrund

Heute hält die Klasse `src/Http/Session.php` die Anmeldung (Benutzer-ID, Anmeldeart, Anmeldezeit) und kurzlebigen Server-Zustand (Passkey-Challenge, Microsoft-`state`/`nonce`/PKCE). Die Rollen werden bei jedem Request aus der Datenbank gelesen, und geänderte Zugangsdaten beenden die Sitzung (`credentials_changed_at`). Diese Konzepte bleiben, sie wandern nur in Token und Tabellen.

- Schätzung: 5 bis 8 Personentage (plus rund 0,5 Tage für «Auf allen Geräten abmelden»), in fünf Etappen auslieferbar.
- Ersetzt die Szenarien 7 und 8 aus [Benutzer_authentifizieren](Benutzer_authentifizieren.md).
- Verwandte Stories: [Benutzer_authentifizieren](Benutzer_authentifizieren.md), [Benutzerrollen_zuweisen](Benutzerrollen_zuweisen.md)

### Entscheide (17.12.2026)

| Punkt | Entscheid |
|---|---|
| Access-Token | gültig **10 Minuten**, nur im Speicher der Anwendung, im Header `Authorization: Bearer` |
| Refresh-Token | **10 Tage gleitend** ab dem letzten Zugriff (jede Erneuerung verlängert), rotierend, `HttpOnly`-Cookie |
| Toleranzfenster | **15 Sekunden**: Wird ein eben rotiertes Refresh-Token nochmals vorgelegt (z. B. zweiter Tab), gilt das nicht als Wiederverwendung |
| Challenge und Einmaligkeit | Passkey-Challenges in der Datenbank (Tabelle `auth_challenge`), **einmal verwendbar**, 5 Minuten gültig (Variante B) |
| Cookie-Pfad | **konfigurierbar** (`auth.cookie_path`), damit die App auch in einem Unterverzeichnis läuft |
| Abmelden überall | **Ja**: Schaltfläche «Auf allen Geräten abmelden» im Profil |
| JWT-Umsetzung | **HS256 selbst** (rund 60 Zeilen, keine neue Abhängigkeit) |

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Anmelden liefert Access- und Refresh-Token
    - **Gegeben** ich melde mich mit Passwort, Passkey, Microsoft, Einladungs- oder Registrierungslink an,
    - **Wenn** die Anmeldung gelingt,
    - **Dann** erhalte ich einen Access-Token (10 Minuten) in der Antwort und ein Refresh-Token als `HttpOnly`-, `Secure`-, `SameSite`-Cookie mit dem konfigurierten Pfad,
    - **Und** es wird keine PHP-Session gestartet.

- [x] **Szenario 2:** Anfragen mit Access-Token
    - **Gegeben** ich habe einen gültigen Access-Token,
    - **Wenn** ich eine geschützte Funktion aufrufe,
    - **Dann** wird ich über den Header erkannt; Rollen und Aktivstatus werden weiterhin bei jedem Request aus der Datenbank gelesen,
    - **Und** ein Token, der vor einer Änderung der Zugangsdaten (Passwort, Passkey) ausgestellt wurde, ist ungültig (`credentials_changed_at`),
    - **Und** ohne oder mit ungültigem Token antwortet die API mit `401`.

- [x] **Szenario 3:** Sitzung erneuern *(ersetzt Szenario 7 aus Benutzer_authentifizieren)*
    - **Gegeben** mein Access-Token ist abgelaufen und mein Refresh-Token ist gültig,
    - **Wenn** die Applikation `POST /auth/refresh` aufruft,
    - **Dann** wird das Refresh-Token aus dem Cookie mit CSRF-Schutz geprüft, ein neuer Access-Token ausgestellt und das Refresh-Token rotiert (neues Cookie, Ablauf wieder 10 Tage ab jetzt),
    - **Und** die Applikation wiederholt die ursprüngliche Anfrage einmal; beim Seitenstart ersetzt der Refresh den Aufruf von `auth/me`.

- [x] **Szenario 4:** Sitzung abgelaufen *(ersetzt Szenario 8 aus Benutzer_authentifizieren)*
    - **Gegeben** mein Refresh-Token ist abgelaufen (10 Tage ohne Zugriff), widerrufen oder ungültig,
    - **Wenn** ich eine Funktion nutze,
    - **Dann** werde ich zur Anmeldeseite geleitet und nach der Anmeldung zur ursprünglichen Seite zurückgeführt,
    - **Und** das Refresh-Cookie wird gelöscht.

- [x] **Szenario 5:** Wiederverwendung erkennen
    - **Gegeben** ein bereits rotiertes Refresh-Token wird mehr als 15 Sekunden nach der Rotation erneut vorgelegt,
    - **Wenn** `POST /auth/refresh` aufgerufen wird,
    - **Dann** wird die ganze Token-Familie widerrufen und die Anfrage mit `401` abgewiesen,
    - **Und** der Vorfall erscheint im Protokoll (`audit_log`).

- [x] **Szenario 6:** Toleranzfenster bei mehreren Tabs
    - **Gegeben** zwei Tabs erneuern gleichzeitig mit demselben Refresh-Token,
    - **Wenn** das zweite Token innerhalb von 15 Sekunden nach der Rotation vorgelegt wird,
    - **Dann** erhält es ein weiteres gültiges Refresh-Token derselben Familie (das erste Token lässt sich nicht nochmals ausgeben, es ist nur als Hash gespeichert) und die Familie bleibt bestehen.

- [x] **Szenario 7:** Abmelden
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich mich abmelde,
    - **Dann** wird die Token-Familie widerrufen, das Cookie gelöscht und der Access-Token im Speicher verworfen,
    - **Und** ein abgemeldetes Refresh-Token lässt sich nicht mehr erneuern.

- [x] **Szenario 7a:** Auf allen Geräten abmelden 
    - **Gegeben** ich bin angemeldet und im Profil,
    - **Wenn** ich «Auf allen Geräten abmelden» wähle,
    - **Dann** werden alle Token-Familien meines Kontos widerrufen und ich werde ebenfalls abgemeldet,
    - **Und** die Access-Token anderer Geräte laufen spätestens nach 10 Minuten ab, die Anmeldung kann nicht mehr erneuert werden; der Vorgang erscheint im Protokoll (`audit_log`).

- [x] **Szenario 8:** Passwort ändern behält die eigene Sitzung
    - **Gegeben** ich ändere mein Passwort oder meine Passkeys,
    - **Wenn** die Änderung gespeichert ist,
    - **Dann** erhalte ich neue Token, alle anderen Token-Familien meines Kontos sind widerrufen.

- [x] **Szenario 9:** Passkey-Challenge einmalig
    - **Gegeben** ich starte eine Passkey-Anmeldung oder -Registrierung,
    - **Wenn** der Server die Challenge ausstellt,
    - **Dann** wird sie in `auth_challenge` (Challenge als Schlüssel, Zweck, Ablauf nach 5 Minuten, bei der Registrierung die Person) gespeichert; das Gerät liefert sie in `clientDataJSON` zurück, eine zusätzliche ID ist nicht nötig,
    - **Und** beim Abschluss wird die Zeile gelöscht; eine zweite Verwendung, eine abgelaufene oder eine für einen anderen Zweck ausgestellte Challenge wird abgewiesen,
    - **Und** `POST /auth/passkey/options` ist pro IP-Adresse begrenzt (`429`), abgelaufene Zeilen löscht `bin/notify.php`.

- [x] **Szenario 10:** Microsoft-Anmeldung ohne Session
    - **Gegeben** ich starte die Anmeldung mit Microsoft,
    - **Wenn** der Server `state`, `nonce` und PKCE-Verifier ausstellt,
    - **Dann** liegen sie in einem kurzlebigen, signierten `HttpOnly`-Cookie (10 Minuten), nicht in einer Session,
    - **Und** die Rückkehr prüft `state` und `nonce`; die Einmaligkeit sichert der Autorisierungscode von Microsoft.

- [x] **Szenario 11:** Umstellung
    - **Gegeben** die Umstellung wird eingespielt,
    - **Wenn** angemeldete Personen die Seite danach öffnen,
    - **Dann** müssen sie sich einmal neu anmelden (angekündigt),
    - **Und** `Session.php`, der Session-Cookie und die Session-Konfiguration sind entfernt.

## 🔧 Technische Hinweise

- **Token:** JWT mit HS256 und `jwt.secret` aus der Config (mind. 32 Zeichen); Claims `sub` (Person), `iat`, `exp`, `method` (password/passkey/microsoft) und `login_at` für die «frische» Anmeldung (`hasFreshStrongLogin`, 5 Minuten). Eigene, kleine HS256-Umsetzung (`hash_hmac`, `hash_equals`, Algorithmus fest auf HS256, `alg: none` wird abgewiesen); keine zusätzliche Bibliothek.
- **Fassade:** `Session` wird zur zustandslosen «aktuellen Identität» aus dem Bearer-Token; `getCurrentUser`, `requireUser`, `requireRole` behalten ihre Signatur, die Controller ändern sich kaum.
- **Tabelle `refresh_token`:** `id`, `family_id`, `person_id`, `token_hash` (SHA-256, nie der Klartext), `created_at`, `expires_at`, `rotated_at`, `revoked_at`; Aufräumen in `bin/notify.php`.
- **Tabelle `auth_challenge`:** `challenge` (Primärschlüssel), `purpose` (login/register), `person_id` (nullable), `ip_hash` (SHA-256, nie die Adresse), `expires_at`.
- **Cookie:** `Secure`, `HttpOnly`, `SameSite=Strict`, Pfad aus `auth.cookie_path` (Standard: Pfad der API + `/auth`). `POST /auth/refresh` und `/auth/logout` prüfen CSRF (Header `X-Requested-With` und `Origin`).
- **Frontend (`public/js/api.js`):** Access-Token nur im Speicher, bei `401` genau ein Refresh und Wiederholung; mehrere gleichzeitige Anfragen teilen sich einen Refresh-Aufruf; mehrere Tabs über `BroadcastChannel` oder Web Locks.
- **Voraussetzung:** Content-Security-Policy ohne Inline-Script, sonst schützt die Trennung der Token wenig.
- **Etappen:** (1) Fassade und Bearer-Header, Sessions laufen parallel; (2) Challenge und Microsoft-State ohne Session; (3) `refresh_token` und Endpunkte; (4) Frontend; (5) Sessions entfernen, Doku nachführen.
- **Tests:** Die Behat-Steps und 41 Stellen mit `new Session(...)` laufen über eine Test-Fassade; neue Szenarien decken Refresh, Rotation, Wiederverwendung, Ablauf, Logout, Passwortwechsel und die Einmaligkeit der Challenge ab.
- **DB-Änderung:** Die neuen Tabellen müssen von einem DB-Administrator angelegt werden.

## ❓ Offene Fragen

- [x] Braucht es «auf allen Geräten abmelden»? → **Ja**, als Schaltfläche im Profil (Szenario 7a).
- [x] `firebase/php-jwt` oder HS256 selbst? → **HS256 selbst.**
