---
name: Benutzer authentifizieren
about: Anmeldung an der Applikation per Organisationskonto, Passkey oder Passwort
title: "[Story] Benutzer_authentifizieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (Sprint 2):** In Arbeit. Umgesetzt und getestet sind die Szenarien 1, 2, 3, 4, 4a, 5, 10 und 11, umgesetzt (ohne eigenen Test) Szenario 9 (`tests/behat/features/login.feature`, `tests/behat/ui/login.feature`, `tests/unit/MicrosoftOAuthTest.php`, Passkey: `tests/unit/ProfileApiTest.php`, `tests/unit/WebAuthnTest.php`, `tests/behat/ui/profil.feature`). Offen: Szenario 6 (Sperre nach Fehlversuchen) sowie 7 und 8 (Refresh-Token: heute gilt eine PHP-Session).

## 📖 User Story

**Als** Person mit einem Benutzerkonto (Admin, Coach, Spielerin, Eltern/Helfer, Geschäftsstelle)
**möchte ich** mich auf eine für mich passende Art anmelden können (Organisationskonto, Passkey oder E-Mail-Adresse und Passwort),
**damit** ich sicher auf meine Daten und Funktionen zugreifen kann und andere Personen keinen Zugriff darauf haben.

## 🧭 Kontext & Hintergrund

Nicht alle Personen im Club haben dasselbe Konto. Personen mit einem Konto der Organisation (Chilis) melden sich über Microsoft an. Alle anderen (z. B. Spielerinnen, Eltern, Freunde) brauchen eine Alternative, die ohne Organisationskonto funktioniert. Primär ist dafür der Passkey vorgesehen, Passwort ist der Backup-Weg. Nach der Authentifizierung ermittelt das System die Rollen der Person und schränkt Daten und Funktionen entsprechend ein.

**Jede natürliche Person ist ein potenzieller Benutzer.** Es gibt keine eigene Benutzertabelle: Das Konto ist Teil der Person (Passwort, Microsoft-Verknüpfung, Status) und entsteht, sobald ihr mindestens eine Rolle zugewiesen wird (siehe [Story] Benutzerrollen_zuweisen). Die E-Mail-Adresse einer Person ist nicht eindeutig, weil Familien sich eine Adresse teilen (Vater, Mutter und Kinder können dieselbe Adresse haben). Eine Anmeldung wird deshalb durch E-Mail-Adresse **und** Name bestimmt, sobald die Adresse nicht eindeutig ist.

Die Anmeldung läuft in Schritten:

1. Entweder **«Mit Chilis-Konto anmelden»** (für alle mit einer E-Mail-Adresse @chilis.ch, Anmeldung über Microsoft) oder die E-Mail-Adresse eingeben. Beide Möglichkeiten stehen auf der Anmeldeseite nebeneinander.
2. Wird die E-Mail-Adresse von mehreren Konten verwendet, wird zusätzlich der **Name** (Vor- und Nachname) verlangt.
3. **Passwort** eingeben.

Die Schritte 2 und 3 entfallen bei «Mit Chilis-Konto anmelden». Der Passkey (später) funktioniert ähnlich wie Microsoft: Die Person wird durch den Passkey erkannt und gibt weder E-Mail-Adresse noch Passwort ein.

Für Eltern, die für ihre Kinder handeln (z. B. Training zu- oder absagen), und für Kinder, die das selbst tun, gibt es **kein gemeinsames Konto**: Jede Person meldet sich als sie selbst an. Wer für wen handeln darf, ergibt sich aus der Erziehungsberechtigung (nur bei Minderjährigen) und wird pro Funktion geprüft (z. B. Zusage zum Training: die Person selbst oder ein Elternteil; Helfereinsatz: nur in eigenem Namen).

- Epic: Benutzerverwaltung & Berechtigungen
- Verwandte Stories:
  - [Story] Natürliche_Personen_verwalten (Zuordnung Konto ↔ Person)
  - [Story] Passkey_und_Passwort_verwalten (Registrierung, Zurücksetzen)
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

- [x] **Szenario 4:** Anmeldung mit E-Mail-Adresse und Passwort
    - **Gegeben** ich habe ein Konto mit Passwort und meine E-Mail-Adresse wird von keinem anderen Konto verwendet,
    - **Wenn** ich im ersten Schritt meine E-Mail-Adresse und im letzten Schritt das richtige Passwort eingebe,
    - **Dann** bin ich angemeldet; der Schritt «Name» entfällt.

- [x] **Szenario 4a:** Gemeinsame E-Mail-Adresse
    - **Gegeben** mehrere Personen (z. B. eine Familie) haben ein Konto mit derselben E-Mail-Adresse,
    - **Wenn** ich die E-Mail-Adresse eingebe,
    - **Dann** werde ich zusätzlich nach meinem Namen gefragt (Gross-/Kleinschreibung egal) und melde mich mit Name und meinem eigenen Passwort an. Das Passwort einer anderen Person funktioniert nicht.

- [x] **Szenario 5:** Falsche Zugangsdaten
    - **Gegeben** ich bin auf der Anmeldeseite,
    - **Wenn** ich ungültige Zugangsdaten eingebe (unbekannte E-Mail-Adresse, falscher Name oder falsches Passwort),
    - **Dann** erscheint dieselbe allgemeine Fehlermeldung («E-Mail-Adresse oder Passwort ist falsch»), die nicht verrät, ob das Konto existiert. Auch die Frage nach dem Namen verrät nichts: Eine unbekannte Adresse wird wie eine eindeutige behandelt und erst beim Passwort abgewiesen.

- [ ] **Szenario 6:** Schutz vor wiederholten Fehlversuchen
    - **Gegeben** es gab mehrere fehlgeschlagene Anmeldeversuche für dasselbe Konto,
    - **Wenn** die erlaubte Anzahl überschritten ist,
    - **Dann** wird die Anmeldung für eine Wartezeit gesperrt und die Person darüber informiert.

- [ ] **Szenario 7:** Sitzung erneuern
    - **Gegeben** ich bin angemeldet und mein Access-Token ist abgelaufen,
    - **Wenn** die Applikation eine Anfrage stellt und mein Refresh-Token noch gültig ist,
    - **Dann** wird automatisch ein neues Token ausgestellt, ohne dass ich mich erneut anmelden muss.

- [ ] **Szenario 8:** Sitzung abgelaufen
    - **Gegeben** mein Refresh-Token ist abgelaufen oder ungültig,
    - **Wenn** ich eine Funktion nutze,
    - **Dann** werde ich zur Anmeldeseite geleitet und nach der Anmeldung zur ursprünglichen Seite zurückgeführt.

- [x] **Szenario 9:** Abmelden
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich auf «Abmelden» klicke,
    - **Dann** wird meine Sitzung beendet und ich sehe die Anmeldeseite. (Mit Refresh-Tokens: wird das Refresh-Token ungültig gemacht und lokal gelöscht.)

- [x] **Szenario 10:** Geschützte Bereiche
    - **Gegeben** ich bin nicht angemeldet,
    - **Wenn** ich eine geschützte Seite oder API aufrufe,
    - **Dann** werde ich zur Anmeldung geleitet bzw. die API antwortet mit `401 Unauthorized`.

- [x] **Szenario 11:** Gesperrtes Konto
    - **Gegeben** das Konto einer Person ist auf «inaktiv» gesetzt,
    - **Wenn** sie sich anmeldet (Passwort oder Microsoft),
    - **Dann** wird sie nicht angemeldet und erhält den Hinweis, dass das Konto deaktiviert ist bzw. sich an die Geschäftsstelle zu wenden.

## 🗂️ Datenanforderungen / Attribute

Es gibt keine eigene Tabelle `account`. Das Konto besteht aus Spalten der Tabelle `person` (nur natürliche Personen) und der Tabelle `person_role` (siehe [Story] Benutzerrollen_zuweisen). Eine Person ohne Rolle hat kein Konto.

**Konto (Spalten von `person`)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | UUID | ja | Die ID der Person ist die ID des Kontos |
| `email` | String | ja (für ein Konto) | E-Mail-Adresse der Person; **nicht eindeutig**. Zusammen mit Vor- und Nachname identifiziert sie das Konto |
| `passwordHash` | String | nein | Gehasht (bcrypt), nie im Klartext; leer = nur Microsoft/Passkey. Mindestlänge 8 Zeichen |
| `externalId` | String | nein | Objekt-ID (`oid`) des Microsoft-Kontos; eindeutig; wird beim ersten Entra-ID-Login gesetzt, die Admins können die Verknüpfung lösen |
| `active` | Boolean | ja | Default: ja; «nein» sperrt die Anmeldung |

Regel: Zwei Konten dürfen nicht dieselbe E-Mail-Adresse **und** denselben Namen haben (die Anmeldung könnte sie nicht unterscheiden). Wird die Kombination vergeben, lehnt das System die Rollenzuweisung ab; die Geschäftsstelle macht die Namen unterscheidbar (z. B. «Peter Muster jun.»).

**Passkey (Tabelle `passkey`)**, umgesetzt: `id`, `person_id`, `credential_id` (eindeutig), `public_key` (PEM), `sign_count`, `label`, `created_at`, `last_used_at` (siehe [Story] Eigenes_Profil_bearbeiten). Zusätzlich `person.credentials_changed_at`: Zeitpunkt der letzten Änderung der Zugangsdaten; ältere Sitzungen enden.

**Noch nicht umgesetzt:** `failedAttempts`, `lockedUntil`, `lastLoginAt` (Szenario 6) und Refresh-Token (`refresh_token`, Szenarien 7, 8).

## 🛠️ Technische Hinweise

- **Organisationskonto:** OAuth 2.0 / OpenID Connect mit Microsoft Entra ID (Single-Tenant), Authorization Code Flow mit PKCE, `state` und `nonce`; das ID-Token wird vollständig geprüft (Signatur gegen JWKS, `iss`, `aud`, `exp`, `nonce`). Zuordnung über die `oid`; vor dem ersten Login über die E-Mail-Adresse (Claim `email`, `preferred_username` oder `upn`, ohne Beachtung der Gross-/Kleinschreibung), aber nur, wenn genau ein Konto sie hat und noch keine andere `oid` verknüpft ist. Die Redirect-URI liegt ausserhalb von `/api` (`/auth/microsoft/callback`). Einrichtung: siehe `../../../documentation/entra-id-oauth.md`.
- **Mehrstufige Anmeldung:** `POST /auth/identify` sagt dem Formular nur den nächsten Schritt (`name` oder `password`); geprüft wird alles in `POST /auth/login` (E-Mail-Adresse, bei gemeinsamer Adresse Vor- und Nachname, Passwort). So kann ein Client keinen Schritt überspringen, und der Server verrät nichts über vorhandene Adressen (gleiche Antwort und Rechenaufwand bei unbekannten Konten).
- **Passkey:** WebAuthn (FIDO2). Die Challenge wird serverseitig erzeugt (einmalig, 5 Minuten), Challenge, Origin, RP-ID, Anwesenheit und Signatur werden geprüft und der Zähler (`signCount`) muss wachsen (sofern er verwendet wird). Die Person wird durch den Passkey erkannt (discoverable credential), `userHandle` und Passkey müssen zur selben Person gehören. Konfiguration `webauthn.rp_id`/`origin` oder abgeleitet vom Host der Anfrage; WebAuthn braucht HTTPS (oder `localhost`).
- **Passwort:** Hashing mit bcrypt (`PASSWORD_DEFAULT`), Mindestlänge 8 Zeichen. Fehlermeldungen ohne Hinweis auf die Existenz des Kontos.
- **Sitzung (Stand Sprint 2):** PHP-Session mit Cookie (`HttpOnly`, `SameSite=Lax`). Die Rollen werden bei jedem Request aus der Datenbank gelesen. JWT-Access-Token (2 Minuten) mit Refresh-Token (30 Tage, rotierend, im LocalStorage) bleiben als spätere Variante vorgesehen (Szenarien 7 und 8); dann gelten Content-Security-Policy, kein Inline-Script und das Widerrufen der Token-Familie bei Wiederverwendung.
- **API:**
  - `GET /auth/microsoft/login`, `GET /auth/microsoft/callback`
  - `POST /auth/identify`, `POST /auth/login`, `POST /auth/logout`, `GET /auth/me`
  - `POST /auth/passkey/options`, `POST /auth/passkey/verify`
  - später: `POST /auth/refresh`
- **Berechtigung:** Rollenprüfung im Backend bei jedem Request, nicht nur im UI (Person hat mindestens eine passende Rolle).
- **Transport:** Ausschliesslich HTTPS (ausser `localhost`). Rate-Limiting pro Konto und IP folgt mit Szenario 6.
- **Protokollierung:** Anmeldungen, Fehlversuche und Sperren loggen, ohne Passwörter oder Tokens (noch offen).

## ❓ Offene Fragen

- [x] Was passiert, wenn sich die E-Mail-Adresse einer Person ändert? → Nach dem ersten Microsoft-Login gilt die `externalId` (`oid`) als Schlüssel. Für die Passwort-Anmeldung gilt die neue E-Mail-Adresse der Person.
- [ ] Wie werden Passkeys und Passwörter erstmals eingerichtet (Einladungslink, Registrierung durch die Geschäftsstelle)? (Heute setzt ein Admin das Passwort im Tab «Rollen».)
- [ ] Wie läuft «Passwort vergessen» für Telefonnummern ab (SMS) und wer bezahlt den Versand?
- [ ] Nach wie vielen Fehlversuchen und für wie lange wird gesperrt?
- [ ] Soll für Admin und Geschäftsstelle eine Zwei-Faktor-Authentifizierung Pflicht sein?
- [x] Darf ein Konto mehrere Anmeldearten parallel haben (z. B. Passkey und Passwort)? → Ja: Passwort und Microsoft sind parallel möglich.
- [ ] Wie melden sich Minderjährige ohne eigene E-Mail/Telefon an? (Heute: gar nicht, sie brauchen eine eigene E-Mail-Adresse für ein Konto; Eltern handeln für sie.)
- [ ] Soll der Refresh-Token im LocalStorage bleiben oder in ein HttpOnly-Cookie wechseln?
- [ ] Wie wird die Berechtigung «für eine andere Person handeln» (Eltern ↔ Kind) technisch geprüft? (Vorschlag: eine zentrale Prüfung «darf Person A für Person B handeln?» auf Basis der Erziehungsberechtigung, pro Funktion konfigurierbar.)
