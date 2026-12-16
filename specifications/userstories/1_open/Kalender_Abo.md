---
name: Kalender-Abo
about: Trainings und Matches als ICS-Abo im persönlichen Kalender anzeigen
title: "[Story] Kalender_Abo"
labels: ["user-story", "needs-refinement"]
assignees: []
---
## 📖 User Story

**Als** Spieler/in oder Coach
**möchte ich** die Trainings und Matches meiner Teams als Abo in meinem persönlichen Kalender (Outlook, Google, Apple …) sehen,
**damit** ich alle Termine ohne Umweg über die App im Blick habe.

## 🧭 Kontext & Hintergrund

Sobald ein Termin erfasst ist, soll er im persönlichen Kalender erscheinen. Das geht über ein **ICS-Abo** (`webcal://…/calendar/{token}.ics`): Der Kalender holt den Feed selbst ab (Google: mehrere Stunden bis ca. 1 Tag, Outlook: einige Stunden). Das Abo ist nur lesbar, Zu- und Absagen sind darüber nicht möglich. Sagt jemand in der App ab, ändert sich nichts in einer allfälligen Einladung im Kalender. Im Abo zeigt der Titel den richtigen Status.

Dies ist Etappe 1 der Kalenderanbindung. Sie ist klein, sofort nützlich und braucht keinen E-Mail-Versand. Sprint 3 stellt «Benachrichtigungen» bewusst zurück.

- Epic: Kalenderanbindung (Training und Matches)
- Verwandte Stories:
  - [Story] Terminerinnerungen_per_Mail (Etappe 2)
  - [Story] Kalendereinladungen_iMIP (Etappe 3, blendet Termine aus dem Feed aus)
  - [Story] An_und_Abmeldung_für_Trainings_und_Matches
  - [Story] Eigenes_Profil_bearbeiten

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Abo-Link abrufen
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich in meinem Profil «Kalender abonnieren» öffne,
    - **Dann** sehe ich meinen persönlichen, geheimen Abo-Link (`webcal://`) mit Anleitung für Outlook, Google und Apple.

- [ ] **Szenario 2:** Termine erscheinen im Kalender
    - **Gegeben** ich habe den Abo-Link in meinem Kalender eingetragen,
    - **Wenn** ein Training oder Match meiner Teams erfasst, geändert oder abgesagt wird,
    - **Dann** erscheint die Änderung beim nächsten Abruf des Kalenders,
    - **Und** der Termin enthält Titel, Datum, Zeit (korrekt mit Zeitzone `Europe/Zurich`), Ort und Treffpunkt.

- [ ] **Szenario 3:** Teilnahmestatus im Titel
    - **Gegeben** ich habe mich zu einem Termin an- oder abgemeldet,
    - **Wenn** der Kalender den Feed abruft,
    - **Dann** zeigt der Titel meinen Status (✅ angemeldet, ❌ abgemeldet, ❓ offen),
    - **Und** Abmeldegründe sind nie im Feed enthalten.

- [ ] **Szenario 4:** Link widerrufen
    - **Gegeben** ich habe einen Abo-Link,
    - **Wenn** ich ihn widerrufe oder neu erzeuge,
    - **Dann** liefert der alte Link keine Daten mehr (HTTP 404),
    - **Und** der neue Link ist sofort gültig.

- [ ] **Szenario 5:** Nur eigene Termine
    - **Gegeben** ich bin Mitglied bestimmter Teams,
    - **Wenn** der Feed abgerufen wird,
    - **Dann** enthält er nur Termine meiner Teams und nie Termine anderer Teams.

- [ ] **Szenario 6:** Abo deaktivieren
    - **Gegeben** ich habe in meinem Profil den Kalendermodus «nichts» gewählt,
    - **Wenn** der Feed abgerufen wird,
    - **Dann** liefert er keine Daten.

- [ ] **Szenario 7:** Abgesagte Termine
    - **Gegeben** ein Termin wurde abgesagt,
    - **Wenn** der Kalender den Feed abruft,
    - **Dann** ist der Termin als abgesagt markiert (`STATUS:CANCELLED`) und nicht mehr als normaler Termin sichtbar.

## 🗂️ Datenanforderungen / Attribute

**Erweiterung `team_event`**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `sequence` | INT UNSIGNED | ja | Default 0, bei jeder Änderung +1 (iCal `SEQUENCE`) |

**Neu: `calendar_feed`** (geheimer, widerrufbarer Abo-Link)

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `person_id` | BINARY(16) | ja | Primärschlüssel, Referenz auf die Person |
| `token_hash` | CHAR(64) | ja | Hash des Tokens, eindeutig (Token selbst wird nicht gespeichert) |
| `created_at` | DATETIME | ja | |
| `revoked_at` | DATETIME | nein | Gesetzt, wenn widerrufen |

**Erweiterung Person / Profil**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `calendar_mode` | Enum (`none`, `feed`, `feed_invite`) | ja | Präferenz der Person, Standard `feed`. In dieser Story gelten `none` und `feed`, `feed_invite` kommt mit der Story «Kalendereinladungen_iMIP». |

## 🛠️ Technische Hinweise

- **Stack:** PHP 8.3 ohne Framework, MySQL, `team_event` in lokaler Zeit.
- **`CalendarFeedController`:** `GET /calendar/{token}.ics` liefert die Termine der eigenen Teams.
- **`IcsBuilder`:** mit **sabre/vobject** (erzeugt und parst iCalendar). Zeiten entweder mit `TZID=Europe/Zurich` und `VTIMEZONE` ausgeben oder beim Export in UTC umrechnen. `UID` = Event-ID, `SEQUENCE` aus `team_event.sequence`.
- **Sicherheit:** Token ausreichend lang und zufällig, nur der Hash wird gespeichert. Abmeldegründe und andere persönliche Angaben nie in den Feed.
- **Caching:** `ETag`/`Last-Modified` setzen, damit Kalender-Clients den Feed effizient abrufen.
- **Abweichung dokumentieren:** Der Status im Titel stimmt nur, solange der Kalender den Feed neu abholt.

## 🚫 Nicht im Umfang (Out of Scope)

- Zu- und Absagen aus dem Kalender (siehe «Kalendereinladungen_iMIP»).
- E-Mail-Versand und Erinnerungen (siehe «Terminerinnerungen_per_Mail»).
- Ausblenden von Terminen im Feed nach Versand einer Einladung (kommt mit «Kalendereinladungen_iMIP»).
- Direkte Anbindung per Microsoft Graph oder Google Calendar API.

## ❓ Offene Fragen

- [x] Soll der Abo-Link pro Person oder zusätzlich pro Team angeboten werden? → **Nur pro Person**: ein persönlicher, geheimer Link; es gibt keinen Team-Link.
- [x] Was ist der Default für `calendar_mode`? → **`feed`**: Jede Person hat standardmässig einen Abo-Link, den sie im Profil kopieren kann; sie kann auf `none` stellen. Einladungen (`feed_invite`) bleiben eine bewusste Wahl.
- [x] Wie sollen Eltern und Kinder behandelt werden (Termine der Kinder im Feed der Eltern)? → **An Kind und Eltern:** Erinnerungen, Einladungen und der Kalender-Feed gehen an das Kind (falls erreichbar) und an die Erziehungsberechtigten (Verknüpfung Erziehungsberechtigte ↔ Kind wie bei der Ausschreibung, gemeinsame Adressen nur einmal); der Feed der Eltern enthält die Termine der Kinder. Die Teilnahme-Antwort bleibt beim Kind; dass Eltern ihr Kind anmelden, bleibt eine eigene Story.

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
