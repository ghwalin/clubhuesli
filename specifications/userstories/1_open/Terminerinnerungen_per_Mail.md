---
name: Terminerinnerungen per Mail
about: Personen ohne Zu- oder Absage zu einstellbaren Zeitpunkten (Standard 10 und 5 Tage) vor dem Termin per E-Mail erinnern
title: "[Story] Terminerinnerungen_per_Mail"
labels: ["user-story", "needs-refinement"]
assignees: []
---
## 📖 User Story

**Als** Spieler/in
**möchte ich** vor einem Training (Standard: 10 und 5 Tage vorher) oder Match eine E-Mail erhalten, falls ich noch weder zu- noch abgesagt habe, und direkt aus der Mail antworten können,
**damit** ich meine Anmeldung nicht vergesse und der Coach früh weiss, wer kommt.

## 🧭 Kontext & Hintergrund

Erinnerungen sollen **nicht über den Kalender** laufen: `VALARM` in Einladungen wird von Google und Outlook meist ignoriert, und eine erneute Einladung wirkt wie eine geänderte Einladung. Stattdessen verschickt ein Cron-Job normale E-Mails mit Links zum Zu- oder Absagen.

Die Zeitpunkte sind **pro Team einstellbar** (Standard 10 und 5 Tage vorher). Dies ist Etappe 2 der Kalenderanbindung. Sie führt den E-Mail-Versand ein, der später auch für die Einladungen gebraucht wird. Sprint 3 stellt «Benachrichtigungen» bewusst zurück, diese Story ist ein gezielter Teil davon.

- Epic: Kalenderanbindung (Training und Matches)
- Verwandte Stories:
  - [Story] Kalender_Abo (Etappe 1)
  - [Story] Kalendereinladungen_iMIP (Etappe 3, nutzt Versand und Protokoll dieser Story)
  - [Story] An_und_Abmeldung_für_Trainings_und_Matches (Regeln für Anmeldeschluss, «kurzfristig», gesperrte Termine)

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Erinnerung zu den eingestellten Zeitpunkten
    - **Gegeben** ich habe zu einem Termin weder zu- noch abgesagt,
    - **Wenn** der Termin in so vielen Tagen stattfindet, wie das Team als Erinnerungszeitpunkt eingestellt hat (Standard 10 und 5 Tage),
    - **Dann** erhalte ich je eine E-Mail mit den Termindaten und den Buttons «Ich komme» und «Ich komme nicht».

- [ ] **Szenario 2:** Keine unnötigen Erinnerungen
    - **Gegeben** ein Termin ist abgesagt, ich habe schon geantwortet, ich bin als abwesend eingetragen (`absence`) oder der Anmeldeschluss ist vorbei,
    - **Wenn** der Cron-Job läuft,
    - **Dann** erhalte ich keine Erinnerung.

- [ ] **Szenario 3:** Antwort über Link
    - **Gegeben** ich habe eine Erinnerung erhalten,
    - **Wenn** ich auf «Ich komme» oder «Ich komme nicht» klicke,
    - **Dann** öffnet sich eine Bestätigungsseite (kein automatisches Absagen durch Link-Scanner, die Antwort geht per `POST`),
    - **Und** nach der Bestätigung ist meine Anmeldung bzw. Abmeldung gespeichert, mit denselben Regeln wie in der App (Anmeldeschluss, «kurzfristig», gesperrte Termine).

- [ ] **Szenario 4:** Link ungültig oder abgelaufen
    - **Gegeben** der Link ist abgelaufen, der Termin vorbei oder der Anmeldeschluss überschritten,
    - **Wenn** ich ihn öffne,
    - **Dann** sehe ich eine verständliche Meldung und es wird nichts gespeichert.

- [ ] **Szenario 5:** Verpasstes wird nachgeholt
    - **Gegeben** der Cron-Job ist ausgefallen,
    - **Wenn** er wieder läuft,
    - **Dann** werden fällige Erinnerungen nachgeholt, aber nie doppelt verschickt.

- [ ] **Szenario 6:** Spät erfasster Termin
    - **Gegeben** ein Termin wird erst 7 Tage vorher erfasst,
    - **Wenn** der Cron-Job läuft,
    - **Dann** entfallen Erinnerungszeitpunkte, die schon vorbei sind (Standard: die 10-Tage-Erinnerung), und es gibt nur noch die übrigen (Standard: die 5-Tage-Erinnerung).

- [ ] **Szenario 7:** Kein Doppelversand
    - **Gegeben** eine Erinnerung wurde für Termin, Person und Art schon verschickt,
    - **Wenn** der Cron-Job erneut läuft,
    - **Dann** wird sie nicht nochmals verschickt.

- [ ] **Szenario 8:** Erinnerungszeitpunkte pro Team einstellen
    - **Gegeben** ich bin Coach eines Teams,
    - **Wenn** ich in den Teameinstellungen die Erinnerungszeitpunkte ändere (Anzahl Tage vor dem Termin, mehrere möglich, leer = keine Erinnerungen),
    - **Dann** gelten sie für alle künftigen Erinnerungen der Termine dieses Teams,
    - **Und** bereits verschickte Erinnerungen werden nicht erneut verschickt,
    - **Und** ohne Einstellung gelten die Standardwerte 10 und 5 Tage.

- [ ] **Szenario 9:** Erinnerungen abschalten
    - **Gegeben** ich möchte keine Erinnerungen,
    - **Wenn** ich sie in meinem Profil deaktiviere,
    - **Dann** erhalte ich keine Erinnerungs-E-Mails mehr.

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
| `kind` | Enum (`INVITE`, `REMINDER`, `UPDATE`, `CANCEL`) | ja | Teil des Primärschlüssels. In dieser Story wird `REMINDER` genutzt, die übrigen Werte folgen mit «Kalendereinladungen_iMIP». |
| `days_before` | SMALLINT UNSIGNED | bedingt | Teil des Primärschlüssels bei `REMINDER`: der Zeitpunkt (z. B. 10 oder 5), damit jeder Zeitpunkt nur einmal verschickt wird. |
| `sequence` | INT UNSIGNED | ja | Teil des Primärschlüssels, aus `team_event.sequence` |
| `sent_at` | DATETIME | ja | |
| `rsvp_token_hash` | CHAR(64) | nein | Hash des Antwort-Tokens (Token selbst wird nicht gespeichert) |

## 🛠️ Technische Hinweise

- **`bin/notify.php`** (Cron, stündlich): sucht **fällige** Termine (nicht nur solche genau am Stichtag), damit Verpasstes nachgeholt wird.
- **Versand:** `symfony/mailer` oder PHPMailer. SPF, DKIM und DMARC für die Domain einrichten, sonst landen die Mails im Spam.
- **Link-Scanner:** Outlook Safe Links und Virenscanner rufen Links automatisch auf. `GET /rsvp/{token}?answer=…` darf nie direkt antworten, nur eine Bestätigungsseite anzeigen. Die Antwort erfolgt per `POST`.
- **Antworten:** immer über den `ParticipationService`, damit die Regeln der App gelten.
- **Token:** pro Termin und Person eindeutig, zufällig, nur der Hash wird gespeichert.
- **Geteilte E-Mail-Adressen:** Der Login erlaubt mehrere Konten mit derselben Adresse (Familien). Weil der Link das Token enthält, ist die Zuordnung trotzdem eindeutig.

## 🚫 Nicht im Umfang (Out of Scope)

- Einladungen mit Zusagen/Ablehnen-Buttons im Kalender (siehe «Kalendereinladungen_iMIP»).
- Antwort-Postfach (IMAP/Webhook).
- Erinnerungen als Push-Benachrichtigung und weitere Benachrichtigungsarten.
- Das Anmelden des Kindes durch die Eltern (eigene Story); die Erinnerungen gehen aber auch an die Erziehungsberechtigten (siehe offene Fragen).

## ❓ Offene Fragen

- [x] Welcher Versandweg wird verwendet (eigener SMTP, Mail-Anbieter)? → **Derselbe wie bei den Ausschreibungen** (Sprint 4): SMTP über `MailTransport` (`SmtpMailTransport`, sonst `PhpMailTransport`), Mails in der Warteschlange `mail_queue`, Versand durch `bin/send_mails.php` per Cron in Paketen (`mail_batch_size`, Standard 30).
- [x] Gelten die Erinnerungen für alle Personen oder nur bei bestimmtem `calendar_mode`? → **Für alle Spielerinnen ohne Antwort**, unabhängig vom `calendar_mode` (sofern eine E-Mail-Adresse oder ein erreichbarer Erziehungsberechtigter vorhanden ist).
- [x] Sollen Coaches ebenfalls erinnert werden? → **Ja, auch Coaches.** Voraussetzung: Coaches müssen sich für Termine ihres Teams an- und abmelden können; das gibt es heute nicht (nur Spielerinnen) und ist in [An- und Abmeldung für Trainings und Matches](../3_done/An_und_Abmeldung_für_Trainings_und_Matches.md) nachzuführen, bevor diese Story umgesetzt wird.
- [x] Sollen die Zeitpunkte (10 und 5 Tage) pro Team einstellbar sein? → **Ja.** Der Coach legt die Zeitpunkte pro Team fest, Standard sind 10 und 5 Tage vorher. Siehe Szenario 8 und die Datenanforderung `reminder_days`.
- [x] Wie gehen wir mit Eltern und Kindern um? → **An Kind und Eltern:** Erinnerungen, Einladungen und der Kalender-Feed gehen an das Kind (falls erreichbar) und an die Erziehungsberechtigten (Verknüpfung Erziehungsberechtigte ↔ Kind wie bei der Ausschreibung, gemeinsame Adressen nur einmal); der Feed der Eltern enthält die Termine der Kinder. Die Teilnahme-Antwort bleibt beim Kind; dass Eltern ihr Kind anmelden, bleibt eine eigene Story.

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
