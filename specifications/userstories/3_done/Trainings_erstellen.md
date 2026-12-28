---
name: Trainings und Matches erstellen
about: Trainings und Matches pro Team erfassen, ändern und löschen
title: "[Story] Training_erstellen"
labels: ["user-story", "needs-refinement"]
assignees: []
---
> **Status (Sprint 3):** Umgesetzt und getestet (`tests/behat/features/termine.feature`, `tests/unit/TeamEventTest.php`): die Szenarien 1 bis 9 für Trainings und Matches. Oberfläche: Button «Termine» in der Teamansicht (`#/teams/{id}/termine`). Datenbank: `database/migrate_events.sql` (Tabelle `team_event`). **Abweichungen:** Datum und Zeiten werden als lokale Zeit (Europe/Zurich) gespeichert, nicht in UTC (eine Serie behält so ihre Uhrzeit über die Zeitumstellung); Benachrichtigungen fehlen (eigener Sprint); das **Zurücksetzen der Teilnahmen** bei verschobenem Termin (Szenario 6) und das **Löschen der Teilnahmen** (Szenario 8) kommen mit der Story An_und_Abmeldung, die Teilnahme gibt es noch nicht. Die Rolle Admin und Geschäftsstelle lesen den Kalender, ändern aber nichts. **Neu umgesetzt (Szenarien 5 bis 8):** zweiwöchentliche Serien (`repeat = zweiwoechentlich`); beim Ändern, Absagen und Löschen einer Serie gilt der Parameter `scope` (`dieser`, Standard, oder `folgende`: dieser und alle folgenden; ein neues Datum verschiebt die folgenden Termine um dieselbe Anzahl Tage); ein Termin mit mindestens einer Teilnahme lässt sich nicht löschen (`409`), nur absagen, bei `scope=folgende` werden solche Termine abgesagt statt gelöscht (Antwort `deleted`/`cancelled`). Getestet in `tests/behat/features/termine.feature` und `teilnahme.feature`. Die Wahl «dieser oder alle folgenden» steht in der Oberfläche beim Bearbeiten (Auswahl im Formular), Absagen und Löschen (zwei Schaltflächen).

## 📖 User Story

**Als** Coach
**möchte ich** die Trainings und Matches für mein Team erfassen, ändern und löschen,
**damit** die Spieler/innen wissen, wann und wo trainiert oder gespielt wird, und ich die Teilnahme planen kann.

## 🧭 Kontext & Hintergrund

Coaches organisieren Trainings und Matches heute über verschiedene Kanäle (Chat, E-Mail, mündlich). Dadurch fehlt ein zentraler Überblick, und Spieler/innen verpassen Änderungen oder Absagen. Mit dieser Story bekommt jedes Team einen eigenen Kalender mit Trainings und Matches, den der Coach selbst pflegt.

**Sprint 3:** Matches werden vom Coach **von Hand** erfasst. Der Import aus dem Verbandsspielplan und das Aufgebot folgen später. **Benachrichtigungen** (E-Mail, Push) sind **nicht Teil dieses Sprints** und folgen in einem eigenen Sprint; wo unten «informiert» steht, ist die Änderung im Kalender sichtbar, mehr nicht.

- Epic: Trainingsplanung / Spielbetrieb
- Verwandte Stories:
  - [Story] An_und_Abmeldung_für_Trainings_und_Matches (Spieler/innen melden sich an oder ab)
  - [Story] Match_import_Verband (später)
  - [Story] Anwesenheit_erfassen
  - [Story] Trainingsbenachrichtigungen (späterer Sprint)

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Training erstellen
    - **Gegeben** ich bin als Coach angemeldet und einem Team zugewiesen,
    - **Wenn** ich im Team auf «Training erstellen» klicke und die Pflichtfelder ausfülle,
    - **Dann** wird das Training gespeichert und erscheint im Kalender des Teams.

- [x] **Szenario 1a:** Match erstellen
    - **Gegeben** ich bin als Coach angemeldet und einem Team zugewiesen,
    - **Wenn** ich im Team auf «Match erstellen» klicke und die Pflichtfelder ausfülle (zusätzlich Gegner und Heim/Auswärts),
    - **Dann** wird das Match gespeichert und erscheint im Kalender des Teams.

- [x] **Szenario 2:** Pflichtfelder fehlen
    - **Gegeben** ich erstelle einen neuen Termin (Training oder Match),
    - **Wenn** ich speichere, ohne alle Pflichtfelder (Datum, Start, Ende, Ort; bei Matches zusätzlich Gegner) auszufüllen,
    - **Dann** wird der Termin nicht gespeichert und die fehlenden Felder werden markiert.

- [x] **Szenario 3:** Ungültige Zeitangaben
    - **Gegeben** ich erstelle einen neuen Termin,
    - **Wenn** die Endzeit vor der Startzeit liegt oder das Datum in einem abgeschlossenen J+S-Angebot des Teams liegt,
    - **Dann** erscheint eine verständliche Fehlermeldung und der Termin wird nicht gespeichert.

- [x] **Szenario 4:** Nur eigene Teams
    - **Gegeben** ich bin als Coach angemeldet,
    - **Wenn** ich ein Team öffne, dem ich nicht als Coach zugewiesen bin,
    - **Dann** werden mir die Funktionen «Training erstellen» und «Match erstellen» nicht angezeigt,
    - **Und** das Backend lehnt Änderungen an Terminen fremder Teams ab.

- [x] **Szenario 5:** Wiederkehrendes Training
    - **Gegeben** ich erstelle ein neues Training,
    - **Wenn** ich «wöchentlich» oder «zweiwöchentlich wiederholen» wähle und ein Enddatum setze,
    - **Dann** werden alle Termine im gewählten Rhythmus (jede bzw. jede zweite Woche, am selben Wochentag) bis zum Enddatum im Kalender erstellt.
    - Matches wiederholen sich nicht.

- [x] **Szenario 6:** Termin bearbeiten
    - **Gegeben** ein Training oder Match meines Teams existiert,
    - **Wenn** ich Datum, Zeit, Ort oder (bei Matches) den Gegner ändere und speichere,
    - **Dann** wird der Termin aktualisiert,
    - **Und** gehört er zu einer Serie, werde ich gefragt, ob die Änderung nur für diesen Termin oder für diesen und alle folgenden der Serie gilt,
    - **Und** bei geänderter Zeit oder geändertem Datum werden die bisherigen Teilnahmen der betroffenen Termine auf «offen» zurückgesetzt.

- [x] **Szenario 7:** Termin absagen
    - **Gegeben** ein Training oder Match meines Teams existiert,
    - **Wenn** ich den Termin absage,
    - **Dann** wird er im Kalender als «abgesagt» angezeigt und bleibt erhalten,
    - **Und** gehört er zu einer Serie, werde ich gefragt, ob nur dieser Termin oder dieser und alle folgenden abgesagt werden.

- [x] **Szenario 8:** Termin löschen
    - **Gegeben** ein Training oder Match meines Teams existiert,
    - **Wenn** ich den Termin lösche und die Rückfrage bestätige,
    - **Dann** verschwindet er aus dem Kalender,
    - **Und** gehört er zu einer Serie, werde ich gefragt, ob nur dieser Termin oder dieser und alle folgenden gelöscht werden,
    - **Und** ein Termin, zu dem schon eine Teilnahme (Anmeldung oder Abmeldung) erfasst ist, kann nicht gelöscht werden, sondern nur abgesagt (bei «dieser und alle folgenden» gilt das für jeden betroffenen Termin: solche Termine werden abgesagt statt gelöscht, die übrigen gelöscht).

- [x] **Szenario 9:** Vergangene Termine
    - **Gegeben** ein Termin liegt in der Vergangenheit,
    - **Wenn** ich ihn öffne,
    - **Dann** kann ich ihn nicht mehr bearbeiten oder absagen. Löschen kann ich ein irrtümlich erfasstes Training oder Match samt An- und Abmeldungen, solange die Anwesenheitskontrolle nicht bestätigt und das J+S-Angebot nicht abgeschlossen ist.

## 🗂️ Datenanforderungen / Attribute

Trainings und Matches teilen sich dieselbe Struktur und unterscheiden sich durch `art` und die Match-Felder.

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | UUID | ja | Eindeutige ID (vom System vergeben) |
| `teamId` | UUID | ja | Referenz auf das Team |
| `art` | Enum (`training`, `match`) | ja | Art des Termins (entspricht `terminTyp` der Teilnahme) |
| `titel` | String (max. 100) | nein | z. B. «Techniktraining» |
| `datum` | Date | ja | Darf in der Vergangenheit liegen (nachträglich erfassen), ausser in einem abgeschlossenen J+S-Angebot des Teams; bestehende Termine lassen sich nicht in die Vergangenheit verschieben |
| `startzeit` | Time | ja | |
| `endzeit` | Time | ja | Muss nach der Startzeit liegen |
| `ort` | String (max. 150) | ja | z. B. «Sportplatz Nord» (Freitext) |
| `beschreibung` | Text | nein | Trainingsinhalt oder Hinweise |
| `gegner` | String (max. 100) | bedingt | Pflicht bei `art = match` |
| `heimspiel` | Boolean | bedingt | Pflicht bei `art = match` (Heim oder Auswärts) |
| `maxTeilnehmende` | Integer | nein | Leer heisst unbegrenzt |
| `anmeldeschluss` | DateTime | nein | Muss vor dem Beginn liegen; Default: 24 Stunden vor dem Start |
| `wiederholung` | Enum (`keine`, `woechentlich`, `zweiwoechentlich`) | ja | Default: `keine`; nur bei Trainings |
| `wiederholungBis` | Date | bedingt | Pflicht, wenn `wiederholung` ≠ `keine` |
| `serieId` | UUID | nein | Verknüpft die Termine einer Serie |
| `status` | Enum (`geplant`, `abgesagt`) | ja | Default: `geplant` |
| `erstelltVon` | UUID | ja | Coach, der den Termin erstellt hat |
| `erstelltAm` / `geaendertAm` | DateTime | ja | Vom System gesetzt |

## 🛠️ Technische Hinweise

- **Berechtigung:** Prüfung im Backend, nicht nur im UI. Nur Personen mit der Rolle `coach` und einer Coach-Zuordnung (`membership.role = 'COACH'`, aktuelle Saison) im jeweiligen Team dürfen Termine erstellen, ändern, absagen oder löschen. Für Teams eines nicht abgeschlossenen J+S-Angebots dürfen das auch J+S Koordination und Admin.
- **API (Vorschlag):**
  - `POST /teams/{teamId}/termine`: erstellen (Body: `art`, ...)
  - `GET /teams/{teamId}/termine?von=&bis=&art=`: Kalender laden
  - `PATCH /termine/{id}`: bearbeiten
  - `POST /termine/{id}/absagen`: absagen
  - `DELETE /termine/{id}`: löschen
- **Validierung:** Im Frontend und im Backend mit den gleichen Regeln.
- **Wiederkehrende Trainings:** Jeden Termin als eigenen Datensatz mit gemeinsamer `serieId` speichern, damit sich einzelne Termine ändern oder löschen lassen.
- **Zeitzone:** Zeiten in UTC speichern und in `Europe/Zurich` anzeigen. Sommer- und Winterzeit bei Serien beachten.
- **Absagen:** Soft-Status (`abgesagt`) statt Löschen; **Löschen** entfernt den Termin endgültig (nur zukünftige Termine).
- **Benachrichtigungen:** Nicht in diesem Sprint (eigener Sprint).

## ❓ Offene Fragen

- [x] Brauchen wir neben «wöchentlich» weitere Wiederholungen (z. B. zweiwöchentlich)? → **Ja, zusätzlich «zweiwöchentlich».** Das Enum `wiederholung` bekommt den Wert `zweiwoechentlich` (noch nicht umgesetzt).
- [x] Soll bei einer Serie später gewählt werden können, ob eine Änderung nur diesen Termin oder alle folgenden betrifft? → **Ja.** Bei Terminen einer Serie fragt die Oberfläche beim Bearbeiten, Absagen und Löschen, ob nur dieser Termin oder dieser und alle folgenden betroffen sind (noch nicht umgesetzt; heute gilt immer nur dieser Termin).
- [x] Soll der Ort ein Freitext sein oder aus einer Liste von Sportanlagen gewählt werden? → **Freitext**, wie umgesetzt.
- [x] Sollen sich Termine verschiedener Teams am selben Ort überschneiden dürfen, oder braucht es eine Warnung? → **Überschneidungen sind erlaubt, ohne Warnung** (der Ort ist Freitext), wie umgesetzt.
- [x] Soll ein Termin mit bereits erfassten Teilnahmen ohne weiteres gelöscht werden dürfen? → **Nein, nur absagen.** Ein Termin mit mindestens einer Teilnahme (Anmeldung oder Abmeldung) kann nicht gelöscht, sondern nur abgesagt werden; löschen darf man nur Termine ohne Teilnahmen. Das ändert Szenario 8 (heute werden die Teilnahmen mitgelöscht) und ist noch nicht umgesetzt.
