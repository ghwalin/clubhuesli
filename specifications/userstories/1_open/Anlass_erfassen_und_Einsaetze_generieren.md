---
name: 📘 Anlass erfassen und Einsätze generieren
about: Anlass mit Datum, Zeiten und Schichten erfassen; durch die Anlassart werden die Einsätze kopiert
title: "[Story] Anlass erfassen und Einsätze generieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Offen.

## 📖 User Story

**Als** Helferkoordinatorin
**möchte ich** einen Anlass mit Datum, Zeiten und Anzahl Schichten erfassen und ihm eine Anlassart zuweisen,
**damit** alle nötigen Einsätze automatisch — pro Schicht — entstehen und ich sie nicht einzeln erfassen muss.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Grundlage: `../../models/helpers.md` (Anlass, Einsatz); die Anlassart stammt aus [Anlassarten definieren](Anlassarten_definieren.md)
- Diese Story beantwortet die offene Frage «Anlässe mit mehreren Schichten (Tagesrunde, Trophy, …)» aus `../../models/helpers.md`: Ein Anlass hat **1..n Schichten**; bei mehr als einer Schicht wird der Einsatzbestand der Anlassart **pro Schicht** kopiert, und jede Schicht hat eine eigene Start- und Endzeit.
- Die Einsätze sind **Kopien**, keine Verweise: Änderungen an Anlassart oder Einsatzart wirken nicht auf einen bereits erfassten Anlass zurück (Grundregel 2). Nur so bleibt nachvollziehbar, was an einem Anlass tatsächlich gefordert war.
- **Achtung Begriff:** Der «Anlass» dieser Story ist der **Helferanlass**. Der «Anlass» aus `../../models/teamplan.md` ist ein Spiel oder Training eines Teams. Die beiden sind nicht dasselbe (siehe Technische Hinweise).

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Anlass mit einer Schicht erfassen
    - **Gegeben** ich bin als Helferkoordinatorin angemeldet und die Anlassart «Heimspiel NLB» enthält 1× Spielsekretär und 2× Kuchenbuffet
    - **Wenn** ich den Anlass «Heimspiel NLB – Chilis vs. Zürich» am 14.03.2027 von 18:00 bis 22:00 mit Anlassart «Heimspiel NLB» und 1 Schicht erfasse
    - **Dann** ist der Anlass gespeichert und es sind **3 Einsätze** generiert, deren Zeiten sich aus dem Startoffset und der Dauer der Einsatzarten relativ zu 18:00 ergeben
- [ ] **Szenario 2:** Anlass mit mehreren Schichten
    - **Gegeben** die Anlassart «Heimturnier» enthält 1× Spielsekretär und 2× Kuchenbuffet (3 Einsätze)
    - **Wenn** ich den Anlass «Jun-D-Turnier» am 25.04.2027 von 09:00 bis 18:00 mit **3 Schichten** erfasse
    - **Dann** sind **9 Einsätze** generiert, je 3 pro Schicht, und jeder Einsatz ist seiner Schicht zugeordnet
- [ ] **Szenario 3:** Schichtzeiten sind Pflicht
    - **Gegeben** ich erfasse einen Anlass mit 3 Schichten
    - **Wenn** ich speichern will, ohne für jede Schicht eine Start- und eine Endzeit anzugeben
    - **Dann** wird nicht gespeichert und die fehlenden Zeiten werden markiert
- [ ] **Szenario 4:** Schichtzeiten vorschlagen
    - **Gegeben** ich erfasse einen Anlass von 09:00 bis 18:00 mit 3 Schichten
    - **Wenn** ich die Anzahl Schichten eingebe
    - **Dann** werden die Schichtzeiten als Vorschlag gleichmässig verteilt (09:00–12:00, 12:00–15:00, 15:00–18:00) und ich kann jede einzeln anpassen
- [ ] **Szenario 5:** Eine Schicht übernimmt die Anlasszeiten
    - **Gegeben** ich erfasse einen Anlass von 18:00 bis 22:00 mit 1 Schicht
    - **Wenn** ich speichere
    - **Dann** hat die Schicht automatisch die Zeiten 18:00–22:00 und ich muss sie nicht separat erfassen
- [ ] **Szenario 6:** Schichtzeiten innerhalb des Anlasses
    - **Gegeben** der Anlass dauert von 09:00 bis 18:00
    - **Wenn** ich für eine Schicht 08:00–10:00 oder 17:00–19:00 erfasse
    - **Dann** wird mit der Meldung «Die Schicht muss innerhalb der Zeiten des Anlasses liegen» abgelehnt
- [ ] **Szenario 7:** Ungültige Zeitangaben
    - **Gegeben** ich erfasse einen Anlass oder eine Schicht
    - **Wenn** die Endzeit vor oder gleich der Startzeit liegt
    - **Dann** wird mit der Meldung «Die Endzeit muss nach der Startzeit liegen» abgelehnt
- [ ] **Szenario 8:** Pflichtfelder fehlen
    - **Gegeben** ich erfasse einen neuen Anlass
    - **Wenn** ich ohne Bezeichnung, Datum, Startzeit, Endzeit oder Anlassart speichere
    - **Dann** wird nicht gespeichert und die fehlenden Felder werden markiert
- [ ] **Szenario 9:** Einsätze sind Kopien
    - **Gegeben** der Anlass «Heimspiel NLB» vom 14.03.2027 ist mit 3 Einsätzen erfasst
    - **Wenn** ich anschliessend in der Anlassart die Anzahl Kuchenbuffet auf 3 erhöhe oder die Dauer der Einsatzart ändere
    - **Dann** bleiben die 3 Einsätze dieses Anlasses unverändert
- [ ] **Szenario 10:** Anzahl Schichten nachträglich erhöhen
    - **Gegeben** der Anlass «Jun-D-Turnier» hat 2 Schichten mit je 3 Einsätzen
    - **Wenn** ich die Anzahl Schichten auf 3 erhöhe und die Zeiten der neuen Schicht erfasse
    - **Dann** werden für die neue Schicht 3 zusätzliche Einsätze aus der **damals kopierten** Zusammenstellung generiert; die bestehenden Schichten und ihre Anmeldungen bleiben unverändert
- [ ] **Szenario 11:** Anzahl Schichten reduzieren, Schicht ohne Anmeldungen
    - **Gegeben** die letzte Schicht eines Anlasses hat keine angemeldeten Helfer
    - **Wenn** ich die Anzahl Schichten reduziere
    - **Dann** werden die Schicht und ihre Einsätze entfernt
- [ ] **Szenario 12:** Anzahl Schichten reduzieren, Schicht mit Anmeldungen
    - **Gegeben** in der letzten Schicht sind bereits Helfer angemeldet
    - **Wenn** ich die Anzahl Schichten reduzieren will
    - **Dann** werde ich gewarnt («In dieser Schicht sind n Helfer angemeldet») und muss ausdrücklich bestätigen; die betroffenen Helfer erscheinen in einer Liste zum Informieren
- [ ] **Szenario 13:** Einzelnen Einsatz hinzufügen
    - **Gegeben** der Anlass «Heimspiel NLB» ist erfasst und ich brauche zusätzlich einen Garderobendienst
    - **Wenn** ich dem Anlass in Schicht 1 einen Einsatz der Einsatzart «Garderobendienst» hinzufüge
    - **Dann** ist der Einsatz Teil des Anlasses, ohne dass die Anlassart geändert wird
- [ ] **Szenario 14:** Einzelnen Einsatz entfernen
    - **Gegeben** ein Einsatz eines Anlasses hat keinen angemeldeten Helfer
    - **Wenn** ich ihn entferne
    - **Dann** ist er nicht mehr Teil des Anlasses; ist ein Helfer angemeldet, muss ich das Entfernen ausdrücklich bestätigen
- [ ] **Szenario 15:** Zeiten eines Einsatzes übersteuern
    - **Gegeben** der Einsatz «Spielsekretär» beginnt gemäss Startoffset um 17:30
    - **Wenn** ich für diesen einen Einsatz 17:00 als Startzeit erfasse
    - **Dann** gilt für diesen Einsatz 17:00; die Einsatzart und die übrigen Einsätze bleiben unverändert
- [ ] **Szenario 16:** Anlass in der Vergangenheit
    - **Gegeben** ich erfasse einen Anlass
    - **Wenn** das Datum in der Vergangenheit liegt
    - **Dann** werde ich gewarnt, kann aber speichern (Nacherfassung); eine Anmeldung ist für diesen Anlass nicht mehr möglich
- [ ] **Szenario 17:** Anlass absagen
    - **Gegeben** der Anlass «Heimspiel NLB» vom 14.03.2027 findet nicht statt
    - **Wenn** ich ihn auf Status «inaktiv» setze
    - **Dann** wird er in der Anlassliste als abgesagt angezeigt, es sind keine Anmeldungen mehr möglich und die bereits angemeldeten Helfer erscheinen in einer Liste zum Informieren
- [ ] **Szenario 18:** Anlass löschen
    - **Gegeben** der Anlass «Testanlass» hat keine angemeldeten Helfer
    - **Wenn** ich ihn lösche
    - **Dann** werden der Anlass, seine Schichten und seine Einsätze entfernt; mit angemeldeten Helfern wird das Löschen abgelehnt und auf das Absagen verwiesen
- [ ] **Szenario 19:** Keine Berechtigung
    - **Gegeben** ich bin als Coach, Spielerin oder Helfer angemeldet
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
| Status          | Enum        | ✅      | aktiv / inaktiv (abgesagt); Standard: aktiv                             | aktiv                    |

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
| Beschreibung   | URL         | ❌      | Kopie aus der Einsatzart                                                      | https://…       |
| Mindestalter   | Zahl        | ❌      | Kopie aus der Einsatzart                                                      | 16              |
| Gruppe         | Verknüpfung | ❌      | Kopie aus der Einsatzart (harter Block bei der Anmeldung)                     | Spielsekretärin |
| Helfer         | Verknüpfung | ❌      | natürliche Person; leer = offener Einsatz (siehe [Anmeldung](Fuer_Einsatz_anmelden.md)) | Peter Muster |
| Gutschrift     | Verknüpfung | ❌      | Teammitglied, dem der Einsatz angerechnet wird                                | Anna Muster     |
| Vertretung     | Text        | ❌      | Pflicht, wenn der Helfer das Mindestalter nicht erfüllt                       | Peter Muster sen. |
| Bemerkung      | Text        | ❌      | Freitext                                                                      | –               |

## 🛠️ Technische Hinweise

- Klassen `HelperEvent` (`id`, `label`, `eventTypeId`, `date`, `startTime`, `endTime`, `shiftCount`, `seasonId`, `location`, `remark`, `status`), `HelperShift` (`id`, `eventId`, `number`, `startTime`, `endTime`) und `HelperAssignment` (siehe Tabelle oben).
- **Namenskollision beachten:** `../../models/teamplan.md` kennt bereits einen «Anlass» (Spiel/Training eines Teams). Deshalb Präfix `Helper…` für die Klassen dieses Epics; der Teamplan-Anlass bleibt `Event`/`Training`.
- Das Generieren der Einsätze ist eine **Transaktion**: Anlass, Schichten und alle Einsätze werden gemeinsam gespeichert oder gar nicht.
- Der Snapshot (Bezeichnung, Zeiten, Mindestalter, Gruppe) wird beim Generieren in den Einsatz **kopiert**; die `assignmentTypeId` bleibt nur als Herkunftsnachweis erhalten.
- Zeiten in UTC speichern und in `Europe/Zurich` anzeigen (gleiche Vorgabe wie in [Trainings_erstellen](../2_doing/Trainings_erstellen.md)).
- Ein negativer Startoffset kann einen Einsatz **vor** den Anlassbeginn legen (Aufbau); das ist zulässig und wird nicht gegen die Anlasszeiten geprüft.
- API (Vorschlag): `POST /helper/events` (generiert Schichten und Einsätze), `PATCH /helper/events/{id}`, `POST /helper/events/{id}/assignments`, `DELETE /helper/assignments/{id}`, `POST /helper/events/{id}/cancel`.
- Die Saison wird aus dem Datum abgeleitet; liegt das Datum in keiner Saison, wird der Anlass mit einer Warnung ohne Saison gespeichert (er zählt dann nicht an die Pflichteinsätze).

## 🚫 Nicht im Umfang (Out of Scope)

- Serienanlässe (z. B. alle Heimspiele einer Saison auf einmal erfassen)
- Automatisches Erzeugen von Helferanlässen aus dem Verbandsspielplan (siehe [Matches_aus_Verbandsspielplan_importieren](Matches_aus_Verbandsspielplan_importieren.md))
- Zuteilung von Helfern durch die Koordinatorin
- Anmeldefrist pro Anlass

## ❓ Offene Fragen

- Soll sich ein Helferanlass mit einem Spiel aus `../../models/teamplan.md` verknüpfen lassen (gleicher Termin, gleiche Halle), damit die Konfliktprüfung in [Helfereinsätze ausschreiben](Helfereinsaetze_ausschreiben.md) genauer wird?
- Dürfen sich Schichten überschneiden (z. B. eine lange Schicht «Spielsekretär» über zwei kurze Buffetschichten)?
- Braucht es pro Anlass eine Anmeldefrist, nach der keine Anmeldung mehr möglich ist?
