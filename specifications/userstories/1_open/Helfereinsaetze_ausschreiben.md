---
name: 📘 Helfereinsätze ausschreiben
about: E-Mail mit den offenen Einsätzen pro Anlass versenden, mehrfach, mit drei Empfängermodi und Konfliktprüfung
title: "[Story] Helfereinsätze ausschreiben"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Offen. Der eigentliche E-Mail-Versand ist laut `../../sprints/sprint1.md` noch nicht umgesetzt (bisher nur Empfängerlisten).

## 📖 User Story

**Als** Helferkoordinatorin
**möchte ich** pro Anlass eine E-Mail mit den offenen Helfereinsätzen verschicken — auch mehrfach — und dabei die Empfänger gezielt auswählen,
**damit** die offenen Einsätze besetzt werden und niemand angeschrieben wird, der am gleichen Tag selbst ein Spiel oder Training hat.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Die offenen Einsätze stammen aus [Einsätze pro Anlass anzeigen](Einsaetze_pro_Anlass_anzeigen.md), die offenen Pflichteinsätze aus [Pflichteinsätze festlegen](Pflichteinsaetze_festlegen.md).
- **Konflikt:** Hat eine Spielerin am Datum des Helferanlasses selbst ein Spiel oder Training, wird sie **standardmässig nicht angeschrieben** — sie kann an diesem Tag nicht helfen. Grundlage sind die Anlässe aus `../../models/teamplan.md` ([Trainings_erstellen](../2_doing/Trainings_erstellen.md), [Matches_aus_Verbandsspielplan_importieren](Matches_aus_Verbandsspielplan_importieren.md)).
- **Drei Empfängermodi:**
  1. Spielerinnen mit **offenen Pflichteinsätzen**, **ohne Konflikt** — der gezielte erste Aufruf
  2. **Alle Spielerinnen ohne Konflikt** — unabhängig davon, ob die Pflicht erfüllt ist
  3. **Alle Spielerinnen und Helfer** — der letzte Aufruf, Konflikte werden ignoriert
- Bei Spielerinnen sind **immer auch die Erziehungsberechtigten** eingeschlossen (Grundregel 10).
- Zum Empfängerkreis gehören neben Spielerinnen und Erziehungsberechtigten auch Personen, die nur als **Helfer** eingetragen sind (Modus 3).
- Mehrfacher Versand ist ausdrücklich gewollt: ein erster Aufruf, später eine Erinnerung an die noch offenen Einsätze.

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Ausschreibung mit Modus 1
    - **Gegeben** ich bin als Helferkoordinatorin angemeldet und der Anlass «Heimspiel NLB» vom 14.03.2027 hat 4 offene Einsätze
    - **Wenn** ich eine Ausschreibung mit Empfängermodus 1 («Spielerinnen mit offenen Einsätzen, ohne Konflikt») versende
    - **Dann** erhalten nur Spielerinnen mit offenen Pflichteinsätzen und ohne Spiel/Training am 14.03.2027 — sowie deren Erziehungsberechtigte — eine E-Mail mit den 4 offenen Einsätzen
- [ ] **Szenario 2:** Ausschreibung mit Modus 2
    - **Gegeben** die meisten Spielerinnen haben ihre Pflichteinsätze erfüllt, es sind aber noch Einsätze offen
    - **Wenn** ich mit Modus 2 («Spielerinnen ohne Konflikt») versende
    - **Dann** erhalten alle Spielerinnen ohne Konflikt am Datum des Anlasses — und ihre Erziehungsberechtigten — die E-Mail, unabhängig vom Stand der Pflichteinsätze
- [ ] **Szenario 3:** Ausschreibung mit Modus 3
    - **Gegeben** kurz vor dem Anlass sind noch zwei Einsätze offen
    - **Wenn** ich mit Modus 3 («Alle Spielerinnen und Helfer») versende
    - **Dann** erhalten alle Spielerinnen, ihre Erziehungsberechtigten und alle Personen mit der Rolle Helfer die E-Mail; Konflikte werden **nicht** berücksichtigt
- [ ] **Szenario 4:** Konfliktprüfung gegen Spiele und Trainings
    - **Gegeben** das Team «Jun D» hat am 14.03.2027 ein Training und Lea Meier ist Spielerin in diesem Team
    - **Wenn** ich eine Ausschreibung für einen Helferanlass am 14.03.2027 mit Modus 1 oder 2 versende
    - **Dann** erhalten Lea Meier und ihre Erziehungsberechtigten keine E-Mail
- [ ] **Szenario 5:** Kein Konflikt an einem anderen Datum
    - **Gegeben** das Training von Lea Meier ist am 15.03.2027
    - **Wenn** ich eine Ausschreibung für den 14.03.2027 versende
    - **Dann** erhält sie die E-Mail
- [ ] **Szenario 6:** Empfängerliste vor dem Versand prüfen
    - **Gegeben** ich habe einen Anlass und einen Empfängermodus gewählt
    - **Wenn** ich die Vorschau öffne
    - **Dann** sehe ich die Anzahl der Empfänger, die Liste mit Namen und E-Mail-Adresse sowie separat die **wegen Konflikt ausgeschlossenen** Personen mit dem Grund (z. B. «Training Jun D am 14.03.2027»)
- [ ] **Szenario 7:** Ausgeschlossene trotzdem anschreiben
    - **Gegeben** in der Vorschau von Modus 1 sind 3 Personen wegen eines Konflikts ausgeschlossen
    - **Wenn** ich die Option «ausgeschlossene Personen trotzdem anschreiben» setze
    - **Dann** werden sie der Empfängerliste hinzugefügt und erhalten die E-Mail ebenfalls
- [ ] **Szenario 8:** Einzelne Empfänger abwählen
    - **Gegeben** ich sehe die Empfängerliste in der Vorschau
    - **Wenn** ich einzelne Personen abwähle
    - **Dann** erhalten nur die verbleibenden Personen die E-Mail
- [ ] **Szenario 9:** Inhalt der E-Mail
    - **Gegeben** ich versende eine Ausschreibung für den Anlass «Jun-D-Turnier» vom 25.04.2027
    - **Wenn** die E-Mail erzeugt wird
    - **Dann** enthält sie Bezeichnung, Datum, Zeit und Ort des Anlasses sowie alle **offenen** Einsätze mit Schicht, Aufgabe, Zeit und den Voraussetzungen (Mindestalter, Gruppe) und einen Link zur Anmeldung
- [ ] **Szenario 10:** Nur offene Einsätze in der E-Mail
    - **Gegeben** von 9 Einsätzen sind 5 besetzt
    - **Wenn** ich die Ausschreibung versende
    - **Dann** sind in der E-Mail nur die 4 offenen Einsätze aufgeführt
- [ ] **Szenario 11:** Eigener Begleittext
    - **Gegeben** ich versende eine Erinnerung
    - **Wenn** ich einen eigenen Einleitungstext erfasse
    - **Dann** erscheint er in der E-Mail über der Liste der offenen Einsätze
- [ ] **Szenario 12:** Mehrfacher Versand
    - **Gegeben** ich habe für diesen Anlass vor zwei Wochen bereits eine Ausschreibung versendet
    - **Wenn** ich eine zweite Ausschreibung versende
    - **Dann** wird sie ohne Einschränkung versendet und enthält den **aktuellen** Stand der offenen Einsätze
- [ ] **Szenario 13:** Versandverlauf
    - **Gegeben** für einen Anlass wurden mehrere Ausschreibungen versendet
    - **Wenn** ich den Anlass öffne
    - **Dann** sehe ich pro Versand Datum, Zeit, Empfängermodus und Anzahl Empfänger
- [ ] **Szenario 14:** Keine offenen Einsätze
    - **Gegeben** alle Einsätze eines Anlasses sind besetzt
    - **Wenn** ich eine Ausschreibung versenden will
    - **Dann** werde ich darauf hingewiesen («Für diesen Anlass sind alle Einsätze besetzt») und kann nur nach ausdrücklicher Bestätigung versenden
- [ ] **Szenario 15:** Keine Empfänger
    - **Gegeben** der gewählte Modus ergibt keine Empfänger (z. B. alle haben einen Konflikt)
    - **Wenn** ich versenden will
    - **Dann** wird der Versand mit der Meldung «Keine Empfänger für diesen Modus» verhindert und ich werde auf die anderen Modi hingewiesen
- [ ] **Szenario 16:** Gemeinsame E-Mail-Adresse
    - **Gegeben** Anna Muster und ihre Mutter nutzen dieselbe E-Mail-Adresse (laut `../../sprints/sprint2.md` ist die E-Mail-Adresse nicht eindeutig)
    - **Wenn** beide zum Empfängerkreis gehören
    - **Dann** wird die E-Mail nur **einmal** an diese Adresse versendet
- [ ] **Szenario 17:** Person ohne E-Mail-Adresse
    - **Gegeben** eine Spielerin hat keine E-Mail-Adresse erfasst und auch keine Erziehungsberechtigten mit Adresse
    - **Wenn** ich die Vorschau öffne
    - **Dann** erscheint sie separat als «nicht erreichbar», damit ich sie anders kontaktieren kann
- [ ] **Szenario 18:** Ausgetretene Personen
    - **Gegeben** eine Spielerin ist aus dem Team ausgetreten (`Ausgetreten` ist gesetzt)
    - **Wenn** ich eine Ausschreibung versende
    - **Dann** gehört sie nicht zum Empfängerkreis
- [ ] **Szenario 19:** Abgesagter Anlass
    - **Gegeben** der Anlass hat den Status «inaktiv»
    - **Wenn** ich eine Ausschreibung versenden will
    - **Dann** wird das abgelehnt
- [ ] **Szenario 20:** Keine Berechtigung
    - **Gegeben** ich bin als Coach, Spielerin oder Helfer angemeldet
    - **Wenn** ich eine Ausschreibung versenden will
    - **Dann** wird die Funktion nicht angeboten bzw. die Anfrage mit «Keine Berechtigung» abgewiesen

## 🗂️ Datenanforderungen / Attribute

### Ausschreibung (Versandprotokoll)

| Attribut            | Typ         | Pflicht | Validierung / Regeln                                             | Beispiel            |
|---------------------|-------------|---------|------------------------------------------------------------------|---------------------|
| ID                  | UUIDv7      | ✅      | vom System vergeben                                              | –                   |
| Anlass              | Verknüpfung | ✅      | Status aktiv                                                     | Heimspiel NLB       |
| Empfängermodus      | Enum        | ✅      | 1 = offene Einsätze ohne Konflikt / 2 = ohne Konflikt / 3 = alle | 1                   |
| Konflikte einbezogen| Boolean     | ✅      | Standard: false; bei Modus 3 immer true                          | false               |
| Begleittext         | Text        | ❌      | Freitext                                                         | Bitte um Mithilfe … |
| Versendet am        | DateTime    | ✅      | vom System gesetzt                                               | –                   |
| Versendet von       | Verknüpfung | ✅      | angemeldete Person                                               | Helferkoordinatorin |
| Anzahl Empfänger    | Zahl        | ✅      | vom System gesetzt                                               | 42                  |

### Regeln der Empfängermodi

| Modus | Spielerinnen                                | Erziehungsberechtigte | Rolle Helfer | Konfliktprüfung |
|-------|---------------------------------------------|-----------------------|--------------|-----------------|
| 1     | nur mit offenen Pflichteinsätzen            | ✅ (der Spielerinnen) | ❌           | ✅ ausgeschlossen |
| 2     | alle                                         | ✅                    | ❌           | ✅ ausgeschlossen |
| 3     | alle                                         | ✅                    | ✅           | ❌ keine        |

Bei Modus 1 und 2 kann die Konfliktprüfung mit der Option «ausgeschlossene trotzdem anschreiben» aufgehoben werden.

## 🛠️ Technische Hinweise

- Klasse `HelperCallout` (`id`, `eventId`, `recipientMode`, `includeConflicts`, `message`, `sentAt`, `sentBy`, `recipientCount`) plus `HelperCalloutRecipient` (`calloutId`, `personId`, `email`, `excluded`, `exclusionReason`) für die Nachvollziehbarkeit.
- **Konfliktprüfung:** Abgleich des `date` des Helferanlasses mit den Anlässen aus `../../models/teamplan.md` jener Teams, in denen die Person in der Saison Spielerin ist (Status aktiv, nicht abgesagt). Geprüft wird nur das **Datum**, nicht die Uhrzeit — eine Spielerin mit Spiel am selben Tag soll nicht zusätzlich helfen müssen.
- **Deduplizierung** der Empfänger über die E-Mail-Adresse (Szenario 16), da die Adresse laut `../../sprints/sprint2.md` nicht eindeutig ist.
- Modus 1 nutzt für «offene Pflichteinsätze» dieselbe Berechnung wie [Pflichteinsätze festlegen](Pflichteinsaetze_festlegen.md); die Logik existiert nur einmal.
- Versand **asynchron** über eine Queue, damit die Anfrage nicht blockiert; das Protokoll wird vor dem Versand geschrieben.
- Der Anmeldelink führt auf den Anlass; die Anmeldung selbst verlangt eine Anmeldung am System (siehe [Für einen Einsatz anmelden](Fuer_Einsatz_anmelden.md)).
- E-Mail als Text **und** HTML; die offenen Einsätze als Tabelle nach Schicht gruppiert.
- Die Empfänger stehen in **BCC** bzw. es wird pro Empfänger eine eigene E-Mail versendet, damit keine Adressen offengelegt werden.

## 🔗 Abhängigkeiten

- **E-Mail-Versand** ist noch nicht umgesetzt (`../../sprints/sprint1.md`: bisher nur Empfängerliste). Diese Story kann in einem ersten Schritt auf die **Empfängerliste plus Vorschau** reduziert werden; der Versand folgt mit der Versand-Story.
- **Spiele und Trainings** müssen erfasst sein, sonst findet die Konfliktprüfung nichts und Modus 1 und 2 verhalten sich wie ohne Konflikt.
- **Rollen** Spielerin und Eltern/Helfer sowie die neue Rolle Helferkoordinatorin.

## 🚫 Nicht im Umfang (Out of Scope)

- Allgemeiner E-Mail-Versand an Gruppen (eigene Story)
- SMS, Push-Benachrichtigungen oder WhatsApp
- Automatischer Versand nach Zeitplan (z. B. «10 Tage vor dem Anlass»)
- Persönliche Erinnerung an die eigenen übernommenen Einsätze
- Abmeldung von Ausschreibungen (Opt-out) pro Person

## ❓ Offene Fragen

- Gilt ein Konflikt auch dann, wenn die Spielerin für das Spiel/Training **abgesagt** hat (Teilnahmestatus «Absage»)?
- Sollen Spiele und Trainings **aller** Teams der Person zählen oder nur die ihres Haupt-Teams?
- Soll der Versand pro Anlass auf eine Anzahl begrenzt oder ein Mindestabstand zwischen zwei Ausschreibungen verlangt werden?
- Sollen Coaches des betroffenen Teams eine Kopie erhalten?
- Braucht es einen automatischen Versand, sobald ein Anlass X Tage vor dem Datum noch offene Einsätze hat?
