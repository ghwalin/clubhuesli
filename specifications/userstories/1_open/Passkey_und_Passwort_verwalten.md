---
name: Passkey und Passwort verwalten
about: Passkeys und Passwort für das eigene Konto einrichten, ändern und zurücksetzen
title: "[Story] Passkey_und_Passwort_verwalten"
labels: ["user-story", "needs-refinement"]
assignees: []
---
> **Hinweis (Sprint 2):** Die Szenarien 3 (Passkey hinzufügen), 6 (Passwort setzen oder ändern), 7 (Passwort-Regeln) und 10 (Chilis-Konto) werden mit [Story] Eigenes_Profil_bearbeiten umgesetzt. Die Einladung (1, 2) wandert nach [Story] [Konto_per_Einladung_aktivieren](../2_doing/Konto_per_Einladung_aktivieren.md) und wird dort verfeinert (Link beim Erfassen der Person, 48 Stunden gültig, neuer Link). Hier bleiben Zugang zurücksetzen (8) und Benachrichtigungen (9); Passkey entfernen und letzte Methode schützen (4, 5) liegen bei beiden.

## 📖 User Story

**Als** Person ohne Organisationskonto (z. B. Spielerin, Eltern, Helfer)
**möchte ich** meine Anmeldemethoden (Passkey, Passwort) selbst einrichten, ändern und zurücksetzen können,
**damit** ich mich sicher anmelden kann und nicht auf die Geschäftsstelle angewiesen bin, wenn ich ein Gerät wechsle oder mein Passwort vergesse.

## 🧭 Kontext & Hintergrund

Personen ohne Chilis-Konto melden sich primär per Passkey an, Passwort ist der Backup-Weg (siehe [Story] Benutzer_authentifizieren). Damit das funktioniert, braucht es einen Weg, das Konto erstmals einzurichten, weitere Passkeys für neue Geräte hinzuzufügen und den Zugang bei Verlust wiederherzustellen. Personen mit Chilis-Konto verwalten ihre Zugangsdaten bei Microsoft, nicht hier.

- Epic: Benutzerverwaltung & Berechtigungen
- Verwandte Stories:
  - [Story] Benutzer_authentifizieren
  - [Story] Benutzerrollen_zuweisen
  - [Story] Natürliche_Personen_verwalten
  - [Story] [Konto_per_Einladung_aktivieren](../2_doing/Konto_per_Einladung_aktivieren.md)

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Konto per Einladung aktivieren *(umgesetzt in [Story] [Konto_per_Einladung_aktivieren](../2_doing/Konto_per_Einladung_aktivieren.md))*
    - **Gegeben** beim Erfassen meiner Person ist ein Einladungslink entstanden und ich habe ihn erhalten,
    - **Wenn** ich den Einladungslink öffne und ein Passwort festlege,
    - **Dann** ist mein Konto aktiv und ich bin angemeldet.

- [ ] **Szenario 2:** Einladungslink ungültig *(umgesetzt in [Story] [Konto_per_Einladung_aktivieren](../2_doing/Konto_per_Einladung_aktivieren.md))*
    - **Gegeben** ein Einladungslink ist älter als 48 Stunden oder wurde bereits verwendet,
    - **Wenn** ich ihn öffne,
    - **Dann** wird die Aktivierung abgelehnt und ich erhalte den Hinweis, einen neuen Link anzufordern.

- [ ] **Szenario 3:** Passkey hinzufügen
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich in meinem Profil «Passkey hinzufügen» wähle, die Prüfung auf dem Gerät bestätige und optional eine Bezeichnung vergebe,
    - **Dann** erscheint der Passkey in meiner Liste und ich kann mich damit anmelden.

- [ ] **Szenario 4:** Passkey entfernen
    - **Gegeben** ich habe mehrere Anmeldemethoden eingerichtet,
    - **Wenn** ich einen Passkey entferne,
    - **Dann** kann er nicht mehr zur Anmeldung verwendet werden.

- [ ] **Szenario 5:** Letzte Anmeldemethode schützen
    - **Gegeben** ich habe nur noch eine Anmeldemethode,
    - **Wenn** ich sie entfernen möchte,
    - **Dann** wird das verhindert und ich erhalte einen Hinweis.

- [ ] **Szenario 6:** Passwort setzen oder ändern
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich ein neues Passwort eingebe, das die Regeln erfüllt (und bei einer Änderung das aktuelle Passwort bestätige),
    - **Dann** wird das Passwort gespeichert und alle anderen Sitzungen werden beendet.

- [ ] **Szenario 7:** Schwaches Passwort
    - **Gegeben** ich setze ein Passwort,
    - **Wenn** es zu kurz ist oder zu den häufig verwendeten Passwörtern gehört,
    - **Dann** wird es abgelehnt und der Grund wird erklärt.

- [x] **Szenario 8:** Zugang zurücksetzen *(per E-Mail-Link, 30 Minuten gültig, einmalig; Rate-Limit 3 Mails pro Konto und 10 Anfragen pro IP-Adresse und Stunde; das neue Passwort meldet nicht an; ein neuer Passkey folgt danach im Profil)*
    - **Gegeben** ich kann mich nicht mehr anmelden,
    - **Wenn** ich «Zugang vergessen» wähle und meine E-Mail-Adresse oder Telefonnummer eingebe,
    - **Dann** erhalte ich (falls das Konto existiert) einen zeitlich begrenzten Link bzw. Code, mit dem ich ein neues Passwort oder einen neuen Passkey einrichten kann. Die Antwort ist in jedem Fall dieselbe, damit nicht erkennbar ist, ob das Konto existiert.

- [x] **Szenario 9:** Benachrichtigung bei Änderungen *(Mail an die Anmelde-Adresse über die Mail-Warteschlange; Passkey hinzugefügt/entfernt, Passwort geändert/zurückgesetzt)*
    - **Gegeben** an meinen Anmeldemethoden wurde etwas geändert (Passkey hinzugefügt/entfernt, Passwort geändert oder zurückgesetzt),
    - **Wenn** die Änderung gespeichert wird,
    - **Dann** erhalte ich eine Benachrichtigung an meine hinterlegte E-Mail-Adresse oder Telefonnummer.

- [ ] **Szenario 10:** Chilis-Konto
    - **Gegeben** ich melde mich mit meinem Chilis-Konto an,
    - **Wenn** ich mein Profil öffne,
    - **Dann** werden keine Funktionen für Passkey und Passwort angeboten, sondern ein Hinweis, dass die Zugangsdaten bei Microsoft verwaltet werden.

## 🗂️ Datenanforderungen / Attribute

Verwendet das Konto einer Person (Spalten von `person`, es gibt keine Tabelle `account` mehr) und die Entität `passkey` aus [Story] Benutzer_authentifizieren; `accountId` ist die ID der Person. Zusätzlich:

**Einladung / Zurücksetzen (`account_token`)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | UUID | ja | |
| `accountId` | UUID | ja | Referenz auf das Konto |
| `zweck` | Enum (`einladung`, `zuruecksetzen`) | ja | |
| `tokenHash` | String | ja | Nur der Hash wird gespeichert |
| `gueltigBis` | DateTime | ja | Einladung **48 Stunden**, Zurücksetzen z. B. 30 Minuten |
| `verwendetAm` | DateTime | nein | Einmalige Verwendung |
| `erstelltVon` | UUID | nein | Bei Einladung: Mitarbeitende der Geschäftsstelle |

## 🛠️ Technische Hinweise

- **Passwortregeln:** Mindestlänge 12 Zeichen, keine Zusammensetzungsregeln, Abgleich mit Liste häufiger/geleakter Passwörter. Hashing mit Argon2id oder bcrypt.
- **Passkeys:** WebAuthn-Registrierung mit serverseitiger Challenge. Pro Konto mehrere Passkeys erlaubt, `credentialId` global eindeutig.
- **Tokens:** Zufällig (mind. 128 Bit), nur als Hash speichern, einmalig verwendbar, kurz befristet.
- **Sensible Aktionen:** Hinzufügen/Entfernen von Methoden und Passwortänderung nur mit frischer Authentifizierung (Re-Authentication).
- **Sitzungen beenden:** Nach Passwortänderung oder Reset alle Refresh-Tokens des Kontos widerrufen.
- **Rate-Limiting:** Für «Zugang vergessen» pro Konto und IP, damit kein Spam über SMS/E-Mail möglich ist.
- **API (Vorschlag):**
  - `POST /accounts/{id}/invitations`: Einladung versenden (Geschäftsstelle)
  - `POST /auth/activate`: Konto per Einladungstoken aktivieren
  - `GET /me/credentials`: Anmeldemethoden auflisten
  - `POST /me/passkeys/options`, `POST /me/passkeys`: Passkey registrieren
  - `DELETE /me/passkeys/{id}`
  - `PUT /me/password`
  - `POST /auth/recovery`, `POST /auth/recovery/complete`

## ❓ Offene Fragen

- [x] Wer löst die Einladung aus: automatisch beim Erfassen der Person oder manuell durch die Geschäftsstelle? → **Automatisch beim Erfassen**; einen neuen Link erzeugt wer Personen erfasst (Admin, Geschäftsstelle, Trainer). Siehe [Story] [Konto_per_Einladung_aktivieren](../2_doing/Konto_per_Einladung_aktivieren.md).
- [x] Wie werden Minderjährige ohne eigene E-Mail/Telefon eingeladen (Kontakt der Eltern)? → **Der Einladungslink wird angezeigt und weitergegeben**: Wer die Person erfasst, sieht den Link und gibt ihn an die Eltern oder das Kind weiter. Der automatische Mailversand der Einladung (Szenario 14 in [Konto per Einladung aktivieren](../2_doing/Konto_per_Einladung_aktivieren.md)) geht an die E-Mail-Adresse der Person, sonst an die Erziehungsberechtigten.
- [x] Wird der SMS-Versand für Zurücksetzen und Benachrichtigungen unterstützt, und wer trägt die Kosten? → **Nein, es gibt keinen SMS-Versand**; «Passwort vergessen» läuft nur per E-Mail (siehe [Benutzer authentifizieren](../2_doing/Benutzer_authentifizieren.md)).
- [x] Soll die Geschäftsstelle einen Zugang für eine Person zurücksetzen können (Support-Fall)? → **Ja:** Die Geschäftsstelle (und wer Personen erfasst) erzeugt einen neuen Einladungslink; frühere Links werden ungültig (siehe [Konto per Einladung aktivieren](../2_doing/Konto_per_Einladung_aktivieren.md), Szenario 6).
- [x] Soll ein Passwort überhaupt Pflicht als Backup sein, oder reichen zwei Passkeys? → **Das Passwort bleibt Pflicht als Backup** (ausser beim Chilis-Konto); Passkeys sind eine Ergänzung.
