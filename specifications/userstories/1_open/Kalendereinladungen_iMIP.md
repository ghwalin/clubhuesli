---
name: Kalendereinladungen (iMIP)
about: Terminanfragen 4 Wochen vorher per Kalendereinladung verschicken und Antworten aus dem Kalender übernehmen
title: "[Story] Kalendereinladungen_iMIP"
labels: ["user-story", "needs-refinement"]
assignees: []
---
## 📖 User Story

**Als** Spieler/in
**möchte ich** 4 Wochen vor einem Training oder Match eine Terminanfrage in meinem Kalender erhalten, die ich dort direkt zu- oder absagen kann,
**damit** ich mich ohne Umweg über die App anmelden kann und meine Antwort im Clubhüsli ankommt.

## 🧭 Kontext & Hintergrund

Die Terminanfrage wird als **iMIP** verschickt: E-Mail mit `.ics` und `METHOD:REQUEST`. Outlook und Gmail zeigen dann die Buttons «Zusagen/Ablehnen». Die Antwort kommt als E-Mail an den `ORGANIZER`, deshalb braucht es ein Postfach, das der Server ausliest. Wählt jemand in Outlook «Keine Antwort senden», kommt nichts an.

**Übergabe vom Abo an die Einladung:** Ein Termin im Abo und zusätzlich als Einladung würde doppelt im Kalender stehen, weil der Kalender beide Quellen nicht zusammenführt. Deshalb gilt:

1. Mehr als 28 Tage vorher steht der Termin nur im Abo (z. B. «Training U15 (offen)»).
2. 28 Tage vorher wird die Einladung verschickt. Ab dann lässt der Feed diesen Termin für diese Person weg. Wegen des verzögerten Abrufs kann er kurz doppelt erscheinen.
3. Die Erinnerungen 10 und 5 Tage vorher bleiben normale E-Mails (Story «Terminerinnerungen_per_Mail»).

Dies ist Etappe 3 der Kalenderanbindung und der aufwendigste und fehleranfälligste Teil.

- Epic: Kalenderanbindung (Training und Matches)
- Verwandte Stories:
  - [Story] Kalender_Abo (Etappe 1, Voraussetzung)
  - [Story] Terminerinnerungen_per_Mail (Etappe 2, Voraussetzung: Versand, `event_notification`, `ParticipationService`-Anbindung)
  - [Story] An_und_Abmeldung_für_Trainings_und_Matches

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Kalendermodus wählen
    - **Gegeben** ich bin angemeldet,
    - **Wenn** ich in meinem Profil «nur Abo», «Abo + Einladungen» oder «nichts» wähle,
    - **Dann** erhalte ich nur noch die entsprechenden Kalenderfunktionen und Einladungen.

- [ ] **Szenario 2:** Einladung 4 Wochen vorher
    - **Gegeben** ich habe «Abo + Einladungen» gewählt,
    - **Wenn** ein Termin in 28 Tagen stattfindet (oder später erfasst wird, dann sofort),
    - **Dann** erhalte ich eine Terminanfrage (`METHOD:REQUEST`) mit Zusagen/Ablehnen-Buttons in Outlook bzw. Gmail,
    - **Und** der Termin wird für mich aus dem Abo-Feed ausgeblendet.

- [ ] **Szenario 3:** Antwort aus dem Kalender
    - **Gegeben** ich habe eine Einladung erhalten,
    - **Wenn** ich im Kalender zu- oder absage,
    - **Dann** wird die Antwort vom Server aus dem Postfach gelesen und meinem Konto eindeutig zugeordnet,
    - **Und** `ACCEPTED` wird zu «angemeldet», `DECLINED` zu «abgemeldet» (Grund «über Kalender», inkl. Kommentar), `TENTATIVE` bleibt «offen»,
    - **Und** es gelten dieselben Regeln wie in der App (Anmeldeschluss, «kurzfristig», gesperrte Termine).

- [ ] **Szenario 4:** Antwort wird abgelehnt
    - **Gegeben** der Anmeldeschluss ist vorbei oder der Termin gesperrt,
    - **Wenn** meine Antwort eintrifft,
    - **Dann** wird sie nicht übernommen, der Vorfall wird protokolliert und ich werde per E-Mail informiert.

- [ ] **Szenario 5:** Termin verschoben
    - **Gegeben** ich habe zu einem Termin zugesagt,
    - **Wenn** der Termin verschoben wird,
    - **Dann** erhalte ich eine aktualisierte Einladung (höhere `SEQUENCE`),
    - **Und** meine Zusage ist auf «offen» zurückgesetzt.

- [ ] **Szenario 6:** Termin abgesagt
    - **Gegeben** ich habe eine Einladung erhalten,
    - **Wenn** der Termin abgesagt wird,
    - **Dann** erhalte ich ein `METHOD:CANCEL` und der Termin verschwindet aus meinem Kalender.

- [ ] **Szenario 7:** Geteilte E-Mail-Adresse
    - **Gegeben** mehrere Konten (z. B. in einer Familie) teilen sich eine E-Mail-Adresse,
    - **Wenn** eine Antwort eintrifft,
    - **Dann** wird sie über den eindeutigen Organizer (`rsvp+{token}@…`) dem richtigen Konto und Termin zugeordnet.

- [ ] **Szenario 8:** Kein Doppelversand
    - **Gegeben** eine Einladung wurde für Termin, Person, Art und `SEQUENCE` schon verschickt,
    - **Wenn** der Cron-Job erneut läuft,
    - **Dann** wird sie nicht nochmals verschickt.

- [ ] **Szenario 9:** Abweichung zwischen App und Kalender
    - **Gegeben** ich habe in der Kalendereinladung zugesagt,
    - **Wenn** ich mich danach in der App abmelde,
    - **Dann** gilt die Abmeldung in der App,
    - **Und** die Abweichung im Kalender ist in der Anleitung dokumentiert (der Kalender des Teilnehmers kann nicht beschrieben werden).

## 🗂️ Datenanforderungen / Attribute

Verwendet `team_event.sequence`, `calendar_feed`, `calendar_mode` (Story «Kalender_Abo») sowie `event_notification` (Story «Terminerinnerungen_per_Mail»).

**Erweiterung `event_notification`**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `kind` | Enum | ja | Zusätzlich genutzt: `INVITE`, `UPDATE`, `CANCEL` |
| `rsvp_token_hash` | CHAR(64) | ja (bei Einladungen) | Bestimmt Termin und Person eindeutig, Teil der Organizer-Adresse |

**Erweiterung `calendar_mode`**

| Wert | Bedeutung |
|---|---|
| `feed_invite` | Abo plus Einladungen. Wird in dieser Story aktiviert. |

## 🛠️ Technische Hinweise

- **`bin/notify.php`** (Cron, stündlich): erweitert um Einladungen, `UPDATE` und `CANCEL`. Sucht **fällige** Termine, damit Verpasstes nachgeholt wird. Auslassen: abgesagte Termine, Personen in `absence`, Termine nach Anmeldeschluss, Personen mit Modus ohne Einladungen.
- **`bin/fetch-replies.php`** (Cron, alle 5 Minuten): liest das Postfach per IMAP, z. B. mit `webklex/php-imap` (`ext-imap` ist ab PHP 8.4 nicht mehr im Core), alternativ Mail-Anbieter mit Inbound-Webhook. Parsen mit sabre/vobject.
- **Organizer pro Einladung:** `ORGANIZER:mailto:rsvp+{token}@euer-club.ch`, `From` muss dieselbe Adresse sein (sonst zeigt Gmail teils keine Buttons). Der Mailserver braucht Plus-Adressen oder Catch-all.
- **Feed anpassen:** `CalendarFeedController` blendet Termine aus, für die an die Person eine Einladung verschickt wurde.
- **Änderungen:** `sequence` erhöhen und neue `REQUEST` senden. Das setzt die Zusage im Kalender zurück, passend zur Regel «Verschieben setzt auf offen».
- **Zustellbarkeit:** SPF, DKIM, DMARC müssen korrekt sein.
- **Risiken:** Zustellbarkeit, Verhalten von Outlook («Keine Antwort senden»), Aufwand und Wartung des Antwort-Postfachs.

## 🚫 Nicht im Umfang (Out of Scope)

- Direkte Kalender-Anbindung per Microsoft Graph oder Google Calendar API (Zwei-Wege-Abgleich). Eventuell später als Ausbaustufe für Microsoft-Konten (zusätzlicher Scope `Calendars.ReadWrite`). Google verlangt dafür eine App-Prüfung, Apple, Proton und Swisscom wären nicht erreicht.
- Rückschreiben des Teilnehmerstatus in den Kalender der Person.
- Das Anmelden des Kindes durch die Eltern (eigene Story); Einladungen gehen aber auch an die Erziehungsberechtigten (siehe offene Fragen).

## ❓ Offene Fragen

- [ ] Welches Postfach und welcher Mailserver (Plus-Adressen, Catch-all oder Inbound-Webhook) steht zur Verfügung? → *Stand 16.12.2026: noch nicht entschieden; der Club klärt zuerst, welches Postfach möglich ist.*
- [x] Wie sollen Eltern und Kinder behandelt werden (Einladung an Eltern, Antwort für das Kind)? → **An Kind und Eltern:** Erinnerungen, Einladungen und der Kalender-Feed gehen an das Kind (falls erreichbar) und an die Erziehungsberechtigten (Verknüpfung Erziehungsberechtigte ↔ Kind wie bei der Ausschreibung, gemeinsame Adressen nur einmal); der Feed der Eltern enthält die Termine der Kinder. Die Teilnahme-Antwort bleibt beim Kind; dass Eltern ihr Kind anmelden, bleibt eine eigene Story.
- [x] Sollen Coaches Einladungen für Trainings und Matches gleichermassen erhalten? → **Ja, gleich wie Spielerinnen**, sobald sich Coaches an- und abmelden können (siehe [Terminerinnerungen per Mail](Terminerinnerungen_per_Mail.md)).
- [x] Ist der Vorlauf von 28 Tagen pro Team einstellbar? → **Ja, pro Team einstellbar** (Standard 28 Tage); der Coach legt ihn in den Teameinstellungen fest, wie die Erinnerungszeitpunkte in [Terminerinnerungen per Mail](Terminerinnerungen_per_Mail.md).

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
