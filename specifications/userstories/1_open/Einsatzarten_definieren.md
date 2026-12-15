---
name: 📘 Einsatzarten definieren
about: Vorlagen für die einzelnen Helferaufgaben mit Zeiten und Voraussetzungen pflegen
title: "[Story] Einsatzarten definieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Offen.

## 📖 User Story

**Als** Helferkoordinatorin
**möchte ich** die Arten von Helfereinsätzen mit Zeiten und Voraussetzungen als Vorlage erfassen,
**damit** ich sie beim Planen eines Anlasses nur noch auswählen muss und die Anforderungen (Mindestalter, Gruppe) überall gleich gelten.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Grundlage: `../../models/helpers.md` (Einsatzart: Bezeichnung, Startoffset, Dauer, Beschreibung, Voraussetzung)
- Eine **Einsatzart** ist die Vorlage einer einzelnen Aufgabe («Spielsekretär», «Kuchenbuffet», «Schiedsrichterbetreuung»). Sie beschreibt, **wann** die Aufgabe relativ zum Schichtbeginn startet, **wie lange** sie dauert und **wer** sie übernehmen darf.
- Die Zusammenstellung mehrerer Einsatzarten zu einem Anlass ist Thema von [Anlassarten definieren](Anlassarten_definieren.md).
- Verwandte Stories: [Gruppen verwalten](../2_doing/Gruppen_verwalten.md) (die Voraussetzung ist eine Gruppe), [Natürliche Personen verwalten](../2_doing/Natürliche_Personen_verwalten.md) (Geburtsdatum für das Mindestalter)

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Einsatzart erfassen
    - **Gegeben** ich bin als Helferkoordinatorin angemeldet
    - **Wenn** ich eine Einsatzart «Kuchenbuffet» mit Startoffset −60 Minuten und Dauer 3.5 Stunden erfasse und speichere
    - **Dann** ist die Einsatzart gespeichert und steht beim Zusammenstellen einer Anlassart zur Auswahl
- [ ] **Szenario 2:** Pflichtfelder fehlen
    - **Gegeben** ich erfasse eine neue Einsatzart
    - **Wenn** ich ohne Bezeichnung, Startoffset oder Dauer speichere
    - **Dann** wird nicht gespeichert und die fehlenden Felder werden markiert
- [ ] **Szenario 3:** Bezeichnung ist eindeutig
    - **Gegeben** die Einsatzart «Spielsekretär» existiert
    - **Wenn** ich eine zweite Einsatzart mit derselben Bezeichnung erfasse
    - **Dann** wird sie mit der Meldung «Eine Einsatzart mit dieser Bezeichnung existiert bereits» abgelehnt
- [ ] **Szenario 4:** Startoffset vor dem Schichtbeginn
    - **Gegeben** ich erfasse die Einsatzart «Aufbau»
    - **Wenn** ich den Startoffset −90 Minuten setze
    - **Dann** wird gespeichert; der Einsatz beginnt 90 Minuten **vor** dem Beginn der Schicht
- [ ] **Szenario 5:** Startoffset nach dem Schichtbeginn
    - **Gegeben** ich erfasse die Einsatzart «Aufräumen»
    - **Wenn** ich den Startoffset +120 Minuten setze
    - **Dann** wird gespeichert; der Einsatz beginnt 120 Minuten **nach** dem Beginn der Schicht
- [ ] **Szenario 6:** Ungültige Dauer
    - **Gegeben** ich erfasse eine Einsatzart
    - **Wenn** ich als Dauer 0 oder einen negativen Wert eingebe
    - **Dann** wird mit der Meldung «Die Dauer muss grösser als 0 sein» abgelehnt
- [ ] **Szenario 7:** Mindestalter erfassen
    - **Gegeben** die Einsatzart «Spielsekretär» verlangt erwachsene Helfer
    - **Wenn** ich ein Mindestalter von 16 Jahren erfasse
    - **Dann** wird das Mindestalter bei jeder Anmeldung für einen Einsatz dieser Art geprüft (siehe [Für einen Einsatz anmelden](Fuer_Einsatz_anmelden.md))
- [ ] **Szenario 8:** Ohne Mindestalter
    - **Gegeben** ich erfasse die Einsatzart «Kuchenbuffet»
    - **Wenn** ich das Mindestalter leer lasse
    - **Dann** wird gespeichert und bei der Anmeldung wird kein Alter geprüft
- [ ] **Szenario 9:** Gruppe als Voraussetzung erfassen
    - **Gegeben** die Gruppe «Spielsekretärin» existiert und ist aktiv
    - **Wenn** ich sie bei der Einsatzart «Spielsekretär» als Voraussetzung setze
    - **Dann** können sich nur Mitglieder dieser Gruppe für Einsätze dieser Art anmelden (harter Block, Reglement)
- [ ] **Szenario 10:** Nur aktive Gruppen als Voraussetzung
    - **Gegeben** die Gruppe «Materialwart» hat den Status «inaktiv»
    - **Wenn** ich eine Voraussetzung setzen will
    - **Dann** wird diese Gruppe nicht zur Auswahl angeboten
- [ ] **Szenario 11:** Transitive Gruppenzugehörigkeit zählt
    - **Gegeben** die Einsatzart «Spielsekretär» verlangt die Gruppe «Funktionärin» und Anna Muster ist Mitglied der Untergruppe «Spielsekretärin»
    - **Wenn** sie sich für einen Einsatz dieser Art anmeldet
    - **Dann** ist die Voraussetzung erfüllt, weil die Zugehörigkeit zur Obergruppe transitiv gilt (Grundregel 4 aus [Gruppen verwalten](../2_doing/Gruppen_verwalten.md))
- [ ] **Szenario 12:** Beschreibung als URL erfassen
    - **Gegeben** es gibt eine Anleitung für den Spielsekretär im Intranet
    - **Wenn** ich die URL bei der Einsatzart erfasse
    - **Dann** wird sie dem Helfer beim Einsatz als Link angezeigt
- [ ] **Szenario 13:** Ungültige URL
    - **Gegeben** ich erfasse eine Beschreibung
    - **Wenn** der Wert keine gültige URL ist
    - **Dann** wird mit der Meldung «Bitte eine gültige URL angeben» abgelehnt
- [ ] **Szenario 14:** Einsatzart bearbeiten
    - **Gegeben** die Einsatzart «Kuchenbuffet» ist in Anlassarten verwendet und es existieren Anlässe damit
    - **Wenn** ich die Dauer von 3.5 auf 4 Stunden ändere
    - **Dann** gilt die Änderung nur für **künftig** generierte Einsätze; bereits erfasste Anlässe bleiben unverändert (Grundregel 2)
- [ ] **Szenario 15:** Einsatzart deaktivieren statt löschen
    - **Gegeben** die Einsatzart «Festwirtschaft» wird nicht mehr gebraucht und ist in einer Anlassart verwendet
    - **Wenn** ich sie deaktiviere
    - **Dann** wird sie in neuen Anlassarten nicht mehr angeboten, bestehende Anlassarten und Anlässe bleiben erhalten
- [ ] **Szenario 16:** Einsatzart löschen
    - **Gegeben** die Einsatzart «Testart» ist in keiner Anlassart und in keinem Anlass verwendet
    - **Wenn** ich sie lösche
    - **Dann** wird sie entfernt; andernfalls wird das Löschen mit der Meldung «Die Einsatzart ist in Verwendung und kann nur deaktiviert werden» abgelehnt
- [ ] **Szenario 17:** Keine Berechtigung
    - **Gegeben** ich bin als Coach, Spielerin oder Helfer angemeldet
    - **Wenn** ich Einsatzarten erfassen oder ändern will
    - **Dann** wird die Funktion nicht angeboten bzw. die Anfrage mit «Keine Berechtigung» abgewiesen

## 🗂️ Datenanforderungen / Attribute

| Attribut      | Typ          | Pflicht | Validierung / Regeln                                                    | Beispiel                  |
|---------------|--------------|---------|-------------------------------------------------------------------------|---------------------------|
| ID            | UUIDv7       | ✅      | vom System vergeben                                                     | –                         |
| Bezeichnung   | Text         | ✅      | eindeutig, max. 100 Zeichen                                             | Spielsekretär             |
| Startoffset   | Zahl (Min.)  | ✅      | ganze Zahl, negativ = vor Schichtbeginn, 0 = mit Schichtbeginn          | −60                       |
| Dauer         | Dezimalzahl  | ✅      | Stunden, > 0, eine Dezimalstelle                                        | 3.5                       |
| Beschreibung  | URL          | ❌      | gültige URL, max. 255 Zeichen                                           | https://intranet/spielsek |
| Mindestalter  | Zahl (Jahre) | ❌      | ganze Zahl 6–99; leer = keine Prüfung                                   | 16                        |
| Gruppe        | Verknüpfung  | ❌      | nur aktive Gruppen; transitive Zugehörigkeit gilt; harter Block         | Spielsekretärin           |
| Status        | Enum         | ✅      | aktiv / inaktiv; Standard: aktiv                                        | aktiv                     |

## 🛠️ Technische Hinweise

- Klasse `HelperAssignmentType` (`id`, `label`, `startOffsetMinutes`, `durationHours`, `descriptionUrl`, `minimumAge`, `requiredGroupId`, `status`). Das Präfix `Helper` vermeidet die Namenskollision mit `Event` aus `../../models/teamplan.md`.
- Validierung von Bezeichnung, Dauer, Mindestalter und URL in den Settern (Vorgabe aus `../../Clubadmin.md`), zusätzlich im Frontend.
- Der `startOffsetMinutes` rechnet gegen die **Startzeit der Schicht**, nicht gegen die Anspielzeit. `../../models/helpers.md` ist entsprechend nachzuführen.
- API (Vorschlag): `GET/POST /helper/assignment-types`, `PATCH/DELETE /helper/assignment-types/{id}`.
- Die Prüfung der Gruppenvoraussetzung erfolgt gegen die **abgeleitete** (transitive) Gruppenzugehörigkeit der aktuellen Saison, nicht nur gegen die direkte Mitgliedschaft.

## 🚫 Nicht im Umfang (Out of Scope)

- Zusammenstellung der Einsatzarten zu einer Anlassart (eigene Story)
- Maximalalter oder weitere Voraussetzungen (z. B. Ausbildung, J+S-Nummer)
- Mehrere Gruppen als Voraussetzung (UND/ODER-Verknüpfung)

## ❓ Offene Fragen

- Braucht eine Einsatzart mehr als **eine** Gruppe als Voraussetzung?
- Soll die Beschreibung alternativ als Freitext erfasst werden können (nicht nur als URL)?
