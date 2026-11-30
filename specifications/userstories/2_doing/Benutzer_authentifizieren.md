---
name: Benutzer authentifizieren
about: Anmeldung an der Applikation per Organisationskonto, Passkey oder Passwort
title: "[Story] Benutzer_authentifizieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---
## 📖 User Story

**Als** Person mit einem Benutzerkonto (Admin, Coach, Spielerin, Eltern/Helfer, Geschäftsstelle)
**möchte ich** mich auf eine für mich passende Art anmelden können (Organisationskonto, Passkey oder E-Mail/Telefon und Passwort),
**damit** ich sicher auf meine Daten und Funktionen zugreifen kann und andere Personen keinen Zugriff darauf haben.

## 🧭 Kontext & Hintergrund

Nicht alle Personen im Club haben dasselbe Konto. Personen mit einem Konto der Organisation (Chilis) melden sich über Microsoft an. Alle anderen (z. B. Spielerinnen, Eltern, Freunde) brauchen eine Alternative, die ohne Organisationskonto funktioniert. Primär ist dafür der Passkey vorgesehen, Passwort ist der Backup-Weg. Nach der Authentifizierung ermittelt das System die Rolle der Person und schränkt Daten und Funktionen entsprechend ein.

- Epic: Benutzerverwaltung & Berechtigungen
- Verwandte Stories:
  - [Story] Natürliche_Personen_verwalten (Zuordnung Konto ↔ Person)
  - [Story] Passkey_und_Passwort_verwalten (Registrierung, Zurücksetzen)
  - [Story] Benutzerrollen_zuweisen

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Anmeldung mit Organisationskonto
    - **Gegeben** ich habe ein Chilis-Konto und bin dem System als Person bekannt,
    - **Wenn** ich auf der Anmeldeseite die Schaltfläche «Mit Microsoft anmelden» (Entra ID, OAuth 2.0) wähle und mich beim Identitätsanbieter erfolgreich authentifiziere,
    - **Dann** wird die E-Mail-Adresse aus Entra ID mit der E-Mail-Adresse im Profil meiner Person abgeglichen, ich bin angemeldet und sehe die Funktionen meiner Rolle.

- [ ] **Szenario 2:** Organisationskonto ohne Zuordnung
    - **Gegeben** ich authentifiziere mich erfolgreich bei Microsoft,
    - **Wenn** die E-Mail-Adresse aus Entra ID bei keiner Person im System hinterlegt ist (oder bei mehreren),
    - **Dann** werde ich nicht angemeldet und erhalte den Hinweis, mich an die Geschäftsstelle zu wenden.

- [ ] **Szenario 3:** Anmeldung mit Passkey
    - **Gegeben** ich habe einen Passkey für mein Konto registriert,
    - **Wenn** ich «Mit Passkey anmelden» wähle und die Prüfung auf meinem Gerät bestätige (Biometrie, PIN oder Sicherheitsschlüssel),
    - **Dann** bin ich angemeldet, ohne ein Passwort einzugeben.

- [ ] **Szenario 4:** Anmeldung mit Benutzername und Passwort
    - **Gegeben** ich habe ein Konto mit Passwort,
    - **Wenn** ich meine E-Mail-Adresse oder Telefonnummer und das richtige Passwort eingebe,
    - **Dann** bin ich angemeldet.

- [ ] **Szenario 5:** Falsche Zugangsdaten
    - **Gegeben** ich bin auf der Anmeldeseite,
    - **Wenn** ich ungültige Zugangsdaten eingebe,
    - **Dann** erscheint eine allgemeine Fehlermeldung («Benutzername oder Passwort falsch»), die nicht verrät, ob das Konto existiert.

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

- [ ] **Szenario 9:** Abmelden
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich auf «Abmelden» klicke,
    - **Dann** wird mein Refresh-Token ungültig gemacht und lokal gelöscht, und ich sehe die Anmeldeseite.

- [ ] **Szenario 10:** Geschützte Bereiche
    - **Gegeben** ich bin nicht angemeldet,
    - **Wenn** ich eine geschützte Seite oder API aufrufe,
    - **Dann** werde ich zur Anmeldung geleitet bzw. die API antwortet mit `401 Unauthorized`.

## 🗂️ Datenanforderungen / Attribute

**Benutzerkonto (`account`)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | UUID | ja | Eindeutige ID (vom System vergeben) |
| `personId` | UUID | ja | Referenz auf die natürliche Person |
| `username` | String | bedingt | E-Mail oder Telefonnummer; nur bei Passwort-Anmeldung |
| `passwordHash` | String | bedingt | Gehasht (Argon2id oder bcrypt), nie im Klartext |
| `externalId` | String | nein | Objekt-ID (`oid`) des Microsoft-Kontos; wird beim ersten Entra-ID-Login gesetzt |
| `status` | Enum (`aktiv`, `gesperrt`) | ja | Default: `aktiv` |
| `failedAttempts` | Integer | ja | Zähler Fehlversuche |
| `lockedUntil` | DateTime | nein | Ende der Sperre |
| `lastLoginAt` | DateTime | nein | Vom System gesetzt |

**Passkey (`passkey`)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | UUID | ja | |
| `accountId` | UUID | ja | Referenz auf das Konto |
| `credentialId` | Binary | ja | WebAuthn Credential ID (eindeutig) |
| `publicKey` | Binary | ja | Öffentlicher Schlüssel |
| `signCount` | Integer | ja | Zähler zur Erkennung von Klonen |
| `bezeichnung` | String (max. 50) | nein | z. B. «iPhone von Anna» |
| `erstelltAm` | DateTime | ja | |

**Refresh-Token (`refresh_token`)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | UUID | ja | |
| `accountId` | UUID | ja | |
| `tokenHash` | String | ja | Nur der Hash wird gespeichert |
| `gueltigBis` | DateTime | ja | 30 Tage ab Ausstellung |
| `widerrufenAm` | DateTime | nein | Gesetzt bei Abmeldung |

## 🛠️ Technische Hinweise

- **Organisationskonto:** OAuth 2.0 / OpenID Connect mit Microsoft Entra ID (Single-Tenant), Authorization Code Flow mit PKCE. Zuordnung zur Person über die E-Mail-Adresse (Vergleich ohne Beachtung der Gross-/Kleinschreibung) aus dem Claim `email` bzw. `preferred_username`/`upn`; die `externalId` (`oid`) wird beim ersten Login gespeichert. Einrichtung: siehe `../../../documentation/entra-id-oauth.md`.
- **Passkey:** WebAuthn (FIDO2). Challenge serverseitig erzeugen, einmalig verwenden und kurz befristen. `signCount` prüfen.
- **Passwort:** Hashing mit Argon2id oder bcrypt, Mindestlänge und Prüfung gegen häufige Passwörter. Fehlermeldungen ohne Hinweis auf die Existenz des Kontos.
- **Tokens:** JWT als Access-Token, 2 Minuten gültig, signiert. Claims: `sub` (Konto), Rollen, `exp`. Refresh-Token 30 Tage gültig.
- **Refresh-Token im LocalStorage:** Anfällig für XSS. Strikte Content-Security-Policy, kein Inline-Script, Eingaben escapen. Refresh-Token bei jeder Verwendung rotieren und bei Wiederverwendung die ganze Token-Familie widerrufen.
- **API (Vorschlag):**
  - `GET /auth/microsoft/login`, `GET /auth/microsoft/callback`
  - `POST /auth/passkey/options`, `POST /auth/passkey/verify`
  - `POST /auth/login`: Benutzername/Passwort
  - `POST /auth/refresh`
  - `POST /auth/logout`
- **Berechtigung:** Rollenprüfung (Admin, Coach, Spielerin, Eltern/Helfer, Geschäftsstelle) im Backend bei jedem Request, nicht nur im UI.
- **Transport:** Ausschliesslich HTTPS. Brute-Force-Schutz mit Rate-Limiting pro Konto und IP.
- **Protokollierung:** Anmeldungen, Fehlversuche und Sperren loggen, ohne Passwörter oder Tokens.

## ❓ Offene Fragen

- [ ] Was passiert, wenn sich die E-Mail-Adresse einer Person ändert (Entra ID oder Profil)? Nach dem ersten Login wäre die `externalId` der stabilere Schlüssel.
- [ ] Wie werden Passkeys und Passwörter erstmals eingerichtet (Einladungslink, Registrierung durch die Geschäftsstelle)?
- [ ] Wie läuft «Passwort vergessen» für Telefonnummern ab (SMS) und wer bezahlt den Versand?
- [ ] Nach wie vielen Fehlversuchen und für wie lange wird gesperrt?
- [ ] Soll für Admin und Geschäftsstelle eine Zwei-Faktor-Authentifizierung Pflicht sein?
- [ ] Darf ein Konto mehrere Anmeldearten parallel haben (z. B. Passkey und Passwort)?
- [ ] Wie melden sich Minderjährige ohne eigene E-Mail/Telefon an (Anmeldung über Eltern)?
- [ ] Soll der Refresh-Token im LocalStorage bleiben oder in ein HttpOnly-Cookie wechseln?
