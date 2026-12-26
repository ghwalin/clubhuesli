---
name: 📘 Anlass erfassen und Einsätze generieren
about: Anlass mit Datum, Zeiten und Schichten erfassen; durch die Anlassart werden die Einsätze kopiert
title: "[Story] Anlass erfassen und Einsätze generieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (Sprint 4):** Zum grössten Teil umgesetzt und getestet (Backend `HelperEventController`, Oberfläche `#/helper/events`; Tests `tests/behat/features/anlaesse.feature`, `tests/behat/ui/anlaesse.feature`, `tests/unit/HelperEventTest.php`). Alle Szenarien sind umgesetzt (Spiel-Verknüpfung, Absage-Mails, Platzanzahl nur erhöhbar, Mails bei entfallenden Schichten); die Sperre der Anmeldung bei abgesagten Anlässen gilt in [Für Einsatz anmelden](Fuer_Einsatz_anmelden.md). Zeiten werden als Ortszeit (Europe/Zurich) gespeichert, wie im Schema.

## 📖 User Story

**Als** Helferkoordinatorin
**möchte ich** einen Anlass mit Datum, Zeiten und Anzahl Schichten erfassen und ihm eine Anlassart zuweisen,
**damit** alle nötigen Einsätze automatisch — pro Schicht — entstehen und ich sie nicht einzeln erfassen muss.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Grundlage: `../../models/helpers.md` (Anlass, Einsatz); die Anlassart stammt aus [Anlassarten definieren](../3_done/Anlassarten_definieren.md)
- Diese Story beantwortet die offene Frage «Anlässe mit mehreren Schichten (Tagesrunde, Trophy, …)» aus `../../models/helpers.md`: Ein Anlass hat **1..n Schichten**; bei mehr als einer Schicht wird der Einsatzbestand der Anlassart **pro Schicht** kopiert, und jede Schicht hat eine eigene Start- und Endzeit.
- Die Einsätze sind **Kopien**, keine Verweise: Änderungen an Anlassart oder Einsatzart wirken nicht auf einen bereits erfassten Anlass zurück (Grundregel 2). Nur so bleibt nachvollziehbar, was an einem Anlass tatsächlich gefordert war.
- Entscheid: Ein Anlass kann **optional mit einem Spiel** aus dem Teamplan verknüpft werden (26.12.2026; das Datenmodell und die API erlauben weiterhin mehrere) (ein Spiel gehört zu höchstens einem Helferanlass). Das erleichtert die Erfassung und macht die Konfliktprüfung in [Helfereinsätze ausschreiben](Helfereinsaetze_ausschreiben.md) genauer.
- Entscheid: Schichten dürfen sich **überschneiden**. Es gibt **keinen Anmeldeschluss**: Die Anmeldung ist bis zum Ende der jeweiligen Schicht möglich (siehe [Für Einsatz anmelden](../3_done/Fuer_Einsatz_anmelden.md)). Die Koordinatorin kann Einträge jederzeit auch nachträglich einfügen, ändern und löschen.
- **Achtung Begriff:** Der «Anlass» dieser Story ist der **Helferanlass**. Der «Anlass» aus `../../models/teamplan.md` ist ein Spiel oder Training eines Teams. Die beiden sind nicht dasselbe (siehe Technische Hinweise).

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Anlass mit einer Schicht erfassen
    - **Gegeben** ich bin als Helferkoordinatorin angemeldet und die Anlassart «Heimspiel NLB» enthält 1× Spielsekretär und 2× Kuchenbuffet
    - **Wenn** ich den Anlass «Heimspiel NLB – Chilis vs. Zürich» am 14.03.2027 von 18:00 bis 22:00 mit Anlassart «Heimspiel NLB» und 1 Schicht erfasse
    - **Dann** ist der Anlass gespeichert und es sind **3 Einsätze** generiert, deren Zeiten sich aus dem Startoffset und der Dauer der Einsatzarten relativ zu 18:00 ergeben
- [x] **Szenario 2:** Anlass mit mehreren Schichten
    - **Gegeben** die Anlassart «Heimturnier» enthält 1× Spielsekretär und 2× Kuchenbuffet (3 Einsätze)
    - **Wenn** ich den Anlass «Jun-D-Turnier» am 25.04.2027 von 09:00 bis 18:00 mit **3 Schichten** erfasse
    - **Dann** sind **9 Einsätze** generiert, je 3 pro Schicht, und jeder Einsatz ist seiner Schicht zugeordnet
- [x] **Szenario 3:** Schichtzeiten sind Pflicht
    - **Gegeben** ich erfasse einen Anlass mit 3 Schichten
    - **Wenn** ich speichern will, ohne für jede Schicht eine Start- und eine Endzeit anzugeben
    - **Dann** wird nicht gespeichert und die fehlenden Zeiten werden markiert
- [x] **Szenario 4:** Schichtzeiten vorschlagen
    - **Gegeben** ich erfasse einen Anlass von 09:00 bis 18:00 mit 3 Schichten
    - **Wenn** ich die Anzahl Schichten eingebe
    - **Dann** werden die Schichtzeiten als Vorschlag gleichmässig verteilt (09:00–12:00, 12:00–15:00, 15:00–18:00) und ich kann jede einzeln anpassen
- [x] **Szenario 5:** Eine Schicht übernimmt die Anlasszeiten
    - **Gegeben** ich erfasse einen Anlass von 18:00 bis 22:00 mit 1 Schicht
    - **Wenn** ich speichere
    - **Dann** hat die Schicht automatisch die Zeiten 18:00–22:00 und ich muss sie nicht separat erfassen
- [x] **Szenario 5a:** Schichten dürfen sich überschneiden
    - **Gegeben** ich erfasse einen Anlass mit 3 Schichten
    - **Wenn** eine Schicht («Spielsekretär», 09:00–18:00) zeitlich über zwei kürzeren Schichten (09:00–12:00 und 12:00–15:00) liegt
    - **Dann** wird gespeichert; Überschneidungen sind erlaubt
- [x] **Szenario 6:** Schichtzeiten innerhalb des Anlasses
    - **Gegeben** der Anlass dauert von 09:00 bis 18:00
    - **Wenn** ich für eine Schicht 08:00–10:00 oder 17:00–19:00 erfasse
    - **Dann** wird mit der Meldung «Die Schicht muss innerhalb der Zeiten des Anlasses liegen» abgelehnt
- [x] **Szenario 7:** Ungültige Zeitangaben
    - **Gegeben** ich erfasse einen Anlass oder eine Schicht
    - **Wenn** die Endzeit vor oder gleich der Startzeit liegt
    - **Dann** wird mit der Meldung «Die Endzeit muss nach der Startzeit liegen» abgelehnt
- [x] **Szenario 8:** Pflichtfelder fehlen
    - **Gegeben** ich erfasse einen neuen Anlass
    - **Wenn** ich ohne Bezeichnung, Datum, Startzeit, Endzeit oder Anlassart speichere
    - **Dann** wird nicht gespeichert und die fehlenden Felder werden markiert
- [x] **Szenario 9:** Einsätze sind Kopien
    - **Gegeben** der Anlass «Heimspiel NLB» vom 14.03.2027 ist mit 3 Einsätzen erfasst
    - **Wenn** ich anschliessend in der Anlassart die Anzahl Kuchenbuffet auf 3 erhöhe oder die Dauer der Einsatzart ändere
    - **Dann** bleiben die 3 Einsätze dieses Anlasses unverändert
- [x] **Szenario 10:** Anzahl Schichten nachträglich erhöhen
    - **Gegeben** der Anlass «Jun-D-Turnier» hat 2 Schichten mit je 3 Einsätzen
    - **Wenn** ich die Anzahl Schichten auf 3 erhöhe und die Zeiten der neuen Schicht erfasse
    - **Dann** werden für die neue Schicht 3 zusätzliche Einsätze aus der **damals kopierten** Zusammenstellung generiert; die bestehenden Schichten und ihre Anmeldungen bleiben unverändert
- [x] **Szenario 11:** Anzahl Schichten reduzieren, Schicht ohne Anmeldungen
    - **Gegeben** die letzte Schicht eines Anlasses hat keine angemeldeten Helfer
    - **Wenn** ich die Anzahl Schichten reduziere
    - **Dann** werden die Schicht und ihre Einsätze entfernt
- [x] **Szenario 12:** Anzahl Schichten reduzieren, Schicht mit Anmeldungen
    - **Gegeben** in der letzten Schicht sind bereits Helfer angemeldet
    - **Wenn** ich die Anzahl Schichten reduzieren will
    - **Dann** werde ich gewarnt («In dieser Schicht sind n Helfer angemeldet») und muss ausdrücklich bestätigen; die betroffenen Helfer (und die Personen mit Gutschrift) werden per Mail informiert und können sich auf andere offene Einsätze anmelden. Die Mail lässt sich im Dialog abwählen
- [x] **Szenario 12a:** Platzanzahl eines Einsatzes nur erhöhen, sobald Anmeldungen bestehen *(ersetzt die frühere Fassung «Platzanzahl reduzieren»)*
    - **Gegeben** ein Einsatz «Kuchenbuffet» einer Schicht hat 3 Plätze und mindestens für einen Platz besteht eine Anmeldung
    - **Wenn** ich einen Platz dieses Einsatzes entfernen will
    - **Dann** wird das abgewiesen («Für diesen Einsatz gibt es schon Anmeldungen; die Platzanzahl lässt sich nur noch erhöhen»); die Oberfläche bietet «Entfernen» nicht mehr an; ich kann weitere Plätze hinzufügen. Solange keine Anmeldung besteht, lassen sich Plätze frei entfernen (Szenario 14)
- [x] **Szenario 13:** Einzelnen Einsatz hinzufügen
    - **Gegeben** der Anlass «Heimspiel NLB» ist erfasst und ich brauche zusätzlich einen Garderobendienst
    - **Wenn** ich dem Anlass in Schicht 1 einen Einsatz der Einsatzart «Garderobendienst» hinzufüge
    - **Dann** ist der Einsatz Teil des Anlasses, ohne dass die Anlassart geändert wird
- [x] **Szenario 14:** Einzelnen Einsatz entfernen
    - **Gegeben** ein Einsatz eines Anlasses hat keinen angemeldeten Helfer
    - **Wenn** ich ihn entferne
    - **Dann** ist er nicht mehr Teil des Anlasses; bestehen für diesen Einsatz in der Schicht Anmeldungen, ist das Entfernen nicht möglich (Szenario 12a)
- [x] **Szenario 15:** Zeiten eines Einsatzes übersteuern
    - **Gegeben** der Einsatz «Spielsekretär» beginnt gemäss Startoffset um 17:30
    - **Wenn** ich für diesen einen Einsatz 17:00 als Startzeit erfasse
    - **Dann** gilt für diesen Einsatz 17:00; die Einsatzart und die übrigen Einsätze bleiben unverändert
- [x] **Szenario 16:** Anlass in der Vergangenheit
    - **Gegeben** ich erfasse einen Anlass
    - **Wenn** das Datum in der Vergangenheit liegt
    - **Dann** werde ich gewarnt, kann aber speichern (Nacherfassung); die Anmeldung für Schichten, die schon vorbei sind, erfolgt nur noch durch die Koordinatorin
- [x] **Szenario 17:** Anlass absagen
    - **Gegeben** der Anlass «Heimspiel NLB» vom 14.03.2027 findet nicht statt
    - **Wenn** ich ihn auf Status «abgesagt» setze (statt zu löschen)
    - **Dann** bleibt er mit seinen Anmeldungen sichtbar, alle Einsätze sind gesperrt, es sind keine Anmeldungen mehr möglich, und die angemeldeten Helfer sowie die Personen mit Gutschrift erhalten eine Mail («Der Anlass X am … wurde abgesagt. Dein Einsatz entfällt.»); die Einsätze zählen weder als geplant noch als geleistet. Die Mail lässt sich im Dialog abwählen (z. B. bei einem Fehlalarm)
- [x] **Szenario 17a:** Spiel verknüpfen
    - **Gegeben** im Teamplan existiert ein Heimspiel am 14.03.2027, 18:00, Sporthalle Nord
    - **Wenn** ich den erfassten Anlass bearbeite und dieses Spiel auswähle (die Spielliste erscheint nur beim Bearbeiten, ein Spiel pro Zeile, Radiobuttons)
    - **Dann** werden Datum, Zeit und Ort als Vorschlag übernommen und lassen sich anpassen; über die Oberfläche verknüpfe ich höchstens ein Spiel oder «Kein Spiel» (Entscheid 26.12.2026); ein Spiel kann nicht zu zwei Helferanlässen gehören
- [x] **Szenario 17b:** Verknüpftes Spiel wird verschoben oder abgesagt
    - **Gegeben** der Anlass ist mit einem Spiel verknüpft
    - **Wenn** das Spiel verschoben oder abgesagt wird
    - **Dann** erscheint beim Anlass ein Hinweis für die Koordinatorin; Zeiten und Einsätze werden **nicht** automatisch angepasst
- [x] **Szenario 17c:** Anlass ohne Spiel
    - **Gegeben** ich plane ein Vereinsfest
    - **Wenn** ich den Anlass ohne verknüpftes Spiel erfasse
    - **Dann** wird er normal gespeichert
- [x] **Szenario 18:** Anlass löschen
    - **Gegeben** der Anlass «Testanlass» hat keine angemeldeten Helfer
    - **Wenn** ich ihn lösche
    - **Dann** werden der Anlass, seine Schichten und seine Einsätze entfernt; mit angemeldeten Helfern wird das Löschen abgelehnt und auf das Absagen verwiesen
- [x] **Szenario 19:** Keine Berechtigung
    - **Gegeben** ich bin als Benutzer ohne die Rolle Helferkoordinatorin oder Admin angemeldet (z. B. Coach, Geschäftsstelle, Spielerin)
    - **Wenn** ich einen Anlass erfassen oder ändern will
    - **Dann** wird die Funktion nicht angeboten bzw. die Anfrage mit «Keine Berechtigung» abgewiesen

## 🗂️ Datenanforderungen / Attribute

### Anlass

| Attribut        | Typ         | Pflicht | Validierung / Regeln                                                    | Beispiel                 |
|-----------------|-------------|---------|-------------------------------------------------------------------------|--------------------------|
| ID              | UUIDv7      | ✅      | vom System vergeben                                                     | –                        |
| Bezeichnung     | Text        | ✅      | max. 150 Zeichen                                                        | Heimspiel NLB vs. Zürich |
| Anlassart       | Verknüpfung | ✅      | nur aktive Anlassarten; nach dem Generieren nicht mehr änderbar         | Heimspiel NLB            |
| Datum           | Datum       | ✅      | Warnung bei Datum in der Vergangenheit                                  | 14.03.2027               |
| Startzeit       | Zeit        | ✅      |                                                                         | 18:00                    |
| Endzeit         | Zeit        | ✅      | nach der Startzeit                                                      | 22:00                    |
| Anzahl Schichten| Zahl        | ✅      | ganze Zahl ≥ 1; Standard 1                                              | 3                        |
| Saison          | Verknüpfung | ✅      | abgeleitet aus dem Datum (`../../models/season.md`)                     | 2026/27                  |
| Ort             | Text        | ❌      | max. 150 Zeichen                                                        | Sporthalle Nord          |
| Bemerkung       | Text        | ❌      | Freitext                                                                | Eingang Süd benutzen     |
| Spiele          | Verknüpfung | ❌      | 0..n Spiele aus dem Teamplan; ein Spiel gehört zu höchstens einem Anlass  | Chilis vs. Zürich        |
| Status          | Enum        | ✅      | aktiv / abgesagt; Standard: aktiv                                       | aktiv                    |

### Schicht

| Attribut  | Typ    | Pflicht | Validierung / Regeln                                                   | Beispiel |
|-----------|--------|---------|------------------------------------------------------------------------|----------|
| Nummer    | Zahl   | ✅      | 1..n, fortlaufend pro Anlass                                           | 2        |
| Startzeit | Zeit   | ✅      | innerhalb der Anlasszeiten; bei 1 Schicht = Startzeit des Anlasses     | 12:00    |
| Endzeit   | Zeit   | ✅      | nach der Startzeit, innerhalb der Anlasszeiten                         | 15:00    |

### Einsatz (Kopie der Einsatzart)

| Attribut       | Typ         | Pflicht | Validierung / Regeln                                                          | Beispiel        |
|----------------|-------------|---------|-------------------------------------------------------------------------------|-----------------|
| ID             | UUIDv7      | ✅      | vom System vergeben                                                           | –               |
| Schicht        | Verknüpfung | ✅      | Schicht des Anlasses                                                          | Schicht 2       |
| Einsatzart     | Verknüpfung | ✅      | Herkunft, nur informativ                                                      | Spielsekretär   |
| Bezeichnung    | Text        | ✅      | Kopie aus der Einsatzart                                                      | Spielsekretär   |
| Startzeit      | Zeit        | ✅      | Schichtstart + Startoffset; manuell übersteuerbar                             | 17:30           |
| Endzeit        | Zeit        | ✅      | Startzeit + Dauer; manuell übersteuerbar                                      | 21:00           |
| Beschreibung   | Text        | ❌      | Kopie aus der Einsatzart (max. 500 Zeichen)                                   | Verkauf von Kuchen |
| Info-URL       | URL         | ❌      | Kopie aus der Einsatzart                                                      | https://…       |
| Mindestalter   | Zahl        | ❌      | Kopie aus der Einsatzart (nur Warnung bei der Anmeldung)                      | 16              |
| Gruppen        | Liste       | ❌      | Kopie aus der Einsatzart (mind. eine muss erfüllt sein; harter Block bei der Anmeldung) | Spielsekretärin |
| Helfer         | Verknüpfung | ❌      | natürliche Person; leer = offener Einsatz (siehe [Anmeldung](../3_done/Fuer_Einsatz_anmelden.md)) | Peter Muster |
| Gutschrift     | Verknüpfung | ❌      | Teammitglied, dem der Einsatz angerechnet wird                                | Anna Muster     |
| Vertretung     | Text        | ❌      | Name der Vertretung; bei Voraussetzungen Bestätigung durch den Helfer (siehe [Anmeldung](../3_done/Fuer_Einsatz_anmelden.md)) | Peter Muster sen. |
| Status         | Enum        | ✅      | offen / angemeldet / geleistet / nicht erschienen (siehe [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md)) | angemeldet |
| Bemerkung      | Text        | ❌      | Freitext                                                                      | –               |

## 🛠️ Technische Hinweise

- Klassen `HelperEvent` (`id`, `label`, `eventTypeId`, `date`, `startTime`, `endTime`, `shiftCount`, `seasonId`, `location`, `remark`, `status`, `gameIds`), `HelperShift` (`id`, `eventId`, `number`, `startTime`, `endTime`) und `HelperAssignment` (siehe Tabelle oben).
- **Namenskollision beachten:** `../../models/teamplan.md` kennt bereits einen «Anlass» (Spiel/Training eines Teams). Deshalb Präfix `Helper…` für die Klassen dieses Epics; der Teamplan-Anlass bleibt `Event`/`Training`.
- Das Generieren der Einsätze ist eine **Transaktion**: Anlass, Schichten und alle Einsätze werden gemeinsam gespeichert oder gar nicht.
- Der Snapshot (Bezeichnung, Beschreibung, Zeiten, Mindestalter, Gruppen) wird beim Generieren in den Einsatz **kopiert**; die `assignmentTypeId` bleibt nur als Herkunftsnachweis erhalten.
- Zeiten in UTC speichern und in `Europe/Zurich` anzeigen (gleiche Vorgabe wie in [Trainings_erstellen](../3_done/Trainings_erstellen.md)).
- Ein negativer Startoffset kann einen Einsatz **vor** den Anlassbeginn legen (Aufbau); das ist zulässig und wird nicht gegen die Anlasszeiten geprüft.
- API: `POST /helper/events` (generiert Schichten und Einsätze), `PUT /helper/events/{id}`, `POST /helper/events/{id}/assignments`, `DELETE /helper/assignments/{id}`, `POST /helper/events/{id}/cancel`.
- Die Saison wird aus dem Datum abgeleitet; liegt das Datum in keiner Saison, wird der Anlass mit einer Warnung ohne Saison gespeichert (er zählt dann nicht an die Pflichteinsätze).

## 🚫 Nicht im Umfang (Out of Scope)

- Serienanlässe (z. B. alle Heimspiele einer Saison auf einmal erfassen)
- Automatisches Erzeugen von Helferanlässen aus dem Verbandsspielplan (siehe [Matches_aus_Verbandsspielplan_importieren](../1_open/Matches_aus_Verbandsspielplan_importieren.md))
- Zuteilung von Helfern durch die Koordinatorin
- Anmeldeschluss pro Anlass (die Anmeldung ist bis Schichtende möglich)
- Automatisches Anpassen von Zeiten und Einsätzen, wenn sich ein verknüpftes Spiel ändert

## ❓ Offene Fragen

Keine.
