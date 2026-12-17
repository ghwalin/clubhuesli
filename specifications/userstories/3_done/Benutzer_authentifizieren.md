---
name: Benutzer authentifizieren
about: Anmeldung an der Applikation per Organisationskonto, Passkey oder Passwort
title: "[Story] Benutzer_authentifizieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (17.12.2026):** Abgeschlossen; die Sitzungen laufen über die Token der Story [Zustandslose_Authentifizierung_JWT](Zustandslose_Authentifizierung_JWT.md).
>
> **Status (Sprint 3):** Neu umgesetzt und getestet (`tests/behat/features/login.feature`, `tests/unit/PersonApiTest.php`): Der Name wird bei der Passwort-Anmeldung immer verlangt (Szenarien 4, 4a, 5a; `POST /auth/identify` antwortet immer mit `name`), die Sperre nach 3 Fehlversuchen mit 5, 10, 20 … Minuten bis höchstens 24 Stunden (Szenario 6; `429` mit der Wartezeit) und Passkey oder Microsoft für Admin und Geschäftsstelle mit 14 Tagen Frist für das Passwort (Szenarien 13, 13a). Datenbank: `database/migrate_login_security.sql`. Szenario 13a ist vollständig umgesetzt: Das Profil nennt die Frist für die Passkey-Einrichtung (`passkeyRequiredUntil`), und ein Admin setzt den Zugang eines anderen Admins zurück (`POST /persons/{id}/access/reset`, Tab «Rollen»; Protokoll im Error-Log, Mail an die Person; `login.feature`, `rollen.feature`, `ui/profil.feature`, `ui/rollen.feature`). Zurückgestellt: Refresh-Token (7, 8). Offen: Rate-Limiting pro IP und die Protokollierung der Anmeldungen.
>
> **Status (Sprint 2):** In Arbeit. Umgesetzt und getestet sind die Szenarien 1, 2, 3, 4, 4a, 5, 10 und 11, umgesetzt (ohne eigenen Test) Szenario 9 (`tests/behat/features/login.feature`, `tests/behat/ui/login.feature`, `tests/unit/MicrosoftOAuthTest.php`, Passkey: `tests/unit/ProfileApiTest.php`, `tests/unit/WebAuthnTest.php`, `tests/behat/ui/profil.feature`). Neu umgesetzt und getestet (`tests/behat/features/login.feature`): Szenario 5a (unbekannte E-Mail-Adresse führt ebenfalls zur Frage nach dem Namen) und Szenario 12 (Anmeldung ohne Rolle, Basiszugang). Offen: Szenario 6 (Sperre nach Fehlversuchen), 7 und 8 (Refresh-Token: heute gilt eine PHP-Session).

## 📖 User Story

**Als** Person mit einem Benutzerkonto (Admin, Coach, Spielerin, Eltern/Helfer, Geschäftsstelle)
**möchte ich** mich auf eine für mich passende Art anmelden können (Organisationskonto, Passkey oder E-Mail-Adresse und Passwort),
**damit** ich sicher auf meine Daten und Funktionen zugreifen kann und andere Personen keinen Zugriff darauf haben.

## 🧭 Kontext & Hintergrund

Nicht alle Personen im Club haben dasselbe Konto. Personen mit einem Konto der Organisation (Chilis) melden sich über Microsoft an. Alle anderen (z. B. Spielerinnen, Eltern, Freunde) brauchen eine Alternative, die ohne Organisationskonto funktioniert. Primär ist dafür der Passkey vorgesehen, Passwort ist der Backup-Weg. Nach der Authentifizierung ermittelt das System die Rollen der Person und schränkt Daten und Funktionen entsprechend ein.

**Jede natürliche Person ist ein potenzieller Benutzer.** Es gibt keine eigene Benutzertabelle: Das Konto ist Teil der Person (Passwort, Microsoft-Verknüpfung, Status) und entsteht, sobald die Person **ein Passwort** (über den Einladungslink, siehe [Story] [Konto_per_Einladung_aktivieren](Konto_per_Einladung_aktivieren.md)) oder eine **Microsoft-Verknüpfung** hat — eine Rolle ist dafür **nicht** nötig. Ein Konto ohne Rolle hat einen **Basiszugang**: eigene Personalien bearbeiten und die eigenen Gruppenzuordnungen lesen (Szenario 12). Alles Weitere steuern die Rollen (siehe [Story] Benutzerrollen_zuweisen). Die E-Mail-Adresse einer Person ist nicht eindeutig, weil Familien sich eine Adresse teilen (Vater, Mutter und Kinder können dieselbe Adresse haben). Eine Anmeldung wird deshalb durch E-Mail-Adresse **und** Name bestimmt, sobald die Adresse nicht eindeutig ist.

Die Anmeldung läuft in Schritten:

1. Entweder **«Mit Chilis-Konto anmelden»** (für alle mit einer E-Mail-Adresse @chilis.ch, Anmeldung über Microsoft) oder die E-Mail-Adresse eingeben. Beide Möglichkeiten stehen auf der Anmeldeseite nebeneinander.
2. Bei der Anmeldung mit Passwort **gibt die Person immer ihren Namen ein** (Vor- und Nachname), auch wenn die E-Mail-Adresse nur einem Konto gehört oder unbekannt ist. So lassen sich eindeutige, gemeinsame und unbekannte Adressen nicht unterscheiden (Szenarien 4, 4a und 5a). Es gibt keine Auswahlliste der Profile, weil eine Liste zeigen würde, welche Personen sich eine Adresse teilen.
3. **Passwort** eingeben.

Die Schritte 2 und 3 entfallen bei «Mit Chilis-Konto anmelden». Der Passkey funktioniert ähnlich wie Microsoft: Die Person wird durch den Passkey erkannt und gibt weder E-Mail-Adresse noch Passwort ein.

Für Eltern, die für ihre Kinder handeln (z. B. Training zu- oder absagen), und für Kinder, die das selbst tun, gibt es **kein gemeinsames Konto**: Jede Person meldet sich als sie selbst an. Wer für wen handeln darf, ergibt sich aus der Erziehungsberechtigung (nur bei Minderjährigen) und wird pro Funktion geprüft (z. B. Zusage zum Training: die Person selbst oder ein Elternteil; Helfereinsatz: nur in eigenem Namen).

- Epic: Benutzerverwaltung & Berechtigungen
- Verwandte Stories:
  - [Story] Natürliche_Personen_verwalten (Zuordnung Konto ↔ Person)
  - [Story] [Konto_per_Einladung_aktivieren](Konto_per_Einladung_aktivieren.md) (Passwort erstmals anlegen)
  - [Story] Passkey_und_Passwort_verwalten (Zurücksetzen, Benachrichtigungen)
  - [Story] Eigenes_Profil_bearbeiten (E-Mail-Adresse, Passwort und Passkeys selbst ändern)
  - [Story] Benutzerrollen_zuweisen

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Anmeldung mit Organisationskonto
    - **Gegeben** ich habe ein Chilis-Konto und bin dem System als Person mit Konto bekannt,
    - **Wenn** ich auf der Anmeldeseite die Schaltfläche «Mit Chilis-Konto anmelden» (Entra ID, OAuth 2.0) wähle und mich beim Identitätsanbieter erfolgreich authentifiziere,
    - **Dann** bin ich angemeldet und sehe die Funktionen meiner Rollen. Beim ersten Login wird das Microsoft-Konto über die E-Mail-Adresse zugeordnet (nur wenn genau ein Konto sie hat) und die Objekt-ID (`oid`) gespeichert; danach gilt die `oid` als Schlüssel, auch wenn sich die E-Mail-Adresse ändert.

- [x] **Szenario 2:** Organisationskonto ohne Zuordnung
    - **Gegeben** ich authentifiziere mich erfolgreich bei Microsoft,
    - **Wenn** die E-Mail-Adresse aus Entra ID bei keinem Konto im System hinterlegt ist, bei mehreren Konten gleichzeitig hinterlegt ist, oder das Konto bereits mit einem anderen Microsoft-Konto verknüpft ist,
    - **Dann** werde ich nicht angemeldet und erhalte den Hinweis, mich an die Geschäftsstelle zu wenden.

- [x] **Szenario 3:** Anmeldung mit Passkey
    - **Gegeben** ich habe einen Passkey für mein Konto registriert,
    - **Wenn** ich «Mit Passkey anmelden» wähle und die Prüfung auf meinem Gerät bestätige (Biometrie, PIN oder Sicherheitsschlüssel),
    - **Dann** bin ich angemeldet, ohne E-Mail-Adresse und Passwort einzugeben.

- [x] **Szenario 4:** Anmeldung mit E-Mail-Adresse, Name und Passwort *(Änderung: der Name wird immer verlangt)*
    - **Gegeben** ich habe ein Konto mit Passwort (auch wenn meine E-Mail-Adresse von keinem anderen Konto verwendet wird) und bin kein Admin und nicht in der Geschäftsstelle,
    - **Wenn** ich meine E-Mail-Adresse, meinen Namen (Vor- und Nachname, Gross-/Kleinschreibung egal) und das richtige Passwort eingebe,
    - **Dann** bin ich angemeldet. Der Schritt «Name» entfällt nicht, damit eindeutige, gemeinsame und unbekannte Adressen gleich aussehen. *(Bisher entfiel der Name bei einer eindeutigen Adresse.)*

- [x] **Szenario 4a:** Gemeinsame E-Mail-Adresse *(gleicher Ablauf wie Szenario 4; es gibt keine Auswahlliste)*
    - **Gegeben** mehrere Personen (z. B. eine Familie, auch ein Kind mit der Adresse der Eltern) haben ein Konto mit derselben E-Mail-Adresse,
    - **Wenn** ich E-Mail-Adresse, Namen und mein eigenes Passwort eingebe,
    - **Dann** bin ich als diese Person angemeldet. Das Passwort einer anderen Person funktioniert nicht.

- [x] **Szenario 5:** Falsche Zugangsdaten
    - **Gegeben** ich bin auf der Anmeldeseite,
    - **Wenn** ich ungültige Zugangsdaten eingebe (unbekannte E-Mail-Adresse, falscher Name oder falsches Passwort),
    - **Dann** erscheint dieselbe allgemeine Fehlermeldung («E-Mail-Adresse oder Passwort ist falsch»), die nicht verrät, ob das Konto existiert.

- [x] **Szenario 5a:** Unbekannte E-Mail-Adresse *(Änderung: der Name wird bei der Passwort-Anmeldung bei jeder Adresse verlangt)*
    - **Gegeben** ich gebe eine E-Mail-Adresse ein, die kein Konto verwendet,
    - **Wenn** ich den Schritt bestätige,
    - **Dann** werde ich — wie bei jeder anderen Adresse — nach meinem Namen gefragt und erst nach der Eingabe des Passworts mit der allgemeinen Fehlermeldung abgewiesen. So lässt sich durch Raten von Adressen nicht erkennen, ob eine Adresse im System vorkommt, und das Fehlen der Namensfrage verrät auch nicht, dass eine Adresse genau einem Konto gehört. Bei Passkey und Microsoft gibt es keine Namensfrage.

- [x] **Szenario 6:** Schutz vor wiederholten Fehlversuchen
    - **Gegeben** es gab 3 aufeinanderfolgende fehlgeschlagene Passwort-Anmeldungen für dasselbe Konto,
    - **Wenn** der dritte Fehlversuch erfolgt,
    - **Dann** wird die Passwort-Anmeldung dieses Kontos für eine Wartezeit gesperrt und die Person darüber informiert (ohne zu verraten, ob das Konto existiert),
    - **Und** die Wartezeit steigt mit jeder weiteren Sperre: 5, 10, 20, 40 … Minuten (jeweils doppelt so lang), höchstens 24 Stunden,
    - **Und** eine erfolgreiche Anmeldung setzt Zähler und Sperrstufe zurück,
    - **Und** Anmeldung mit Passkey oder Microsoft bleibt von der Sperre unberührt.

- [x] **Szenario 7:** Sitzung erneuern *(zurückgestellt; wird in [Zustandslose_Authentifizierung_JWT](Zustandslose_Authentifizierung_JWT.md), Szenario 3, umgesetzt)*
    - **Gegeben** ich bin angemeldet und mein Access-Token ist abgelaufen,
    - **Wenn** die Applikation eine Anfrage stellt und mein Refresh-Token noch gültig ist,
    - **Dann** ruft sie `POST /auth/refresh` auf; das Refresh-Token liegt dabei in einem `HttpOnly`-Cookie (nie im LocalStorage) und wird mit einem CSRF-Schutz geprüft,
    - **Und** es wird ein neuer Access-Token (nur im Speicher der Anwendung) und ein neues Refresh-Token (Rotation, wieder als Cookie) ausgestellt, ohne dass ich mich erneut anmelden muss.

- [x] **Szenario 8:** Sitzung abgelaufen *(zurückgestellt; wird in [Zustandslose_Authentifizierung_JWT](Zustandslose_Authentifizierung_JWT.md), Szenarien 4 und 5, umgesetzt)*
    - **Gegeben** mein Refresh-Token ist abgelaufen oder ungültig,
    - **Wenn** ich eine Funktion nutze,
    - **Dann** werde ich zur Anmeldeseite geleitet und nach der Anmeldung zur ursprünglichen Seite zurückgeführt,
    - **Und** das Refresh-Cookie wird gelöscht; wird ein bereits rotiertes Refresh-Token erneut verwendet, wird die ganze Token-Familie widerrufen.

- [x] **Szenario 9:** Abmelden
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich auf «Abmelden» klicke,
    - **Dann** wird meine Sitzung beendet und ich sehe die Anmeldeseite. (Mit Refresh-Tokens: wird das Refresh-Token ungültig gemacht und das Cookie gelöscht.)

- [x] **Szenario 10:** Geschützte Bereiche
    - **Gegeben** ich bin nicht angemeldet,
    - **Wenn** ich eine geschützte Seite oder API aufrufe,
    - **Dann** werde ich zur Anmeldung geleitet bzw. die API antwortet mit `401 Unauthorized`.

- [x] **Szenario 11:** Gesperrtes Konto
    - **Gegeben** das Konto einer Person ist auf «inaktiv» gesetzt,
    - **Wenn** sie sich anmeldet (Passwort oder Microsoft),
    - **Dann** wird sie nicht angemeldet und erhält den Hinweis, dass das Konto deaktiviert ist bzw. sich an die Geschäftsstelle zu wenden.

- [x] **Szenario 12:** Anmeldung ohne Rolle (Basiszugang)
    - **Gegeben** ich habe über den Einladungslink ein Passwort angelegt, aber keine Rolle,
    - **Wenn** ich mich anmelde,
    - **Dann** bin ich angemeldet und sehe meinen Basiszugang: Ich bearbeite meine **eigenen Personalien** (Name, Adresse, Telefon, E-Mail) und **sehe** meine Gruppenzuordnungen, kann sie aber nicht ändern (siehe [Story] Eigenes_Profil_bearbeiten). Funktionen für andere Personen und die Verwaltung werden nicht angeboten und vom Backend mit `403 Forbidden` abgelehnt.

- [x] **Szenario 13:** Passkey oder Microsoft für Admin und Geschäftsstelle
    - **Gegeben** ich habe die Rolle Admin oder Geschäftsstelle,
    - **Wenn** ich mich mit E-Mail-Adresse, Name und Passwort anmelden will,
    - **Dann** wird die Anmeldung abgelehnt mit dem Hinweis, dass für meine Rolle Passkey oder Microsoft-Anmeldung nötig ist,
    - **Und** mit Passkey oder «Mit Chilis-Konto anmelden» kann ich mich normal anmelden,
    - **Und** Personen ohne diese Rollen können weiterhin das Passwort verwenden.

- [x] **Szenario 13a:** Übergang und Notfallzugang *(Frist, Aufforderung im Profil und Reset durch einen anderen Admin umgesetzt)*
    - **Gegeben** ich habe neu die Rolle Admin oder Geschäftsstelle und noch keinen Passkey und keine Microsoft-Verknüpfung,
    - **Wenn** ich mich mit dem Passwort anmelde,
    - **Dann** darf ich mich bis zu einer Frist (Vorschlag: 14 Tage ab Rollenzuweisung) mit dem Passwort anmelden und werde aufgefordert, einen Passkey einzurichten oder Microsoft zu verknüpfen,
    - **Und** verliert ein Admin seinen Passkey, kann ein anderer Admin den Zugang zurücksetzen (neuer Einladungslink, siehe [Story] Konto_per_Einladung_aktivieren); der Vorgang wird protokolliert.

- [x] **Szenario 14:** Anmeldungen und Rollenänderungen protokollieren *(Entscheid 17.12.2026; umgesetzt und getestet: `tests/behat/features/protokoll.feature`, Ansicht `#/audit` für Admin)*
    - **Gegeben** sich jemand anmeldet, scheitert oder wird gesperrt,
    - **Wenn** der Vorgang abgeschlossen ist,
    - **Dann** wird ein Eintrag mit Zeitpunkt, Ergebnis (`ok`, `falsch`, `gesperrt`, `abgelehnt`), Anmeldeart (Passwort, Passkey, Microsoft) und IP-Adresse geschrieben, wenn möglich mit der Person,
    - **Und** das Zuweisen und Entziehen einer Rolle erscheint im selben Protokoll (wer, wann, welche Person, welche Rolle; siehe [Benutzerrollen_zuweisen](Benutzerrollen_zuweisen.md), Szenario 10),
    - **Und** Passwörter und Tokens werden nie gespeichert,
    - **Und** nur die Rolle Admin sieht das Protokoll in der Applikation (nicht die Geschäftsstelle),
    - **Und** Einträge, die älter als 90 Tage sind, werden gelöscht.

## 🗂️ Datenanforderungen / Attribute

Es gibt keine eigene Tabelle `account`. Das Konto besteht aus Spalten der Tabelle `person` (nur natürliche Personen) und der Tabelle `person_role` (siehe [Story] Benutzerrollen_zuweisen). Ein Konto hat, wer ein Passwort oder eine Microsoft-Verknüpfung hat; **eine Rolle ist nicht nötig** (ohne Rolle gilt der Basiszugang, Szenario 12).

**Konto (Spalten von `person`)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | UUID | ja | Die ID der Person ist die ID des Kontos |
| `email` | String | ja (für ein Konto) | E-Mail-Adresse der Person; **nicht eindeutig**. Zusammen mit Vor- und Nachname identifiziert sie das Konto |
| `passwordHash` | String | nein | Gehasht (bcrypt), nie im Klartext; leer = nur Microsoft/Passkey. Mindestlänge 12 Zeichen, nicht auf der Liste häufiger Passwörter (bestehende kürzere Passwörter bleiben gültig) |
| `externalId` | String | nein | Objekt-ID (`oid`) des Microsoft-Kontos; eindeutig; wird beim ersten Entra-ID-Login gesetzt, die Admins können die Verknüpfung lösen |
| `active` | Boolean | ja | Default: ja; «nein» sperrt die Anmeldung |

Regel: Zwei Konten dürfen nicht dieselbe E-Mail-Adresse **und** denselben Namen haben (die Anmeldung könnte sie nicht unterscheiden). Wird die Kombination vergeben, lehnt das System die Rollenzuweisung ab; die Geschäftsstelle macht die Namen unterscheidbar (z. B. «Peter Muster jun.»).

**Protokoll (Tabelle `audit_log`, neu)**: Anmeldungen und Rollenänderungen

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | ja | Fortlaufend |
| `logged_at` | DATETIME | ja | Zeitpunkt (UTC) |
| `person_id` | BINARY(16) | nein | Die Person, wenn das Konto bekannt ist; sonst leer |
| `email` | VARCHAR(150) | nein | Eingegebene Adresse bei unbekanntem Konto (Fehlversuch) |
| `kind` | Enum (`login`, `role_assigned`, `role_removed`) | ja | Art des Eintrags |
| `actor_id` | BINARY(16) | nein | Bei Rollenänderungen: wer sie vorgenommen hat |
| `method` | Enum (`password`, `passkey`, `microsoft`) | nein | Anmeldeart (nur `login`) |
| `result` | Enum (`ok`, `wrong`, `locked`, `rejected`) | nein | Nur `login`: Erfolg, falsches Passwort, gesperrt (Fehlversuche oder Konto inaktiv), abgelehnt (z. B. Rolle verlangt Passkey) |
| `detail` | VARCHAR(100) | nein | Bei Rollenänderungen: die Rolle |
| `ip` | VARCHAR(45) | nein | IP-Adresse |

**Passkey (Tabelle `passkey`)**, umgesetzt: `id`, `person_id`, `credential_id` (eindeutig), `public_key` (PEM), `sign_count`, `label`, `created_at`, `last_used_at` (siehe [Story] Eigenes_Profil_bearbeiten). Zusätzlich `person.credentials_changed_at`: Zeitpunkt der letzten Änderung der Zugangsdaten; ältere Sitzungen enden.

**Umgesetzt (Sprint 3):** `failedAttempts`, `lockedUntil`, `lockoutLevel` (Anzahl bisheriger Sperren, bestimmt die nächste Wartezeit: 5 Minuten · 2^Stufe, höchstens 24 Stunden) und `privilegedSince` (seit wann die Person Admin oder Geschäftsstelle ist; Frist für das Passwort). **Noch nicht umgesetzt:** `lastLoginAt` und Refresh-Token (`refresh_token` mit Familie und Ablauf, Szenarien 7, 8).

## 🛠️ Technische Hinweise

- **Organisationskonto:** OAuth 2.0 / OpenID Connect mit Microsoft Entra ID (Single-Tenant), Authorization Code Flow mit PKCE, `state` und `nonce`; das ID-Token wird vollständig geprüft (Signatur gegen JWKS, `iss`, `aud`, `exp`, `nonce`). Zuordnung über die `oid`; vor dem ersten Login über die E-Mail-Adresse (Claim `email`, `preferred_username` oder `upn`, ohne Beachtung der Gross-/Kleinschreibung), aber nur, wenn genau ein Konto sie hat und noch keine andere `oid` verknüpft ist. Die Redirect-URI liegt ausserhalb von `/api` (`/auth/microsoft/callback`). Einrichtung: siehe `../../../documentation/entra-id-oauth.md`.
- **Mehrstufige Anmeldung:** `POST /auth/identify` sagt dem Formular nur den nächsten Schritt (`name` oder `password`); geprüft wird alles in `POST /auth/login` (E-Mail-Adresse, bei gemeinsamer Adresse Vor- und Nachname, Passwort). So kann ein Client keinen Schritt überspringen, und der Server verrät nichts über vorhandene Adressen (gleiche Antwort und Rechenaufwand bei unbekannten Konten). **Bei der Passwort-Anmeldung antwortet `POST /auth/identify` immer mit `name`**, egal ob die Adresse unbekannt, eindeutig oder gemeinsam ist (Szenarien 4, 4a, 5a); danach wird mit der allgemeinen Fehlermeldung abgewiesen. Es gibt weiterhin keine Auswahlliste der Profile.
- **Passkey:** WebAuthn (FIDO2). Die Challenge wird serverseitig erzeugt (einmalig, 5 Minuten), Challenge, Origin, RP-ID, Anwesenheit und Signatur werden geprüft und der Zähler (`signCount`) muss wachsen (sofern er verwendet wird). Die Person wird durch den Passkey erkannt (discoverable credential), `userHandle` und Passkey müssen zur selben Person gehören. Konfiguration `webauthn.rp_id`/`origin` oder abgeleitet vom Host der Anfrage; WebAuthn braucht HTTPS (oder `localhost`).
- **Rollenabhängige Anmeldeart:** `POST /auth/login` (Passwort) lehnt Konten mit Rolle `admin` oder `office` ab, sobald die Frist abgelaufen ist oder ein Passkey bzw. eine Microsoft-Verknüpfung besteht (Szenarien 13, 13a).
- **Passwort:** Hashing mit bcrypt (`PASSWORD_DEFAULT`), Mindestlänge 12 Zeichen, Abgleich mit einer Liste häufiger Passwörter. Fehlermeldungen ohne Hinweis auf die Existenz des Kontos.
- **Sitzung (Entscheid 17.12.2026):** Künftig wird **auf serverseitige Sessions verzichtet**; die Applikation wird eine zustandslose, RESTful-Webapplikation mit JWT. Details, Entscheide (Access-Token 10 Minuten, Refresh-Token 10 Tage gleitend, Toleranzfenster 15 Sekunden, Challenge in der DB, konfigurierbarer Cookie-Pfad) und Szenarien stehen in [Zustandslose_Authentifizierung_JWT](Zustandslose_Authentifizierung_JWT.md). Bis dahin gilt als Übergang die PHP-Session mit Cookie (`HttpOnly`, `SameSite=Lax`); die Rollen werden bei jedem Request aus der Datenbank gelesen.
- **API:**
  - `GET /auth/microsoft/login`, `GET /auth/microsoft/callback`
  - `POST /auth/identify`, `POST /auth/login`, `POST /auth/logout`, `GET /auth/me`
  - `POST /auth/passkey/options`, `POST /auth/passkey/verify`
  - `POST /persons/{id}/access/reset` (nur Admin, Szenario 13a)
  - später: `POST /auth/refresh` (Cookie, CSRF-Schutz)
- **Berechtigung:** Rollenprüfung im Backend bei jedem Request, nicht nur im UI (Person hat mindestens eine passende Rolle).
- **Transport:** Ausschliesslich HTTPS (ausser `localhost`). Sperre nach Fehlversuchen pro Konto folgt mit Szenario 6, zusätzlich Rate-Limiting pro IP.
- **Protokollierung (Szenario 14):** Anmeldungen, Fehlversuche und Sperren in `audit_log` schreiben, ohne Passwörter oder Tokens. Aufbewahrung 90 Tage: `bin/notify.php` (Cron) löscht ältere Einträge. Lesen: `GET /auth/log` nur für Admin (nicht Geschäftsstelle), mit Filter nach Person, Art und Ergebnis; in der Applikation unter «Protokoll» (`#/audit`). Schreibfehler stoppen die Anmeldung nie (nur Eintrag im Server-Log).

## ❓ Offene Fragen

- [x] Was passiert, wenn sich die E-Mail-Adresse einer Person ändert? → Nach dem ersten Microsoft-Login gilt die `externalId` (`oid`) als Schlüssel. Für die Passwort-Anmeldung gilt die neue E-Mail-Adresse der Person.
- [x] Wie werden Passkeys und Passwörter erstmals eingerichtet (Einladungslink, Registrierung durch die Geschäftsstelle)? → Über einen **Einladungslink**, der beim Erfassen der Person entsteht und 48 Stunden gültig ist; die Person legt damit ihr Passwort an und danach im Profil einen Passkey (siehe [Story] [Konto_per_Einladung_aktivieren](Konto_per_Einladung_aktivieren.md)). Das Setzen des Passworts durch einen Admin im Tab «Rollen» bleibt als Support-Fall.
- [x] Soll die Profilbestimmung bei einer gemeinsamen Adresse eine **Auswahlliste** der Profile werden statt der Eingabe des Namens? → Nein, der **Name wird eingegeben**; eine Liste würde zeigen, welche Personen eine Adresse verwenden. Zusätzlich führt eine unbekannte Adresse neu ebenfalls zur Frage nach dem Namen (Szenario 5a).
- [x] Rest-Risiko von Szenario 5a: Eine **eindeutige, bekannte** Adresse geht weiterhin direkt zum Passwort — das Fehlen der Namensfrage verrät also, dass die Adresse genau einem Konto gehört. Soll der Name künftig **immer** verlangt werden (ein Schritt mehr für alle), damit sich die Fälle nicht unterscheiden lassen? → **Der Name wird bei der Passwort-Anmeldung immer verlangt**, auch bei einer eindeutigen, bekannten Adresse, damit sich die Fälle nicht unterscheiden lassen. Bei Passkey und Microsoft entfällt die Namensfrage (dort wird die Person über den Passkey bzw. das Microsoft-Konto bestimmt). Noch nicht umgesetzt; Szenario 5a ist entsprechend anzupassen.
- [x] Wie läuft «Passwort vergessen» für Telefonnummern ab (SMS) und wer bezahlt den Versand? → **Es gibt keinen SMS-Versand.** «Passwort vergessen» läuft nur per E-Mail. Wer keine E-Mail-Adresse hat, wendet sich an die Geschäftsstelle, die einen neuen Einladungslink auslöst (siehe [Story] Konto_per_Einladung_aktivieren, Szenario 6).
- [x] Nach wie vielen Fehlversuchen und für wie lange wird gesperrt? → **Nach 3 aufeinanderfolgenden Fehlversuchen** wird die Passwort-Anmeldung des Kontos gesperrt, mit **steigender Wartezeit**: 5, 10, 20, 40 … Minuten (jede Sperre doppelt so lang wie die vorherige), höchstens **24 Stunden**. Eine erfolgreiche Anmeldung setzt Zähler und Stufe zurück. Noch nicht umgesetzt (Szenario 6); für die Stufe braucht es zusätzlich zu `failedAttempts` und `lockedUntil` ein Feld für die Anzahl bisheriger Sperren (z. B. `lockoutLevel`).
- [x] Soll für Admin und Geschäftsstelle eine Zwei-Faktor-Authentifizierung Pflicht sein? → **Ja, über die Anmeldeart:** Personen mit der Rolle Admin oder Geschäftsstelle müssen sich mit **Passkey oder Microsoft** anmelden; die reine Passwort-Anmeldung ist für sie nicht mehr möglich. Noch nicht umgesetzt. Offen für die Umsetzung: Übergang (bis ein Passkey oder die Microsoft-Verknüpfung eingerichtet ist, bleibt das Passwort erlaubt, z. B. mit Frist) und Notfallzugang, falls ein Passkey verloren geht.
- [x] Darf ein Konto mehrere Anmeldearten parallel haben (z. B. Passkey und Passwort)? → Ja: Passwort und Microsoft sind parallel möglich.
- [x] Wie melden sich Minderjährige ohne eigene E-Mail/Telefon an? (Heute: gar nicht, sie brauchen eine eigene E-Mail-Adresse für ein Konto; Eltern handeln für sie.) → **Über die E-Mail-Adresse einer erziehungsberechtigten Person.** Das Kind erhält ein eigenes Konto, das mit der Adresse der Eltern verknüpft ist; es ist eine gemeinsame Adresse, die Person wird über die Namensfrage bestimmt (Szenario 5a). Die Einladung geht an diese Adresse (siehe [Story] Konto_per_Einladung_aktivieren). Noch nicht umgesetzt; die Beziehung Eltern ↔ Kind folgt mit der eigenen Eltern-Story.
- [x] Soll der Refresh-Token im LocalStorage bleiben oder in ein HttpOnly-Cookie wechseln? → **HttpOnly-Cookie** (`Secure`, `SameSite`, Pfad auf `/auth/refresh` beschränkt), nie im LocalStorage; der Access-Token liegt nur im Speicher der Anwendung. Für `POST /auth/refresh` und `/auth/logout` braucht es einen CSRF-Schutz. Noch nicht umgesetzt (heute: PHP-Session mit HttpOnly-Cookie).
- [x] Wie wird die Berechtigung «für eine andere Person handeln» (Eltern ↔ Kind) technisch geprüft? (Vorschlag: eine zentrale Prüfung «darf Person A für Person B handeln?» auf Basis der Erziehungsberechtigung, pro Funktion konfigurierbar.) → **Später, mit der Eltern-Story** (Beziehung Eltern ↔ Kind, siehe [Story] Benutzerrollen_zuweisen). Der Vorschlag einer zentralen Prüfung bleibt Ausgangspunkt.
