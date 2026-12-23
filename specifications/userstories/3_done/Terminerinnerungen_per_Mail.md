---
name: Terminerinnerungen per Mail
about: Personen ohne Zu- oder Absage zu einstellbaren Zeitpunkten (Standard 10 und 5 Tage) vor dem Termin per E-Mail erinnern
title: "[Story] Terminerinnerungen_per_Mail"
labels: ["user-story"]
assignees: []
---
## 📖 User Story

**Als** Spieler/in
**möchte ich** vor einem Training (Standard: 10 und 5 Tage vorher) oder Match eine E-Mail erhalten, falls ich noch weder zu- noch abgesagt habe, und direkt aus der Mail antworten können,
**damit** ich meine Anmeldung nicht vergesse und der Coach früh weiss, wer kommt.

> **Status:** Umgesetzt (23.12.2026), Tests in `tests/behat/features/erinnerungen.feature` und `tests/behat/ui/teilnahme.feature`. Code-Review und Abnahme offen. **Entscheide bei der Umsetzung:** Wurden mehrere Zeitpunkte verpasst, geht nur eine Mail raus. Ein Zeitpunkt, der beim Erfassen des Termins oder beim Ändern der Teameinstellung schon vorbei war, entfällt. Die Zeitpunkte stellt der Coach im Kalender des Teams ein (höchstens 5, je 1 bis 60 Tage). Die Antwort über den Link ist bis zum Anmeldeschluss änderbar. **Datenbank:** `database/migrations/2026-12-23_event_reminders.sql`; zusätzlich zu den Attributen unten `club_group.reminder_changed_on`, `team_event.reminder` und `mail_queue.html`. **Betrieb:** `bin/remind_events.php` per Cron, siehe `documentation/setup.md`.

## 🧭 Kontext & Hintergrund

Erinnerungen sollen **nicht über den Kalender** laufen: `VALARM` in Einladungen wird von Google und Outlook meist ignoriert, und eine erneute Einladung wirkt wie eine geänderte Einladung. Stattdessen verschickt ein Cron-Job normale E-Mails mit Links zum Zu- oder Absagen.

Die Zeitpunkte sind **pro Team einstellbar** (Standard 10 und 5 Tage vorher). Dies ist Etappe 2 der Kalenderanbindung. Sie nutzt den vorhandenen E-Mail-Versand (Warteschlange `mail_queue`, `bin/send_mails.php`). Sprint 3 stellt «Benachrichtigungen» bewusst zurück, diese Story ist ein gezielter Teil davon.

- Epic: Kalenderanbindung (Training und Matches)
- Verwandte Stories:
  - [Story] Kalender_Abo (Etappe 1)
  - [Story] An_und_Abmeldung_für_Trainings_und_Matches (Regeln für Anmeldeschluss, «kurzfristig», gesperrte Termine)

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Erinnerung zu den eingestellten Zeitpunkten
    - **Gegeben** ich habe zu einem Termin weder zu- noch abgesagt,
    - **Wenn** der Termin in so vielen Tagen stattfindet, wie das Team als Erinnerungszeitpunkt eingestellt hat (Standard 10 und 5 Tage),
    - **Dann** erhalte ich je eine E-Mail mit den Termindaten und den Buttons «Ich komme» und «Ich komme nicht».

- [x] **Szenario 2:** Keine unnötigen Erinnerungen
    - **Gegeben** ein Termin ist abgesagt, ich habe schon geantwortet, ich bin als abwesend eingetragen (`absence`) oder der Anmeldeschluss ist vorbei,
    - **Wenn** der Cron-Job läuft,
    - **Dann** erhalte ich keine Erinnerung.

- [x] **Szenario 3:** Antwort über Link
    - **Gegeben** ich habe eine Erinnerung erhalten,
    - **Wenn** ich auf «Ich komme» oder «Ich komme nicht» klicke,
    - **Dann** öffnet sich eine Bestätigungsseite (kein automatisches Absagen durch Link-Scanner, die Antwort geht per `POST`),
    - **Und** nach der Bestätigung ist meine Anmeldung bzw. Abmeldung gespeichert, mit denselben Regeln wie in der App (Anmeldeschluss, «kurzfristig», gesperrte Termine).

- [x] **Szenario 4:** Link ungültig oder abgelaufen
    - **Gegeben** der Link ist abgelaufen, der Termin vorbei oder der Anmeldeschluss überschritten,
    - **Wenn** ich ihn öffne,
    - **Dann** sehe ich eine verständliche Meldung und es wird nichts gespeichert.

- [x] **Szenario 5:** Verpasstes wird nachgeholt
    - **Gegeben** der Cron-Job ist ausgefallen,
    - **Wenn** er wieder läuft,
    - **Dann** werden fällige Erinnerungen nachgeholt, aber nie doppelt verschickt.

- [x] **Szenario 6:** Spät erfasster Termin
    - **Gegeben** ein Termin wird erst 7 Tage vorher erfasst,
    - **Wenn** der Cron-Job läuft,
    - **Dann** entfallen Erinnerungszeitpunkte, die schon vorbei sind (Standard: die 10-Tage-Erinnerung), und es gibt nur noch die übrigen (Standard: die 5-Tage-Erinnerung).

- [x] **Szenario 7:** Kein Doppelversand
    - **Gegeben** eine Erinnerung wurde für Termin, Person und Art schon verschickt,
    - **Wenn** der Cron-Job erneut läuft,
    - **Dann** wird sie nicht nochmals verschickt.

- [x] **Szenario 8:** Erinnerungszeitpunkte pro Team einstellen
    - **Gegeben** ich bin Coach eines Teams,
    - **Wenn** ich in den Teameinstellungen die Erinnerungszeitpunkte ändere (Anzahl Tage vor dem Termin, mehrere möglich, leer = keine Erinnerungen),
    - **Dann** gelten sie für alle künftigen Erinnerungen der Termine dieses Teams,
    - **Und** bereits verschickte Erinnerungen werden nicht erneut verschickt,
    - **Und** ohne Einstellung gelten die Standardwerte 10 und 5 Tage.

- [x] **Szenario 9:** Gruppentermine
    - **Gegeben** ich erfasse einen Termin für eine Gruppe,
    - **Wenn** ich die Erinnerung für diesen Termin nicht einschalte (Standard),
    - **Dann** wird niemand erinnert,
    - **Und** mit eingeschalteter Erinnerung erhalten die Mitglieder der Gruppe ohne Antwort 10 und 5 Tage vorher eine E-Mail.

## 🔗 Voraussetzung

- **Coaches können sich an- und abmelden:** umgesetzt mit [An- und Abmeldung der Coaches](Coaches_An_und_Abmeldung.md).

## 🗂️ Datenanforderungen / Attribute

**Erweiterung Team (Einstellung)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `reminder_days` | Liste von Ganzzahlen (Tage vor dem Termin) | nein | Erinnerungszeitpunkte, z. B. `10,5`. Leer = keine Erinnerungen. Default `10,5`. |

**Neu: `event_notification`** (Protokoll und Schutz vor Doppelversand)

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `event_id` | BINARY(16) | ja | Teil des Primärschlüssels |
| `person_id` | BINARY(16) | ja | Teil des Primärschlüssels |
| `kind` | Enum (`REMINDER`) | ja | Teil des Primärschlüssels. Weitere Arten sind möglich, falls später andere Benachrichtigungen dazukommen. |
| `days_before` | SMALLINT UNSIGNED | bedingt | Teil des Primärschlüssels bei `REMINDER`: der Zeitpunkt (z. B. 10 oder 5), damit jeder Zeitpunkt nur einmal verschickt wird. |
| `event_start` | DATETIME | ja | Teil des Primärschlüssels: Beginn des Termins beim Versand; ein verschobener Termin wird neu erinnert |
| `sent_at` | DATETIME | ja | |
| `rsvp_token_hash` | CHAR(64) | nein | Hash des Antwort-Tokens (Token selbst wird nicht gespeichert) |

## 🛠️ Technische Hinweise

- **`bin/remind_events.php`** (Cron, stündlich): sucht **fällige** Termine (nicht nur solche genau am Stichtag), damit Verpasstes nachgeholt wird.
- **Versand:** über die vorhandene Warteschlange. SPF, DKIM und DMARC für die Domain einrichten, sonst landen die Mails im Spam.
- **Link-Scanner:** Outlook Safe Links und Virenscanner rufen Links automatisch auf. `GET /rsvp/{token}?answer=…` darf nie direkt antworten, nur eine Bestätigungsseite anzeigen. Die Antwort erfolgt per `POST`.
- **Antworten:** immer über den `ParticipationService`, damit die Regeln der App gelten.
- **Token:** pro Termin und Person eindeutig, zufällig, nur der Hash wird gespeichert.
- **Geteilte E-Mail-Adressen:** Der Login erlaubt mehrere Konten mit derselben Adresse (Familien). Weil der Link das Token enthält, ist die Zuordnung trotzdem eindeutig.

## 🚫 Nicht im Umfang (Out of Scope)

- Kalendereinladungen mit Zusagen/Ablehnen-Buttons (entfallen; der Kalender wird nur als Abo geführt, siehe «Kalender_Abo»).
- Antwort-Postfach (IMAP/Webhook).
- Erinnerungen als Push-Benachrichtigung und weitere Benachrichtigungsarten.
- Das Anmelden des Kindes durch die Eltern (eigene Story, nur in der App); die Erinnerungen gehen aber zur Information auch an die Erziehungsberechtigten (siehe offene Fragen).

## ❓ Offene Fragen

- [x] Welcher Versandweg wird verwendet (eigener SMTP, Mail-Anbieter)? → **Derselbe wie bei den Ausschreibungen** (Sprint 4): SMTP über `MailTransport` (`SmtpMailTransport`, sonst `PhpMailTransport`), Mails in der Warteschlange `mail_queue`, Versand durch `bin/send_mails.php` per Cron in Paketen (`mail_batch_size`, Standard 30).
- [x] Gelten die Erinnerungen für alle Personen? → **Für alle Spielerinnen ohne Antwort**, (sofern eine E-Mail-Adresse oder ein erreichbarer Erziehungsberechtigter vorhanden ist).
- [x] Sollen Coaches ebenfalls erinnert werden? → **Ja, auch Coaches.** Voraussetzung: Coaches müssen sich für Termine ihres Teams an- und abmelden können; das gibt es heute nicht (nur Spielerinnen) und ist in [An- und Abmeldung für Trainings und Matches](An_und_Abmeldung_für_Trainings_und_Matches.md) nachzuführen, bevor diese Story umgesetzt wird.
- [x] Sollen die Zeitpunkte (10 und 5 Tage) pro Team einstellbar sein? → **Ja.** Der Coach legt die Zeitpunkte pro Team fest, Standard sind 10 und 5 Tage vorher. Siehe Szenario 8 und die Datenanforderung `reminder_days`.
- [x] Wird auch bei Gruppenterminen erinnert? → **Ja, aber standardmässig nicht.** Wer einen Gruppentermin erfasst, schaltet die Erinnerung pro Termin ein. Dann erhalten die Mitglieder der Gruppe ohne Antwort die Erinnerung 10 und 5 Tage vorher. Trainings und Matches bleiben wie beschrieben pro Team geregelt.
- [x] Wie gehen wir mit Eltern und Kindern um? → **An Kind und Eltern:** Erinnerungen und der Kalender-Feed gehen an das Kind (falls erreichbar) und an die Erziehungsberechtigten (Verknüpfung Erziehungsberechtigte ↔ Kind wie bei der Ausschreibung, gemeinsame Adressen nur einmal); der Feed der Eltern enthält die Termine der Kinder. Die Mail an die Erziehungsberechtigten dient **nur der Information**: Sie enthält keine Antwort-Links, und sie geht nur an sie, solange das Kind minderjährig ist. Antworten können Eltern in der App, siehe [Eltern und Kinder verknüpfen](Eltern_und_Kinder_verknüpfen.md).

- [x] An welche Adresse gehen die Erinnerungen? → **Immer an die normale E-Mail-Adresse**, für Mitglieder, Coaches und Erziehungsberechtigte. Die Kontakt-E-Mail bleibt den Gruppen-Mails vorbehalten (Entscheid 23.12.2026).

- [x] Können die Erinnerungen abgeschaltet werden? → **Nein, von niemandem persönlich** (weder Spielerinnen noch Coaches noch Eltern). Das frühere Szenario 9 «Erinnerungen abschalten» entfällt (Entscheid 23.12.2026).

- [x] Darf der Coach die Erinnerungen für sein ganzes Team abstellen? → **Ja.** Ein leeres Feld in den Teameinstellungen heisst «keine Erinnerungen» (Szenario 8) (Entscheid 23.12.2026).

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
- [x] Alle Akzeptanzkriterien erfüllt
- [x] Unit- und Integrationstests geschrieben und grün
- [x] Dokumentation aktualisiert
- [ ] Vom Product Owner abgenommen
