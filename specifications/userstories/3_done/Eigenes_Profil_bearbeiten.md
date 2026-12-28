---
name: Eigenes Profil bearbeiten
about: Angemeldete Benutzer ändern ihre E-Mail-Adresse und ihr Passwort und legen einen Passkey an
title: "[Story] Eigenes_Profil_bearbeiten"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (Sprint 3):** Neu umgesetzt und getestet: Passwort mindestens 12 Zeichen mit Prüfung gegen häufige Passwörter (`src/Validation/CommonPasswords.php`), Bestätigung jeder Änderung der Personalien mit dem aktuellen Passwort (ohne Passwort: frische Anmeldung mit Passkey/Microsoft, höchstens 5 Minuten), erstes Passwort ohne bisheriges Passwort, Kontakt-E-Mail (`person.contact_email`, Migration `database/migrate_contact_email.sql`) und lesende Anzeige von Geburtsdatum, Personennummer, J+S-Nummer und Foto-Einwilligung (AHV-Nummer und Notiz nie). Das Chilis-Konto bekommt weiterhin kein Passwort (Szenario 13). Der Versand an die Kontakt-E-Mail folgt mit den Gruppen-Mails.
>
> **Status (Sprint 2):** Alle Szenarien sind umgesetzt, auch 16 und 23 (Benachrichtigungen an die Person und an die Erziehungsberechtigten Minderjähriger; `CredentialNotifier`, getestet in `profil.feature`). Neu umgesetzt und getestet (`tests/behat/features/profil.feature`): die Szenarien 17 bis 19 (eigene Personalien bearbeiten, Namensänderung, Gruppenzuordnungen nur lesend). Getestet in `tests/behat/features/profil.feature`, `tests/behat/ui/profil.feature` (echter Browser mit virtuellem Passkey-Gerät), `tests/unit/ProfileApiTest.php` und `tests/unit/WebAuthnTest.php`. Szenario 11 (Browser ohne Passkey-Unterstützung) und die Anzeige für das Chilis-Konto (13) sind im Browser umgesetzt, aber nicht automatisch geprüft; das Backend (403) ist getestet. Dazu gehört die **Anmeldung mit Passkey** (Szenario 3 von [Story] Benutzer_authentifizieren).

## 📖 User Story

**Als** angemeldete Person mit einem Benutzerkonto
**möchte ich** mein eigenes Profil bearbeiten können (E-Mail-Adresse ändern, Passwort ändern, einen Passkey anlegen),
**damit** ich meine Zugangsdaten selbst aktuell und sicher halten kann und dafür nicht auf die Geschäftsstelle oder einen Admin angewiesen bin.

## 🧭 Kontext & Hintergrund

Bisher setzt ein Admin das Passwort im Tab «Rollen» (siehe [Story] Benutzerrollen_zuweisen); die Person selbst kann nichts ändern. Mit dieser Story bekommt jede angemeldete Person eine Seite **«Mein Profil»** (Link neben dem Namen in der Kopfzeile), auf der sie nur **ihre eigenen** Zugangsdaten sieht und ändert.

Wichtig für die Regeln:

- **Jede natürliche Person ist ein potenzieller Benutzer.** Das Profil ist die Person selbst: E-Mail-Adresse, Passwort und Passkeys gehören zur Person (siehe [Story] Benutzer_authentifizieren).
- **Die Person pflegt ihre eigenen Personalien (Sprint 2):** Vor- und Nachname, Adresse, Telefon und E-Mail-Adresse ändert sie selbst (Szenario 17). **Gruppenzuordnungen sieht sie nur lesend** (Szenario 19), ebenso ihre Rollen; geändert werden sie von der Geschäftsstelle bzw. einem Admin. Dasselbe gilt für Geburtsdatum, Personennummer, AHV- und J+S-Nummer, Einwilligung Foto und die interne Notiz.
- **Auch ein Konto ohne Rolle** hat diesen Basiszugang: Wer über den Einladungslink ein Passwort angelegt hat, kann sich anmelden und seine Personalien pflegen (siehe [Story] [Konto_per_Einladung_aktivieren](Konto_per_Einladung_aktivieren.md)).
- Die **E-Mail-Adresse ist nicht eindeutig** (Familien teilen sich eine Adresse). Sie darf also auch einer anderen Person gehören; nur die Kombination aus E-Mail-Adresse **und** Name darf bei zwei Konten nicht gleich sein, sonst wäre die Anmeldung nicht eindeutig.
- **Chilis-Konto (Microsoft):** Wer sich mit dem Chilis-Konto anmeldet, verwaltet Zugangsdaten bei Microsoft. Für diese Personen werden Passwort und Passkey nicht angeboten.
- **Passkey** (WebAuthn) ist der bevorzugte Weg für Personen ohne Chilis-Konto, das Passwort der Backup-Weg. Ein Passkey nützt erst, wenn die Anmeldung mit Passkey möglich ist (siehe [Story] Benutzer_authentifizieren, Szenario 3); beides gehört deshalb zusammen in denselben Sprint.
- Einladung, «Zugang vergessen» und Benachrichtigungen bleiben in [Story] Passkey_und_Passwort_verwalten. Die Szenarien 3 (Passkey hinzufügen), 6 (Passwort ändern) und 7 (Passwort-Regeln) dieser Story werden hier umgesetzt.

- Epic: Benutzerverwaltung & Berechtigungen
- Verwandte Stories:
  - [Story] Benutzer_authentifizieren
  - [Story] Passkey_und_Passwort_verwalten
  - [Story] Benutzerrollen_zuweisen
  - [Story] Natürliche_Personen_verwalten

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Profil öffnen
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich in der Kopfzeile auf «Mein Profil» klicke,
    - **Dann** sehe ich meinen Namen, meine E-Mail-Adresse, meine Rollen (nur lesend), ob ein Passwort gesetzt ist und die Liste meiner Passkeys. Ich sehe nie das Profil einer anderen Person.

- [x] **Szenario 2:** E-Mail-Adresse ändern
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich eine neue gültige E-Mail-Adresse eingebe, mein aktuelles Passwort zur Bestätigung eingebe und speichere,
    - **Dann** ist die neue Adresse gespeichert, ich bin weiterhin angemeldet und melde mich künftig mit der neuen Adresse an.

- [x] **Szenario 3:** Ungültige E-Mail-Adresse
    - **Gegeben** ich ändere meine E-Mail-Adresse,
    - **Wenn** die Adresse kein gültiges Format hat oder fehlt,
    - **Dann** wird nicht gespeichert und das Feld wird mit einem Hinweis markiert. Ein Konto braucht immer eine E-Mail-Adresse.

- [x] **Szenario 4:** Adresse mit Namen bereits vergeben
    - **Gegeben** eine andere Person mit demselben Namen hat bereits ein Konto mit der neuen E-Mail-Adresse,
    - **Wenn** ich speichere,
    - **Dann** wird nicht gespeichert und ich sehe die Meldung «Diese Kombination aus E-Mail-Adresse und Name hat bereits ein Konto». Ich wende mich an die Geschäftsstelle.

- [x] **Szenario 5:** Gemeinsame E-Mail-Adresse erlaubt
    - **Gegeben** meine Mutter hat ein Konto mit der Adresse «familie@muster.ch» und ich heisse anders,
    - **Wenn** ich dieselbe Adresse als meine eingebe,
    - **Dann** wird sie gespeichert. Bei der Anmeldung werde ich danach zusätzlich nach meinem Namen gefragt.

- [x] **Szenario 6:** Bestätigung mit dem Passwort *(Änderung: gilt neu für jede Änderung der Personalien)*
    - **Gegeben** ich ändere meine E-Mail-Adresse, mein Passwort oder meine Personalien (Name, Adresse, Telefon, Kontakt-E-Mail),
    - **Wenn** das eingegebene aktuelle Passwort falsch ist,
    - **Dann** wird nicht gespeichert und ich sehe die Meldung «Das aktuelle Passwort ist falsch». Es wird nichts geändert,
    - **Und** habe ich kein Passwort, bestätige ich stattdessen mit einer frischen Anmeldung (Szenario 21).
    - Sobald der E-Mail-Versand steht, gilt eine geänderte E-Mail-Adresse erst nach dem Bestätigungslink an die neue Adresse; bis dahin gilt die alte.

- [x] **Szenario 7:** Passwort ändern
    - **Gegeben** ich bin angemeldet und habe ein Passwort,
    - **Wenn** ich mein aktuelles Passwort, ein neues Passwort und dessen Wiederholung eingebe und speichere,
    - **Dann** ist das neue Passwort gespeichert (gehasht). Meine anderen Sitzungen werden beendet, die aktuelle bleibt bestehen. Mit dem alten Passwort kann ich mich nicht mehr anmelden.

- [x] **Szenario 8:** Neues Passwort ungültig *(Änderung: 12 Zeichen, Prüfung auf häufige Passwörter)*
    - **Gegeben** ich setze ein neues Passwort,
    - **Wenn** es zu kurz ist (weniger als 12 Zeichen), auf der Liste häufiger Passwörter steht, mit dem aktuellen Passwort übereinstimmt oder von der Wiederholung abweicht,
    - **Dann** wird es abgelehnt und der Grund erklärt («Passwort: mindestens 12 Zeichen», «Dieses Passwort ist zu häufig», «Die Passwörter stimmen nicht überein»). Bestehende Passwörter mit 8 bis 11 Zeichen bleiben gültig, bis sie geändert werden.

- [x] **Szenario 9:** Passkey anlegen
    - **Gegeben** ich bin angemeldet und mein Browser unterstützt Passkeys,
    - **Wenn** ich «Passkey hinzufügen» wähle, die Prüfung auf meinem Gerät bestätige (Biometrie, PIN oder Sicherheitsschlüssel) und optional eine Bezeichnung eingebe (z. B. «iPhone von Anna»),
    - **Dann** erscheint der Passkey in meiner Liste (mit Bezeichnung und Datum) und ich kann mich damit anmelden. Ich kann **mehrere Passkeys** anlegen, einen pro Gerät (z. B. Smartphone, Laptop, Desktop, Sicherheitsschlüssel); die Anzahl ist nicht begrenzt.

- [x] **Szenario 10:** Passkey-Anlegen abgebrochen
    - **Gegeben** ich habe «Passkey hinzufügen» gewählt,
    - **Wenn** ich die Prüfung auf dem Gerät abbreche oder sie fehlschlägt,
    - **Dann** wird kein Passkey gespeichert und ich sehe einen Hinweis, es erneut zu versuchen. Ein Passkey, der schon auf diesem Gerät besteht, wird nicht doppelt angelegt.

- [x] **Szenario 11:** Browser ohne Passkey-Unterstützung
    - **Gegeben** mein Browser oder meine Verbindung unterstützt keine Passkeys (z. B. kein HTTPS),
    - **Wenn** ich mein Profil öffne,
    - **Dann** ist «Passkey hinzufügen» nicht verfügbar und ein Hinweis erklärt, warum. Passwort und E-Mail-Adresse kann ich weiterhin ändern.

- [x] **Szenario 12:** Passkey entfernen
    - **Gegeben** ich habe mindestens zwei Anmeldemethoden (z. B. Passwort und Passkey),
    - **Wenn** ich einen Passkey entferne,
    - **Dann** kann er nicht mehr zur Anmeldung verwendet werden. Die letzte Anmeldemethode kann ich nicht entfernen (siehe [Story] Passkey_und_Passwort_verwalten, Szenarien 4 und 5).

- [x] **Szenario 13:** Chilis-Konto
    - **Gegeben** ich melde mich mit dem Chilis-Konto an (Microsoft),
    - **Wenn** ich mein Profil öffne,
    - **Dann** sehe ich meine Rollen nur lesend und einen Hinweis, dass meine Zugangsdaten bei Microsoft verwaltet werden. Passwort, Passkey und E-Mail-Adresse werden nicht angeboten; meine übrigen Personalien (Adresse, Telefon) und meine Kontakt-E-Mail kann ich wie alle anderen bearbeiten (Szenarien 17 und 20), bestätigt mit einer frischen Anmeldung (Szenario 21).

- [x] **Szenario 14:** Nur das eigene Profil
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich versuche, über die API das Profil, das Passwort oder die Passkeys einer anderen Person zu ändern,
    - **Dann** ist das nicht möglich: Die Profil-Endpunkte arbeiten immer mit der angemeldeten Person, es gibt keine Person-ID als Parameter.

- [x] **Szenario 15:** Nicht angemeldet
    - **Gegeben** ich bin nicht angemeldet,
    - **Wenn** ich die Profilseite oder die Profil-API aufrufe,
    - **Dann** werde ich zur Anmeldung geleitet bzw. die API antwortet mit `401 Unauthorized`.

- [x] **Szenario 16:** Benachrichtigung bei Änderungen *(Passwort, Passkeys und E-Mail-Adresse; die Mail bei einer Adressänderung geht an die bisherige Adresse und nennt die neue nur maskiert)*
    - **Gegeben** ich habe meine E-Mail-Adresse, mein Passwort oder meine Passkeys geändert,
    - **Wenn** die Änderung gespeichert wird,
    - **Dann** erhalte ich eine Benachrichtigung an meine (bei einer Adressänderung: bisherige) E-Mail-Adresse.

- [x] **Szenario 17:** Eigene Personalien bearbeiten *(neu in Sprint 2; Änderung: mit Bestätigung)*
    - **Gegeben** ich bin angemeldet — auch ohne Rolle,
    - **Wenn** ich in meinem Profil Vorname, Nachname, Adresse oder Telefonnummer ändere, mit dem aktuellen Passwort (bzw. einer frischen Anmeldung, Szenario 21) bestätige und speichere,
    - **Dann** sind die Änderungen gespeichert und überall sichtbar (es ist derselbe Personen-Datensatz, den die Geschäftsstelle pflegt). Die Validierung ist dieselbe wie im Personenformular (siehe [Story] [Natürliche_Personen_verwalten](../3_done/Natürliche_Personen_verwalten.md)).

- [x] **Szenario 18:** Namensänderung mit Konflikt *(neu in Sprint 2)*
    - **Gegeben** ich ändere meinen Namen und teile meine E-Mail-Adresse mit anderen Personen,
    - **Wenn** die neue Kombination aus E-Mail-Adresse und Name bereits bei einem anderen Konto besteht,
    - **Dann** wird nicht gespeichert und ich sehe die Meldung «Diese Kombination aus E-Mail-Adresse und Name hat bereits ein Konto» — sonst wäre die Anmeldung nicht eindeutig (siehe [Story] Benutzer_authentifizieren). Nach der Änderung melde ich mich mit dem neuen Namen an.

- [x] **Szenario 19:** Gruppenzuordnungen nur lesend *(neu in Sprint 2)*
    - **Gegeben** ich bin angemeldet und bin Mitglied in Gruppen oder Teams,
    - **Wenn** ich mein Profil öffne,
    - **Dann** sehe ich meine Gruppen- und Teamzuordnungen der aktuellen Saison (mit Rolle, z. B. Spielerin oder Coach) **nur lesend**: Es gibt keine Möglichkeit, sie zu ändern, und das Backend lehnt solche Anfragen ab (`403 Forbidden`). Für Änderungen wende ich mich an die Geschäftsstelle.

- [x] **Szenario 20:** Kontakt-E-Mail hinterlegen
    - **Gegeben** ich bin angemeldet (mit Passwort, Passkey oder Chilis-Konto),
    - **Wenn** ich im Profil eine abweichende Kontakt-E-Mail-Adresse eingebe, bestätige und speichere,
    - **Dann** gehen Gruppen-Mails an diese Adresse, während die Anmeldung weiterhin über meine Konto-E-Mail bzw. das Chilis-Konto läuft,
    - **Und** lasse ich das Feld leer, gehen die Mails an meine normale E-Mail-Adresse,
    - **Und** die Kontakt-E-Mail muss ein gültiges Format haben und zählt nicht für die Anmeldung (keine Namensfrage, keine Eindeutigkeitsprüfung).

- [x] **Szenario 21:** Passwort setzen ohne bisheriges Passwort *(umgesetzt in Sprint 3)*
    - **Gegeben** ich habe kein Passwort (nur Passkey, kein Chilis-Konto) und habe mich vor höchstens 5 Minuten mit Passkey angemeldet,
    - **Wenn** ich ein neues Passwort mit Wiederholung eingebe und speichere,
    - **Dann** wird es ohne Angabe eines aktuellen Passworts gespeichert (Regeln wie Szenario 8),
    - **Und** ist meine Anmeldung älter als 5 Minuten, muss ich mich zuerst erneut mit Passkey anmelden.
    - Ein Chilis-Konto bekommt kein Passwort (Szenario 13); sein Zugang wird bei Microsoft verwaltet.
    - Die frische Anmeldung per Passkey oder Microsoft ersetzt das aktuelle Passwort bei der Bestätigung von Personalienänderungen (Szenario 6 bzw. 17); bei der E-Mail-Adresse gilt das nur für Passkey-Konten, da ein Chilis-Konto sie nicht ändert.

- [x] **Szenario 22:** Weitere Angaben lesend sehen
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich mein Profil öffne,
    - **Dann** sehe ich Geburtsdatum, Personennummer, J+S-Nummer und Einwilligung Foto nur lesend; Änderungen macht die Geschäftsstelle,
    - **Und** die interne Notiz sehe ich nicht (auch nicht über die API); die AHV-Nummer ist verdeckt (siehe [Sensible Daten und Kinderprofile](Sensible_Daten_und_Kinderprofile.md)).

- [x] **Szenario 23:** Eltern informieren bei Änderungen Minderjähriger *(die Mail nennt nur, was geändert wurde, nie die Werte)*
    - **Gegeben** ich bin minderjährig, habe ein eigenes Konto und meine Erziehungsberechtigten sind erfasst,
    - **Wenn** ich mein Profil ändere,
    - **Dann** werden meine Erziehungsberechtigten über die Änderung informiert. Bis dahin ändern Minderjährige ihr Profil ohne Information.

## 🗂️ Datenanforderungen / Attribute

Es gibt keine neuen Tabellen für E-Mail-Adresse und Passwort: Sie liegen in der Tabelle `person` (siehe [Story] Benutzer_authentifizieren). Neu sind der Passkey und der Zeitpunkt der letzten Änderung der Zugangsdaten (`person.credentials_changed_at`).

**Profil (Sicht der Person)**

| Attribut | Typ | Änderbar | Validierung / Regeln |
|---|---|---|---|
| Name (Vor-/Nachname) | Text | ja | je 2 – 50 Zeichen; Kombination mit der E-Mail-Adresse darf bei Konten nicht doppelt sein (Szenario 18) |
| Adresse | siehe «Adressen verwalten» | ja | optional; gleiche Validierung wie im Personenformular |
| Telefon | Text | ja | gleiche Validierung wie im Personenformular |
| E-Mail-Adresse | Text | ja | gültiges Format, Pflicht; **nicht eindeutig**, aber Kombination mit dem Namen darf bei Konten nicht doppelt sein; Bestätigung mit dem aktuellen Passwort (später zusätzlich Link an die neue Adresse) |
| Kontakt-E-Mail | Text | ja | optional; gültiges Format; für Gruppen-Mails; nicht für die Anmeldung (Szenario 20) |
| Rollen | Liste | nein | nur lesend; ein Admin ändert sie (siehe [Story] Benutzerrollen_zuweisen) |
| Passwort | Text | ja | mindestens 12 Zeichen, nicht auf der Liste häufiger Passwörter; aktuelles Passwort (bzw. frische Anmeldung) und Wiederholung nötig; nur als Hash gespeichert |
| Passkeys | Liste | hinzufügen, entfernen | pro Person **mehrere** (ein Gerät = ein Passkey), keine Obergrenze; Bezeichnung optional, max. 50 Zeichen |
| Gruppen- und Teamzuordnungen | Liste | nein | nur lesend (Szenario 19); gepflegt von der Geschäftsstelle |
| Geburtsdatum, Personennummer, J+S-Nummer, Einwilligung Foto | – | nein | nur lesend; ändern kann nur Admin und Geschäftsstelle (Szenario 22) |
| AHV-Nummer | – | nach Bestätigung | verdeckt, siehe [Sensible Daten und Kinderprofile](Sensible_Daten_und_Kinderprofile.md) |
| Notiz | – | nein | nicht sichtbar; nur Admin und Geschäftsstelle |

**Passkey (Tabelle `passkey`)**: `id`, `person_id`, `credential_id` (eindeutig), `public_key` (PEM), `sign_count`, `label`, `created_at`, `last_used_at`.

## 🛠️ Technische Hinweise

- **Eigenes Profil:** Alle Endpunkte unter `/me` und ohne Person-ID; das Backend nimmt immer die angemeldete Person aus der Sitzung.
- **Frische Authentifizierung:** E-Mail-Adresse, Passwort und Personalien ändern verlangt das aktuelle Passwort (Re-Authentication); wer kein Passwort hat, bestätigt mit einer Anmeldung per Passkey oder Microsoft, die höchstens 5 Minuten zurückliegt (Zeitpunkt der letzten Anmeldung in der Sitzung). Das Passwort wird nie in Antworten zurückgegeben.
- **Passkey:** WebAuthn-Registrierung (`navigator.credentials.create`) mit serverseitiger Challenge: einmalig, 5 Minuten gültig, an die Sitzung gebunden. Unterstützt sind ES256 und RS256; die Attestation wird nicht geprüft («none»). Der Passkey wird als auffindbare Anmeldedaten (discoverable credential) angelegt, damit die Anmeldung ohne E-Mail-Adresse klappt. Server speichert `credentialId` und `publicKey`, prüft Origin und RP-ID. `excludeCredentials` verhindert doppelte Passkeys pro Gerät. WebAuthn funktioniert nur über HTTPS (oder `localhost`).
- **Sitzungen beenden:** Der Zeitpunkt der letzten Änderung der Zugangsdaten steht an der Person (`credentials_changed_at`, Millisekunden). Eine Sitzung merkt sich ihren Anmeldezeitpunkt; ist die Änderung jünger, gilt die Sitzung nicht mehr. Die Sitzung, in der das Passwort geändert wird, bleibt gültig. Dasselbe gilt für gesperrte Konten: sie beenden laufende Sitzungen.
- **Doppelte Konten:** Die Prüfung «E-Mail-Adresse und Name» läuft in der Anwendung (wie bei der Rollenzuweisung), weil MySQL sie nicht tabellenübergreifend erzwingen kann.
- **Chilis-Konto:** Erkennbar an der verknüpften Microsoft-Objekt-ID (`externalId`). Passwort und Passkey werden für diese Personen weder angeboten noch vom Backend angenommen.
- **API (umgesetzt):**
  - `GET /me/profile`: Name, E-Mail-Adresse, Rollen, `hasPassword`, `microsoftLinked`, Passkeys
  - `PUT /me/profile`: Vorname, Nachname, Adresse, Telefon (Szenarien 17 und 18; fehlende Felder bleiben unverändert, andere Felder werden ignoriert)
  - `GET /me/memberships`: Gruppen- und Teamzuordnungen der aktuellen Saison, nur lesend (Szenario 19; Änderungen lehnt das Backend mit `403` ab)
  - `PUT /me/email`: `email`, `currentPassword`
  - `PUT /me/password`: `currentPassword`, `newPassword`
  - `POST /me/passkeys/options`: Challenge und Optionen für die Registrierung
  - `POST /me/passkeys`: Antwort des Geräts speichern (`credential`, `label` optional)
  - `DELETE /me/passkeys/{id}`
  - Anmeldung: `POST /auth/passkey/options`, `POST /auth/passkey/verify`
- **Oberfläche:** Link «Mein Profil» in der Kopfzeile (neben dem Namen); drei Abschnitte «E-Mail-Adresse», «Passwort» und «Passkeys»; Fehlermeldungen pro Feld wie im Personenformular.
- **Tests:** Behat (API: E-Mail, Passwort, 401/403, Chilis-Konto), PHPUnit für die Passkey-Prüfung mit festen Testdaten; die Passkey-Erstellung im Browser (Szenarien 9 bis 11) lässt sich mit einem virtuellen Authenticator (Chrome DevTools) automatisieren.

## ❓ Offene Fragen

- [x] Muss eine geänderte E-Mail-Adresse bestätigt werden (Link an die neue Adresse), bevor sie gilt? Das braucht den E-Mail-Versand; bis dahin gilt die Bestätigung mit dem Passwort. → **Vorerst genügt die Bestätigung mit dem Passwort.** Sobald der E-Mail-Versand steht, kommt zusätzlich ein Bestätigungslink an die neue Adresse; bis zur Bestätigung gilt die alte Adresse.
- [x] Darf eine Person mit Chilis-Konto eine abweichende Kontakt-E-Mail-Adresse für Gruppen-Mails hinterlegen? → **Ja.** Es gibt ein zusätzliches Feld «Kontakt-E-Mail» (optional): Gruppen-Mails gehen an diese Adresse, die Anmeldung bleibt über die Chilis-Adresse bzw. die Konto-E-Mail. Umgesetzt (Sprint 3).
- [x] Soll das Mindestpasswort 8 oder 12 Zeichen sein (siehe [Story] Passkey_und_Passwort_verwalten) und gegen eine Liste häufiger Passwörter geprüft werden? → **12 Zeichen**, geprüft gegen eine Liste häufiger Passwörter, keine weiteren Komplexitätsregeln. Bestehende Passwörter bleiben gültig, bis sie geändert werden. Umgesetzt (Sprint 3); gilt auch für den Einladungslink und für die Story Passkey_und_Passwort_verwalten.
- [x] Wie legt eine Person ohne Passwort (z. B. nur Passkey) ein Passwort an, ohne das aktuelle Passwort zu kennen? (Vorschlag: frische Anmeldung mit dem Passkey statt aktuelles Passwort.) → **Über eine frische Anmeldung mit Passkey oder Microsoft** (nicht älter als wenige Minuten, Vorschlag 5 Minuten) statt des aktuellen Passworts. Ist die Anmeldung älter, wird sie erneut bestätigt. Umgesetzt (5 Minuten).
- [x] Soll die Person Vor- und Nachname selbst ändern dürfen (z. B. bei Heirat)? → **Ja** (Szenario 17); weil der Name Teil der Anmeldung ist, wird die Kombination mit der E-Mail-Adresse geprüft (Szenario 18).
- [x] Soll auch die Postadresse oder Telefonnummer im Profil änderbar sein? → **Ja**, sie gehören zu den eigenen Personalien (Szenario 17).
- [x] Welche weiteren Felder gehören dazu — Geburtsdatum, Personennummer, AHV- und J+S-Nummer, Einwilligung Foto? Vorschlag: nur lesend bzw. gar nicht sichtbar, weil sie Verwaltung und Abrechnung betreffen (die AHV-Nummer ist besonders sensibel). → **Lesend sichtbar:** Geburtsdatum, Personennummer, J+S-Nummer und Einwilligung Foto; Änderungen macht die Geschäftsstelle. **Nicht sichtbar:** AHV-Nummer und interne Notiz. Umgesetzt (Sprint 3).
- [x] Braucht eine Änderung der Personalien (anders als bei E-Mail-Adresse und Passwort) ebenfalls die Bestätigung mit dem Passwort? → **Ja, bei jeder Änderung.** Auch Name, Adresse und Telefon werden mit dem aktuellen Passwort bestätigt, bei Personen ohne Passwort mit einer frischen Anmeldung per Passkey oder Microsoft (siehe oben). Umgesetzt (Sprint 3).
- [x] Sollen Minderjährige mit eigenem Konto ihr Profil ohne Wissen der Erziehungsberechtigten ändern dürfen? → **Sie dürfen ihr Profil ändern, die Erziehungsberechtigten werden darüber informiert.** Das braucht Benachrichtigungen (späterer Sprint) und die Beziehung Eltern ↔ Kind (eigene Eltern-Story); bis dahin ändern Minderjährige ihr Profil ohne Information.
