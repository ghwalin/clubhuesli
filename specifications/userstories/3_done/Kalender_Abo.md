---
name: Kalender-Abo
about: Trainings, Matches und Helfereinsätze als ICS-Abo im persönlichen Kalender anzeigen
title: "[Story] Kalender_Abo"
labels: ["user-story"]
assignees: []
---

> **Status (17.12.2026):** Umgesetzt und getestet (`tests/behat/features/kalender_abo.feature`, `kalender_abo_helfer.feature`, `tests/unit/IcsBuilderTest.php`): Feed `GET /calendar/{token}.ics`, Profil-Tab «Kalender», Route `#/termine/{id}`, Eltern-Feed.

## 📖 User Story

**Als** Spieler/in, Coach oder Helfer/in
**möchte ich** meine Trainings, Matches und Helfereinsätze als Abo in meinem persönlichen Kalender (Outlook, Google, Apple …) sehen und mich über einen Link im Termin direkt in der App an- oder abmelden,
**damit** ich alle Termine ohne Umweg über die App im Blick habe und meine Antwort trotzdem schnell erfassen kann.

## 🧭 Kontext & Hintergrund

Jede Person kann sich einen persönlichen, geheimen Link erzeugen und damit ihren Kalender einbinden. Das ist ein **ICS-Abo** (`webcal://…/calendar/{token}.ics`): Der Kalender holt den Feed selbst ab (Google: mehrere Stunden bis ca. 1 Tag, Outlook: einige Stunden). Das Abo ist nur lesbar. Zu- und Absagen erfolgen **in der App**, nicht im Kalender.

Der Feed ist die **einzige** Kalenderanbindung. Separate Kalendereinladungen (iMIP) 4 Wochen vor dem Termin entfallen; die frühere Story «Kalendereinladungen_iMIP» wurde gestrichen.

Der Feed enthält:

- **Trainings und Matches** der eigenen Teams und Gruppen. Der Titel nennt den Status der Person, z. B. «Training U15 (offen)», «Training U15 (zugesagt)» oder «Training U15 (abgemeldet)»; ein abgesagter Termin heisst «Abgesagt: Training U15». In der Beschreibung steht ein Link, der in der App direkt zu diesem Termin führt, damit sich die Person dort an- oder abmelden kann.
- **Helfereinsätze**, die die Person übernommen hat. Eigene Einsätze sieht sie nur, wenn sie zugesagt hat; deshalb gibt es hier keine Statusangabe im Titel.

Der Status im Titel stimmt nur, solange der Kalender den Feed neu abholt. Das ist in der Anleitung zu erwähnen.

Dies ist Etappe 1 der Kalenderanbindung. Sie ist klein, sofort nützlich und braucht keinen E-Mail-Versand. Sprint 3 stellt «Benachrichtigungen» bewusst zurück.

- Epic: Kalenderanbindung (Training und Matches)
- Verwandte Stories:
  - [Story] Terminerinnerungen_per_Mail (Etappe 2)
  - [Story] An_und_Abmeldung_für_Trainings_und_Matches
  - [Story] Eigenes_Profil_bearbeiten

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Abo-Link erzeugen und abrufen
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich in meinem Profil «Kalender abonnieren» öffne und den Link erzeuge,
    - **Dann** sehe ich meinen persönlichen, geheimen Abo-Link (`webcal://`) mit Anleitung für Outlook, Google und Apple,
    - **Und** der Link wird nur direkt nach dem Erzeugen angezeigt (gespeichert wird nur sein Hash); geht er verloren, erzeuge ich einen neuen.

- [x] **Szenario 2:** Termine erscheinen im Kalender
    - **Gegeben** ich habe den Abo-Link in meinem Kalender eingetragen,
    - **Wenn** ein Training oder Match meiner Teams erfasst, geändert oder abgesagt wird,
    - **Dann** erscheint die Änderung beim nächsten Abruf des Kalenders,
    - **Und** der Termin enthält Titel, Datum, Zeit (korrekt mit Zeitzone `Europe/Zurich`), Ort und Treffpunkt.

- [x] **Szenario 3:** Teilnahmestatus im Titel
    - **Gegeben** ich habe mich zu einem Training oder Match an- oder abgemeldet (oder noch nicht geantwortet),
    - **Wenn** der Kalender den Feed abruft,
    - **Dann** zeigt der Titel meinen Status, z. B. «Training U15 (zugesagt)», «Training U15 (abgemeldet)» oder «Training U15 (offen)»,
    - **Und** Abmeldegründe sind nie im Feed enthalten.

- [x] **Szenario 4:** Link zur App im Termin
    - **Gegeben** ich sehe ein Training oder Match in meinem Kalender,
    - **Wenn** ich die Terminbeschreibung öffne,
    - **Dann** enthält sie einen Link, der in der App direkt zu diesem Termin führt,
    - **Und** ich kann mich dort an- oder abmelden (nach Anmeldung in der App; der Link enthält keinen Zugriffsschlüssel).

- [x] **Szenario 5:** Eigene Helfereinsätze
    - **Gegeben** ich habe einen Helfereinsatz übernommen,
    - **Wenn** der Kalender den Feed abruft,
    - **Dann** erscheint der Einsatz mit Datum, Zeit, Ort und Einsatzart, ohne Statusangabe im Titel,
    - **Und** Einsätze, für die ich nicht zugesagt habe, und Einsätze anderer Personen erscheinen nie.

- [x] **Szenario 6:** Link widerrufen
    - **Gegeben** ich habe einen Abo-Link,
    - **Wenn** ich ihn widerrufe oder neu erzeuge,
    - **Dann** liefert der alte Link keine Daten mehr (HTTP 404),
    - **Und** der neue Link ist sofort gültig.

- [x] **Szenario 7:** Nur eigene Termine
    - **Gegeben** ich bin Mitglied bestimmter Teams und Gruppen,
    - **Wenn** der Feed abgerufen wird,
    - **Dann** enthält er nur Termine meiner Teams und Gruppen und nie Termine anderer.

- [x] **Szenario 8:** Abgesagte Termine
    - **Gegeben** ein Termin wurde abgesagt,
    - **Wenn** der Kalender den Feed abruft,
    - **Dann** ist der Termin als abgesagt markiert (`STATUS:CANCELLED`) und nicht mehr als normaler Termin sichtbar.

- [x] **Szenario 9:** Termine der Kinder im Feed der Eltern
    - **Gegeben** ich bin als erziehungsberechtigt mit einem Kind verknüpft,
    - **Wenn** der Kalender den Feed abruft,
    - **Dann** enthält er zusätzlich die Trainings, Matches und zugesagten Helfereinsätze des Kindes, mit dem Namen des Kindes und seinem Status im Titel, z. B. «Training U12 – Lia (zugesagt)»,
    - **Und** der Termin enthält keinen Link zum Antworten (Eltern antworten in der App unter «Meine Termine»),
    - **Und** Termine von Kindern anderer Eltern erscheinen nie.

## 🗂️ Datenanforderungen / Attribute

**Neu: `calendar_feed`** (geheimer, widerrufbarer Abo-Link)

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `person_id` | BINARY(16) | ja | Primärschlüssel, Referenz auf die Person |
| `token_hash` | CHAR(64) | ja | Hash des Tokens, eindeutig (Token selbst wird nicht gespeichert) |
| `created_at` | TIMESTAMP | ja | |

Widerrufen oder neu erzeugen ersetzt bzw. löscht die Zeile; der alte Link kennt dann niemand mehr (404). Ein `sequence` an `team_event` braucht es nicht: Der Kalender holt den ganzen Feed neu ab.

Ein Kalendermodus (`calendar_mode`) entfällt: Wer keinen Link erzeugt, hat kein Abo; wer ihn widerruft, hat keines mehr.

## 🛠️ Technische Hinweise

- **Stack:** PHP 8.3 ohne Framework, MySQL, `team_event` in lokaler Zeit.
- **`CalendarFeedController`:** `GET /calendar/{token}.ics` liefert Trainings, Matches und Gruppentermine der Person sowie ihre zugesagten Helfereinsätze.
- **`IcsBuilder`:** schreibt die Datei selbst (keine zusätzliche Bibliothek nötig); Zeiten werden in UTC ausgegeben. `UID` = Event-ID. Der Status gehört in `SUMMARY`, der App-Link in `DESCRIPTION` (zusätzlich in `URL`).
- **Link zum Termin:** `#/termine/{event_id}` (umgesetzt) zeigt den Termin oben auf «Meine Termine» mit den Buttons zum An- und Abmelden; `GET /api/me/termine/{id}` liefert ihn. Ist die Person nicht angemeldet, führt der Login (Passwort oder Passkey) danach zum Termin.
- **Sicherheit:** Token ausreichend lang und zufällig, nur der Hash wird gespeichert. Abmeldegründe und andere persönliche Angaben nie in den Feed. Der App-Link enthält kein Token und ermöglicht kein Antworten ohne Login.
- **Caching:** `ETag` (Hash des Inhalts, `304` bei `If-None-Match`); der Feed enthält ein stündliches Abrufintervall (`REFRESH-INTERVAL`).
- **Routen:** `GET /calendar/{token}.ics` (ohne Login, ausserhalb von `/api`, wie der Microsoft-Callback in `.htaccess`, `dev_router.php` und nginx), `GET/POST/DELETE /api/me/calendar` für Status, Erzeugen/Erneuern und Widerrufen.

## 🚫 Nicht im Umfang (Out of Scope)

- Zu- und Absagen aus dem Kalender (keine Kalendereinladungen, kein iMIP).
- E-Mail-Versand und Erinnerungen (siehe «Terminerinnerungen_per_Mail»).
- Direkte Anbindung per Microsoft Graph oder Google Calendar API.
- Offene Helfereinsätze, für die sich die Person noch nicht gemeldet hat.
- Das Anmelden des Kindes durch die Eltern (eigene Story).

## ❓ Offene Fragen

- [x] Soll der Abo-Link pro Person oder zusätzlich pro Team angeboten werden? → **Nur pro Person**: ein persönlicher, geheimer Link; es gibt keinen Team-Link.
- [x] Braucht es einen Kalendermodus (`none`, `feed`, `feed_invite`)? → **Nein.** Mit dem Wegfall der Einladungen genügt der Link: erzeugen, widerrufen, neu erzeugen.
- [x] Wie sollen Eltern und Kinder behandelt werden (Termine der Kinder im Feed der Eltern)? → **An Kind und Eltern:** Erinnerungen und der Kalender-Feed gehen an das Kind (falls erreichbar) und an die Erziehungsberechtigten (Verknüpfung Erziehungsberechtigte ↔ Kind wie bei der Ausschreibung, gemeinsame Adressen nur einmal); der Feed der Eltern enthält die Termine der Kinder. Eltern sehen die Termine nur, solange das Kind minderjährig ist, und antworten in der App, siehe [Eltern und Kinder verknüpfen](Eltern_und_Kinder_verknüpfen.md).

## 📏 Schätzung & Priorität

| Feld         | Wert                         |
|--------------|------------------------------|
| Story Points | <!-- 1, 2, 3, 5, 8, 13 -->   |
| Priorität    | <!-- Hoch / Mittel / Tief --> |
| Sprint       |                              |

## ☑️ Definition of Ready

- [ ] Story ist verständlich und vom Team besprochen
- [ ] Akzeptanzkriterien sind definiert und testbar
- [ ] Abhängigkeiten sind geklärt
- [ ] Story ist geschätzt
- [ ] Story passt in einen Sprint

## 🏁 Definition of Done

- [ ] Code implementiert und reviewed
- [ ] Alle Akzeptanzkriterien erfüllt
- [ ] Unit- und Integrationstests geschrieben und grün
- [ ] Dokumentation aktualisiert
- [ ] Vom Product Owner abgenommen
