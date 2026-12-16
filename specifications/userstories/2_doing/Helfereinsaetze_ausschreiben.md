---
name: 📘 Helfereinsätze ausschreiben
about: E-Mail mit den offenen Einsätzen pro Anlass versenden, mehrfach, mit automatischem Standard-Empfängerkreis, wählbaren weiteren Empfängergruppen und Konfliktprüfung
title: "[Story] Helfereinsätze ausschreiben"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Änderung (Dezember 2026):** Die drei Empfängermodi werden durch **einen Standard-Empfängerkreis plus wählbare weitere Empfängergruppen** ersetzt (Szenarien 1 bis 3b, 15, 16 sowie Datenanforderungen). Umgesetzt in `HelperCalloutService`/`HelperCalloutController` (Optionen `includeSatisfiedPlayers`, `includeCoaches`, `includeOtherHelpers`; Spalten `include_satisfied`, `include_coaches`, `include_others` statt `recipient_mode`/`copy_coaches`; die Datenbank ist neu aufzusetzen). Tests: `tests/behat/features/ausschreibung.feature`.
>
> **Status (Sprint 4, früherer Stand):** Weitgehend umgesetzt: Empfängerliste mit Vorschau, Konfliktprüfung, Mindestabstand, **asynchroner E-Mail-Versand** (die Ausschreibung merkt die Mails in `mail_queue` vor; `bin/send_mails.php` per Cron versendet pro Lauf ein Paket von `mail_batch_size` Mails, Standard 30, bei Fehlern bis zu 5 Versuche; Transport `MailTransport`: `SmtpMailTransport` bei konfiguriertem `smtp.host`, sonst `PhpMailTransport`; lokal nimmt `bin/smtp_sink.py` die Mails ohne Versand entgegen), Protokoll und Verlauf mit Zustellstatus (`HelperCalloutController`, `HelperCalloutService`, `HelperCalloutDao`; Oberfläche `#/helper/callout/{id}`; Tests `tests/behat/features/ausschreibung.feature`, `tests/behat/ui/ausschreibung.feature`, `tests/unit/SmtpMailTransportTest.php`, `tests/unit/MailQueueSenderTest.php`). **Nicht umgesetzt:** Szenario 4c (Spiel-Verknüpfung), 12c (Erinnerung an die Koordinatorin mit Einstellung) und 18 (Ausgetretene sind im Code ausgenommen, aber nicht getestet). Abweichung Modus 3: «weitere Personen» sind alle Personen mit Mitgliedschaft in der laufenden Saison plus alle, die schon einen Einsatz übernommen haben (nicht nur Konten).

## 📖 User Story

**Als** Helferkoordinatorin
**möchte ich** pro Anlass eine E-Mail mit den offenen Helfereinsätzen verschicken — auch mehrfach — und dabei die Empfänger gezielt auswählen,
**damit** die offenen Einsätze besetzt werden und niemand angeschrieben wird, der am gleichen Tag selbst ein Spiel oder Training hat.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Die offenen Einsätze stammen aus [Einsätze pro Anlass anzeigen](../3_done/Einsaetze_pro_Anlass_anzeigen.md), die offenen Pflichteinsätze aus [Pflichteinsätze festlegen](../3_done/Pflichteinsaetze_festlegen.md).
- **Konflikt:** Hat eine Spielerin am Datum des Helferanlasses selbst ein Spiel oder Training, wird sie **standardmässig nicht angeschrieben** — sie kann an diesem Tag nicht helfen. Grundlage sind die Anlässe aus `../../models/teamplan.md` ([Trainings_erstellen](../3_done/Trainings_erstellen.md), [Matches_aus_Verbandsspielplan_importieren](../1_open/Matches_aus_Verbandsspielplan_importieren.md)).
- **Standard-Empfängerkreis (automatisch, immer):** Spielerinnen, die **noch zu wenig Einsätze** haben (offene Pflichteinsätze) **und** **keinen Terminkonflikt** mit einem Training oder Spiel am Tag des Anlasses haben — der gezielte erste Aufruf.
- **Weitere Empfängergruppen (optional, einzeln zuschaltbar, Standard: aus):**
  1. **Auch Spielerinnen mit genügend Einsätzen** (weiterhin ohne Konflikt)
  2. **Auch Coaches** — die Mail ist an sie als **Aufruf** formuliert, ihre Spielerinnen zur Mithilfe aufzufordern
  3. **Auch sonstige Personen, die in dieser Saison schon Helfereinsätze haben** (z. B. Eltern, Freunde, selbst registrierte Helfer) — die Mail ist als **Bitte** formuliert
- Bei Spielerinnen sind **immer auch die Erziehungsberechtigten** eingeschlossen (Grundregel 10).
- Coaches und sonstige Helfer gehören nur auf Wunsch zum Empfängerkreis (siehe oben). Ein «letzter Aufruf an alle» ist nicht mehr vorgesehen.
- Mehrfacher Versand ist ausdrücklich gewollt: ein erster Aufruf, später eine Erinnerung an die noch offenen Einsätze.
- Entscheid Konflikt: Hat die Person für das Spiel/Training **abgesagt** (Teilnahmestatus «Absage»), gilt es **nicht** als Konflikt. «Zusage» und «keine Antwort» zählen als Konflikt. Es zählen die Spiele und Trainings **aller Teams**, in denen die Person zum Zeitpunkt des Anlasses Mitglied ist (kein «Haupt-Team»); Coaches und Funktionäre mit Teammitgliedschaft werden gleich behandelt. Die Prüfung gilt zum Versandzeitpunkt, es gibt keinen Rückruf.
- Entscheid Versand: Zwischen zwei Ausschreibungen für denselben Anlass gilt pro Person ein **Mindestabstand von 24 Stunden**, den die Koordinatorin mit Bestätigung («Trotzdem erneut senden») übergehen kann. Eine Maximalzahl gibt es nicht.
- Entscheid Coaches: Die Coaches der betroffenen Teams erhalten **nur auf Wunsch** eine Kopie (Option in der Vorschau, standardmässig aus).
- Entscheid Automatik: Es gibt **keinen automatischen Versand** an Helfer. Stattdessen erhält die Koordinatorin eine **Erinnerung**, wenn ein Anlass 7 Tage vorher noch offene Einsätze hat.

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Standard-Ausschreibung
    - **Gegeben** ich bin als Helferkoordinatorin angemeldet und der Anlass «Heimspiel NLB» vom 14.03.2027 hat 4 offene Einsätze
    - **Wenn** ich eine Ausschreibung ohne zusätzliche Empfängergruppen versende
    - **Dann** erhalten nur Spielerinnen mit offenen Pflichteinsätzen und ohne Spiel/Training am 14.03.2027 — sowie deren Erziehungsberechtigte — eine E-Mail mit den 4 offenen Einsätzen; Spielerinnen mit genügend Einsätzen, Coaches und sonstige Helfer erhalten nichts
- [x] **Szenario 2:** Auch Spielerinnen mit genügend Einsätzen
    - **Gegeben** die meisten Spielerinnen haben ihre Pflichteinsätze erfüllt, es sind aber noch Einsätze offen
    - **Wenn** ich die Gruppe «Auch Spielerinnen mit genügend Einsätzen» zuschalte
    - **Dann** erhalten zusätzlich alle Spielerinnen ohne Konflikt am Datum des Anlasses — und ihre Erziehungsberechtigten — die E-Mail
- [x] **Szenario 3:** Auch Coaches
    - **Gegeben** es sind kurz vor dem Anlass noch Einsätze offen
    - **Wenn** ich die Gruppe «Auch Coaches» zuschalte
    - **Dann** erhalten alle Coaches der Saison ohne Terminkonflikt (wie bei Spielerinnen) eine E-Mail, die sie **auffordert, ihre Spielerinnen** zur Übernahme der offenen Einsätze zu bewegen (mit Liste der offenen Einsätze und Anmeldelink); ohne E-Mail-Adresse erscheinen sie als «nicht erreichbar»
- [x] **Szenario 3a:** Auch sonstige Helfer der Saison
    - **Gegeben** Heidi Helfer (kein Mitglied) und der Vater einer Spielerin haben in dieser Saison bereits Helfereinsätze übernommen
    - **Wenn** ich die Gruppe «Auch Personen mit Helfereinsätzen in dieser Saison» zuschalte
    - **Dann** erhalten sie eine E-Mail, die sie **um Mithilfe bittet**; Wer in derselben Schicht schon einen Einsatz hat, wird nicht angeschrieben; Personen ohne Einsatz in dieser Saison, ausgetretene und inaktive Personen erhalten nichts
- [x] **Szenario 3b:** Gruppen kombinieren und Mailtext je Gruppe
    - **Gegeben** ich schalte mehrere Gruppen zu
    - **Wenn** die Vorschau erscheint
    - **Dann** sehe ich die Empfänger nach Gruppe getrennt (Spielerinnen, Erziehungsberechtigte, Coaches, sonstige Helfer); jede Gruppe erhält ihren eigenen Einleitungssatz, der Begleittext (Szenario 11) steht bei allen; wer zu mehreren Gruppen gehört, erhält nur **eine** Mail, in der Reihenfolge Spielerin vor Coach vor Helfer
- [x] **Szenario 4:** Konfliktprüfung gegen Spiele und Trainings
    - **Gegeben** das Team «Jun D» hat am 14.03.2027 ein Training und Lea Meier ist Spielerin in diesem Team
    - **Wenn** ich eine Ausschreibung für einen Helferanlass am 14.03.2027 im Standard oder mit zugeschalteten Spielerinnen versende
    - **Dann** erhalten Lea Meier und ihre Erziehungsberechtigten keine E-Mail, sofern sie nicht abgesagt hat (siehe Szenario 4a)
- [x] **Szenario 4a:** Absage ist kein Konflikt
    - **Gegeben** Lea Meier hat für das Training am 14.03.2027 abgesagt
    - **Wenn** ich eine Ausschreibung im Standard oder mit zugeschalteten Spielerinnen versende
    - **Dann** wird sie angeschrieben; bei Teilnahmestatus «Zusage» oder «keine Antwort» bleibt es ein Konflikt. In der Vorschau steht der Grund, z. B. «Training U17, Mittwoch 18:00, zugesagt»
- [x] **Szenario 4b:** Spiele und Trainings aller Teams
    - **Gegeben** Lea Meier spielt in den Teams «U17» und «Damen 1» und hat nur im Team «Damen 1» am 14.03.2027 ein Spiel (zugesagt)
    - **Wenn** ich eine Ausschreibung im Standard oder mit zugeschalteten Spielerinnen versende
    - **Dann** ist das ein Konflikt; Teams, aus denen sie ausgetreten ist, zählen nicht
- [ ] **Szenario 4c:** Verknüpftes Spiel
    - **Gegeben** der Anlass ist mit einem Heimspiel von «Damen 1» verknüpft
    - **Wenn** ich die Vorschau öffne
    - **Dann** werden die Spielerinnen von «Damen 1» mit Zusage oder ohne Antwort als Konflikt mit dem verknüpften Spiel aufgeführt
- [x] **Szenario 5:** Kein Konflikt an einem anderen Datum
    - **Gegeben** das Training von Lea Meier ist am 15.03.2027
    - **Wenn** ich eine Ausschreibung für den 14.03.2027 versende
    - **Dann** erhält sie die E-Mail
- [x] **Szenario 6:** Empfängerliste vor dem Versand prüfen
    - **Gegeben** ich habe einen Anlass und einen Empfängermodus gewählt
    - **Wenn** ich die Vorschau öffne
    - **Dann** sehe ich die Anzahl der Empfänger, die Liste mit Namen und E-Mail-Adresse sowie separat die **wegen Konflikt ausgeschlossenen** Personen mit dem Grund (z. B. «Training Jun D am 14.03.2027»)
- [x] **Szenario 7:** Ausgeschlossene trotzdem anschreiben
    - **Gegeben** in der Vorschau des Standards sind 3 Personen wegen eines Konflikts ausgeschlossen
    - **Wenn** ich die Option «ausgeschlossene Personen trotzdem anschreiben» setze
    - **Dann** werden sie der Empfängerliste hinzugefügt und erhalten die E-Mail ebenfalls
- [x] **Szenario 8:** Einzelne Empfänger abwählen
    - **Gegeben** ich sehe die Empfängerliste in der Vorschau
    - **Wenn** ich einzelne Personen abwähle
    - **Dann** erhalten nur die verbleibenden Personen die E-Mail
- [x] **Szenario 9:** Inhalt der E-Mail
    - **Gegeben** ich versende eine Ausschreibung für den Anlass «Jun-D-Turnier» vom 25.04.2027
    - **Wenn** die E-Mail erzeugt wird
    - **Dann** enthält sie Bezeichnung, Datum, Zeit und Ort des Anlasses sowie alle **offenen** Einsätze mit Schicht, Aufgabe, Zeit und den Voraussetzungen (Mindestalter, Gruppe) und einen Link zur Anmeldung
- [x] **Szenario 10:** Nur offene Einsätze in der E-Mail
    - **Gegeben** von 9 Einsätzen sind 5 besetzt
    - **Wenn** ich die Ausschreibung versende
    - **Dann** sind in der E-Mail nur die 4 offenen Einsätze aufgeführt
- [x] **Szenario 11:** Eigener Begleittext
    - **Gegeben** ich versende eine Erinnerung
    - **Wenn** ich einen eigenen Einleitungstext erfasse
    - **Dann** erscheint er in der E-Mail über der Liste der offenen Einsätze
- [x] **Szenario 12:** Mehrfacher Versand
    - **Gegeben** ich habe für diesen Anlass vor zwei Wochen bereits eine Ausschreibung versendet
    - **Wenn** ich eine zweite Ausschreibung versende
    - **Dann** wird sie versendet und enthält den **aktuellen** Stand der offenen Einsätze; es gibt keine Maximalzahl an Ausschreibungen
- [x] **Szenario 12a:** Mindestabstand von 24 Stunden
    - **Gegeben** ich habe vor 3 Stunden an Anna Muster eine Ausschreibung für diesen Anlass versendet
    - **Wenn** ich erneut versende
    - **Dann** wird Anna Muster in der Vorschau als «gesperrt (letzter Versand vor 3 Stunden)» geführt und nicht angeschrieben; Personen, die beim ersten Versand nicht dabei waren, werden sofort angeschrieben; mit «Trotzdem erneut senden» hebe ich die Sperre auf
- [x] **Szenario 12b (entfällt):** Kopie an die Coaches
    - **Gegeben** ich öffne die Vorschau
    - **Wenn** ich «Coaches der betroffenen Teams in Kopie» ankreuze (Standard: nicht angekreuzt)
    - **Dann** erhalten die Coaches der Teams der angeschriebenen Personen dieselbe E-Mail mit Betreff-Zusatz «(Kopie für Coaches)» und der Angabe, wer angeschrieben wurde; sie sehen nur Namen aus ihren eigenen Teams
- [ ] **Szenario 12c:** Erinnerung an die Koordinatorin
    - **Gegeben** ein Anlass hat 7 Tage vor dem Datum noch 3 offene Einsätze
    - **Wenn** der Zeitpunkt erreicht ist
    - **Dann** erhält die Helferkoordinatorin einmalig eine E-Mail «Anlass X am … hat noch 3 offene Einsätze» mit Link zur Ausschreibung; es wird nichts automatisch an Helfer versendet; bei vollständig besetztem Anlass entfällt die Erinnerung; die Anzahl Tage ist systemweit einstellbar (Standard 7) und pro Anlass überschreibbar
- [x] **Szenario 13:** Versandverlauf
    - **Gegeben** für einen Anlass wurden mehrere Ausschreibungen versendet
    - **Wenn** ich den Anlass öffne
    - **Dann** sehe ich pro Versand Datum, Zeit, Empfängermodus und Anzahl Empfänger
- [x] **Szenario 14:** Keine offenen Einsätze
    - **Gegeben** alle Einsätze eines Anlasses sind besetzt
    - **Wenn** ich eine Ausschreibung versenden will
    - **Dann** werde ich darauf hingewiesen («Für diesen Anlass sind alle Einsätze besetzt») und kann nur nach ausdrücklicher Bestätigung versenden
- [x] **Szenario 15:** Keine Empfänger
    - **Gegeben** der Standard und die zugeschalteten Gruppen ergeben keine Empfänger (z. B. alle haben einen Konflikt)
    - **Wenn** ich versenden will
    - **Dann** wird der Versand mit der Meldung «Keine Empfänger» verhindert und ich werde auf die zuschaltbaren Gruppen hingewiesen
- [x] **Szenario 16:** Gemeinsame E-Mail-Adresse
    - **Gegeben** Anna Muster und ihre Mutter nutzen dieselbe E-Mail-Adresse (laut `../../sprints/sprint2.md` ist die E-Mail-Adresse nicht eindeutig)
    - **Wenn** beide zum Empfängerkreis gehören
    - **Dann** wird die E-Mail nur **einmal** an diese Adresse versendet
- [x] **Szenario 17:** Person ohne E-Mail-Adresse
    - **Gegeben** eine Spielerin hat keine E-Mail-Adresse erfasst und auch keine Erziehungsberechtigten mit Adresse
    - **Wenn** ich die Vorschau öffne
    - **Dann** erscheint sie separat als «nicht erreichbar», damit ich sie anders kontaktieren kann
- [ ] **Szenario 18:** Ausgetretene Personen
    - **Gegeben** eine Spielerin ist aus dem Team ausgetreten (`Ausgetreten` ist gesetzt)
    - **Wenn** ich eine Ausschreibung versende
    - **Dann** gehört sie nicht zum Empfängerkreis
- [x] **Szenario 19:** Abgesagter Anlass
    - **Gegeben** der Anlass hat den Status «abgesagt»
    - **Wenn** ich eine Ausschreibung versenden will
    - **Dann** wird das abgelehnt
- [x] **Szenario 20:** Keine Berechtigung
    - **Gegeben** ich bin als Benutzer ohne die Rolle Helferkoordinatorin oder Admin angemeldet (z. B. Coach, Geschäftsstelle, Spielerin)
    - **Wenn** ich eine Ausschreibung versenden will
    - **Dann** wird die Funktion nicht angeboten bzw. die Anfrage mit «Keine Berechtigung» abgewiesen

## 🗂️ Datenanforderungen / Attribute

### Ausschreibung (Versandprotokoll)

| Attribut            | Typ         | Pflicht | Validierung / Regeln                                             | Beispiel            |
|---------------------|-------------|---------|------------------------------------------------------------------|---------------------|
| ID                  | UUIDv7      | ✅      | vom System vergeben                                              | –                   |
| Anlass              | Verknüpfung | ✅      | Status aktiv                                                     | Heimspiel NLB       |
| Zusatzgruppen       | Flags       | ✅      | Spielerinnen mit genügend Einsätzen / Coaches / sonstige Helfer der Saison; Standard: alle aus | Coaches |
| Konflikte einbezogen| Boolean     | ✅      | Standard: false (gilt für Spielerinnen und Coaches; sonstige Helfer: nur Prüfung auf denselben Einsatz in der Schicht) | false |
| Begleittext         | Text        | ❌      | Freitext                                                         | Bitte um Mithilfe … |
| Coaches in Kopie    | Boolean     | ✅      | Standard: false                                                  | false               |
| Mindestabstand übergangen | Boolean | ✅     | Standard: false                                                  | false               |
| Versendet am        | DateTime    | ✅      | vom System gesetzt                                               | –                   |
| Versendet von       | Verknüpfung | ✅      | angemeldete Person                                               | Helferkoordinatorin |
| Anzahl Empfänger    | Zahl        | ✅      | vom System gesetzt                                               | 42                  |

### Empfängergruppen

| Gruppe                                   | Wann                      | Erziehungsberechtigte | Konfliktprüfung | Mailtext        |
|------------------------------------------|---------------------------|-----------------------|-----------------|-----------------|
| Spielerinnen mit offenen Pflichteinsätzen| immer (Standard)          | ✅                    | ✅ ausgeschlossen | Aufruf an die Spielerin |
| Spielerinnen mit genügend Einsätzen      | zuschaltbar               | ✅                    | ✅ ausgeschlossen | Aufruf (Bitte um freiwillige Mithilfe) |
| Coaches                                  | zuschaltbar               | ❌                    | ✅ wie Spielerinnen |  Aufruf, die Spielerinnen aufzufordern |
| Sonstige Personen mit Einsatz in der Saison | zuschaltbar            | ❌                    | nur: bereits in derselben Schicht eingesetzt |  Bitte um Mithilfe |

Bei den Spielerinnen kann die Konfliktprüfung mit der Option «ausgeschlossene trotzdem anschreiben» aufgehoben werden.

## 🛠️ Technische Hinweise

- Klasse `HelperCallout` (`id`, `eventId`, `includeSatisfiedPlayers`, `includeCoaches`, `includeOtherHelpers` (statt `recipientMode`), `includeConflicts`, `copyCoaches`, `overrideMinInterval`, `message`, `sentAt`, `sentBy`, `recipientCount`) plus `HelperCalloutRecipient` (`calloutId`, `personId`, `email`, `excluded`, `exclusionReason`) für die Nachvollziehbarkeit.
- **Konfliktprüfung:** Abgleich des `date` des Helferanlasses mit den Anlässen aus `../../models/teamplan.md` jener Teams, in denen die Person in der Saison Spielerin ist (Status aktiv, Mitgliedschaft zum Anlassdatum, **alle** Teams der Person; Teilnahmestatus «Absage» zählt nicht). Geprüft wird nur das **Datum**, nicht die Uhrzeit — eine Spielerin mit Spiel am selben Tag soll nicht zusätzlich helfen müssen.
- **Deduplizierung** der Empfänger über die E-Mail-Adresse (Szenario 16), da die Adresse laut `../../sprints/sprint2.md` nicht eindeutig ist.
- Der Standard-Empfängerkreis nutzt für «offene Pflichteinsätze» dieselbe Berechnung wie [Pflichteinsätze festlegen](../3_done/Pflichteinsaetze_festlegen.md); die Logik existiert nur einmal.
- Versand **asynchron** über eine Queue, damit die Anfrage nicht blockiert; das Protokoll wird vor dem Versand geschrieben.
- **Mindestabstand:** Beim Versand wird pro Person (`HelperCalloutRecipient`) der letzte Versand für denselben Anlass gesucht; liegt er weniger als 24 Stunden zurück, wird die Person ausgeschlossen (`exclusionReason` = «Mindestabstand»), ausser `overrideMinInterval` ist gesetzt.
- Die **Erinnerung an die Koordinatorin** (7 Tage vorher) läuft als täglicher Job, der pro Anlass höchstens einmal eine Mail erzeugt (Flag am Anlass).
- Der Anmeldelink führt auf den Anlass; die Anmeldung selbst verlangt eine Anmeldung am System (siehe [Für einen Einsatz anmelden](../3_done/Fuer_Einsatz_anmelden.md)).
- E-Mail als Text **und** HTML; die offenen Einsätze als Tabelle nach Schicht gruppiert.
- Die Empfänger stehen in **BCC** bzw. es wird pro Empfänger eine eigene E-Mail versendet, damit keine Adressen offengelegt werden.

## 🔗 Abhängigkeiten

- **E-Mail-Versand** ist noch nicht umgesetzt (`../../sprints/sprint1.md`: bisher nur Empfängerliste). Diese Story kann in einem ersten Schritt auf die **Empfängerliste plus Vorschau** reduziert werden; der Versand folgt mit der Versand-Story.
- **Spiele und Trainings** müssen erfasst sein, sonst findet die Konfliktprüfung nichts und verhält sich die Ausschreibung wie ohne Konflikt.
- **Rolle** Helferkoordinatorin (neu, `helper_coordinator`). Spielerin ergibt sich aus der Teammitgliedschaft; Eltern und Freunde sind normale Benutzer ohne Rolle.

## 🚫 Nicht im Umfang (Out of Scope)

- Allgemeiner E-Mail-Versand an Gruppen (eigene Story)
- SMS, Push-Benachrichtigungen oder WhatsApp
- Automatischer Versand der Ausschreibung an Helfer nach Zeitplan (nur die Erinnerung an die Koordinatorin ist im Umfang)
- Maximalzahl an Ausschreibungen pro Anlass
- Persönliche Erinnerung an die eigenen übernommenen Einsätze
- Abmeldung von Ausschreibungen (Opt-out) pro Person

## ❓ Offene Fragen

**Entschieden:**

1. Die Option «Coaches in Kopie» (Szenario 12b) **entfällt**; die Gruppe «Auch Coaches» ersetzt sie.
2. **Konflikte:** Coaches werden auf dieselben Terminkonflikte geprüft wie Spielerinnen (Training oder Spiel am Tag des Anlasses, Absage ist kein Konflikt). Bei sonstigen Helfern wird nur geprüft, ob sie in **derselben Schicht** des Anlasses bereits einen Einsatz haben.
3. Die Coaches-Gruppe umfasst **alle Coaches** der laufenden Saison ohne Terminkonflikt (wie unter 2).

**Ebenfalls entschieden:**

4. Bereits versendete Ausschreibungen werden nicht umgerechnet: es gibt keine produktiven Daten, die Datenbank wird neu aufgesetzt.
