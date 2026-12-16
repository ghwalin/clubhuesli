---
name: 📘 Einsatzarten definieren
about: Vorlagen für die einzelnen Helferaufgaben mit Zeiten und Voraussetzungen pflegen
title: "[Story] Einsatzarten definieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (Sprint 4):** In Arbeit. Umgesetzt und getestet sind das Erfassen, Ändern, Deaktivieren und Löschen der Einsatzarten mit Gruppen (ODER), Mindestalter, Beschreibung und Info-URL (Backend `HelperAssignmentTypeController`, Oberfläche `#/helper/assignment-types`; Tests `tests/behat/features/einsatzarten.feature`, `tests/behat/ui/einsatzarten.feature`, `tests/unit/HelperAssignmentTypeTest.php`). Die Szenarien 7, 7a, 7b, 9 und 11 prüfen die Voraussetzungen bei der Anmeldung und folgen mit [Für einen Einsatz anmelden](Fuer_Einsatz_anmelden.md); die Szenarien 1 bis 17 sonst sind erledigt.

## 📖 User Story

**Als** Helferkoordinatorin
**möchte ich** die Arten von Helfereinsätzen mit Zeiten und Voraussetzungen als Vorlage erfassen,
**damit** ich sie beim Planen eines Anlasses nur noch auswählen muss und die Anforderungen (Mindestalter, Gruppe) überall gleich gelten.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Grundlage: `../../models/helpers.md` (Einsatzart: Bezeichnung, Startoffset, Dauer, Beschreibung, Voraussetzung)
- Eine **Einsatzart** ist die Vorlage einer einzelnen Aufgabe («Spielsekretär», «Kuchenbuffet», «Schiedsrichterbetreuung»). Sie beschreibt, **wann** die Aufgabe relativ zum Schichtbeginn startet, **wie lange** sie dauert und **wer** sie übernehmen darf.
- Die Zusammenstellung mehrerer Einsatzarten zu einem Anlass ist Thema von [Anlassarten definieren](Anlassarten_definieren.md).
- Entscheid: Eine Einsatzart kann **mehrere Gruppen** als Voraussetzung haben; es genügt die Zugehörigkeit zu **mindestens einer** davon (ODER). Ohne Gruppe darf jede Person den Einsatz übernehmen.
- Entscheid: Das **Mindestalter** ist nur eine **Warnung**, kein Block. Fehlt das Geburtsdatum, wird die Person wie «zu jung» behandelt.
- Verwandte Stories: [Gruppen verwalten](../2_doing/Gruppen_verwalten.md) (die Voraussetzung ist eine Gruppe), [Natürliche Personen verwalten](../2_doing/Natürliche_Personen_verwalten.md) (Geburtsdatum für das Mindestalter)

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Einsatzart erfassen
    - **Gegeben** ich bin als Helferkoordinatorin angemeldet
    - **Wenn** ich eine Einsatzart «Kuchenbuffet» mit Startoffset −60 Minuten und Dauer 3.5 Stunden erfasse und speichere
    - **Dann** ist die Einsatzart gespeichert und steht beim Zusammenstellen einer Anlassart zur Auswahl
- [x] **Szenario 2:** Pflichtfelder fehlen
    - **Gegeben** ich erfasse eine neue Einsatzart
    - **Wenn** ich ohne Bezeichnung, Startoffset oder Dauer speichere
    - **Dann** wird nicht gespeichert und die fehlenden Felder werden markiert
- [x] **Szenario 3:** Bezeichnung ist eindeutig
    - **Gegeben** die Einsatzart «Spielsekretär» existiert
    - **Wenn** ich eine zweite Einsatzart mit derselben Bezeichnung erfasse
    - **Dann** wird sie mit der Meldung «Eine Einsatzart mit dieser Bezeichnung existiert bereits» abgelehnt
- [x] **Szenario 4:** Startoffset vor dem Schichtbeginn
    - **Gegeben** ich erfasse die Einsatzart «Aufbau»
    - **Wenn** ich den Startoffset −90 Minuten setze
    - **Dann** wird gespeichert; der Einsatz beginnt 90 Minuten **vor** dem Beginn der Schicht
- [x] **Szenario 5:** Startoffset nach dem Schichtbeginn
    - **Gegeben** ich erfasse die Einsatzart «Aufräumen»
    - **Wenn** ich den Startoffset +120 Minuten setze
    - **Dann** wird gespeichert; der Einsatz beginnt 120 Minuten **nach** dem Beginn der Schicht
- [x] **Szenario 6:** Ungültige Dauer
    - **Gegeben** ich erfasse eine Einsatzart
    - **Wenn** ich als Dauer 0 oder einen negativen Wert eingebe
    - **Dann** wird mit der Meldung «Die Dauer muss grösser als 0 sein» abgelehnt
- [ ] **Szenario 7:** Mindestalter erfassen
    - **Gegeben** die Einsatzart «Spielsekretär» verlangt erwachsene Helfer
    - **Wenn** ich ein Mindestalter von 16 Jahren erfasse
    - **Dann** wird das Mindestalter bei jeder Anmeldung für einen Einsatz dieser Art geprüft; wer es nicht erfüllt, erhält nur eine **Warnung** (siehe [Für einen Einsatz anmelden](Fuer_Einsatz_anmelden.md))
- [ ] **Szenario 7a:** Warntext bei zu geringem Alter
    - **Gegeben** die Einsatzart verlangt ein Mindestalter von 16 Jahren
    - **Wenn** eine jüngere Person sich anmeldet
    - **Dann** erscheint «Für diesen Einsatz musst du mindestens 16 Jahre alt sein. Akzeptiere nur, wenn ein Freund oder Familienmitglied den Einsatz für dich übernimmt»; die Anmeldung bleibt nach Bestätigung möglich
- [ ] **Szenario 7b:** Geburtsdatum fehlt
    - **Gegeben** die Einsatzart hat ein Mindestalter und bei der Person ist kein Geburtsdatum erfasst
    - **Wenn** sie sich anmeldet
    - **Dann** wird sie wie «zu jung» behandelt und erhält die Warnung (mit Hinweis, dass das Geburtsdatum fehlt)
- [x] **Szenario 8:** Ohne Mindestalter
    - **Gegeben** ich erfasse die Einsatzart «Kuchenbuffet»
    - **Wenn** ich das Mindestalter leer lasse
    - **Dann** wird gespeichert und bei der Anmeldung wird kein Alter geprüft
- [ ] **Szenario 9:** Gruppe als Voraussetzung erfassen
    - **Gegeben** die Gruppen «Spielsekretärin» und «Funktionärin» existieren und sind aktiv
    - **Wenn** ich beide bei der Einsatzart «Spielsekretär» als Voraussetzung setze
    - **Dann** können sich nur Mitglieder von mindestens einer dieser Gruppen für Einsätze dieser Art anmelden (ODER-Verknüpfung, harter Block, Reglement); ohne Gruppe darf sich jede Person anmelden
- [x] **Szenario 10:** Nur aktive Gruppen als Voraussetzung
    - **Gegeben** die Gruppe «Materialwart» hat den Status «inaktiv»
    - **Wenn** ich eine Voraussetzung setzen will
    - **Dann** wird diese Gruppe nicht zur Auswahl angeboten
- [ ] **Szenario 11:** Transitive Gruppenzugehörigkeit zählt
    - **Gegeben** die Einsatzart «Spielsekretär» verlangt die Gruppe «Funktionärin» und Anna Muster ist Mitglied der Untergruppe «Spielsekretärin»
    - **Wenn** sie sich für einen Einsatz dieser Art anmeldet
    - **Dann** ist die Voraussetzung erfüllt, weil die Zugehörigkeit zur Obergruppe transitiv gilt (Grundregel 4 aus [Gruppen verwalten](../2_doing/Gruppen_verwalten.md))
- [x] **Szenario 12:** Beschreibung als Freitext und URL erfassen
    - **Gegeben** es gibt eine Anleitung für den Spielsekretär im Intranet
    - **Wenn** ich einen Beschreibungstext (max. 500 Zeichen, reiner Text mit Zeilenumbrüchen) und die URL bei der Einsatzart erfasse
    - **Dann** wird der Text bei Anmeldung und Ausschreibung angezeigt und die URL als Link «Mehr Infos»; beide Felder sind freiwillig
- [x] **Szenario 12a:** Beschreibung zu lang
    - **Gegeben** ich erfasse einen Beschreibungstext
    - **Wenn** er mehr als 500 Zeichen hat
    - **Dann** wird mit der Meldung «Die Beschreibung darf höchstens 500 Zeichen lang sein» abgelehnt
- [x] **Szenario 13:** Ungültige URL
    - **Gegeben** ich erfasse eine Beschreibung
    - **Wenn** der Wert keine gültige URL ist
    - **Dann** wird mit der Meldung «Bitte eine gültige URL angeben» abgelehnt
- [x] **Szenario 14:** Einsatzart bearbeiten
    - **Gegeben** die Einsatzart «Kuchenbuffet» ist in Anlassarten verwendet und es existieren Anlässe damit
    - **Wenn** ich die Dauer von 3.5 auf 4 Stunden ändere
    - **Dann** gilt die Änderung nur für **künftig** generierte Einsätze; bereits erfasste Anlässe bleiben unverändert (Grundregel 2)
- [x] **Szenario 15:** Einsatzart deaktivieren statt löschen
    - **Gegeben** die Einsatzart «Festwirtschaft» wird nicht mehr gebraucht und ist in einer Anlassart verwendet
    - **Wenn** ich sie deaktiviere
    - **Dann** wird sie in neuen Anlassarten nicht mehr angeboten, bestehende Anlassarten und Anlässe bleiben erhalten
- [x] **Szenario 16:** Einsatzart löschen
    - **Gegeben** die Einsatzart «Testart» ist in keiner Anlassart und in keinem Anlass verwendet
    - **Wenn** ich sie lösche
    - **Dann** wird sie entfernt; andernfalls wird das Löschen mit der Meldung «Die Einsatzart ist in Verwendung und kann nur deaktiviert werden» abgelehnt
- [x] **Szenario 17:** Keine Berechtigung
    - **Gegeben** ich bin als Benutzer ohne die Rolle Helferkoordinatorin oder Admin angemeldet (z. B. Coach, Geschäftsstelle, Spielerin)
    - **Wenn** ich Einsatzarten erfassen oder ändern will
    - **Dann** wird die Funktion nicht angeboten bzw. die Anfrage mit «Keine Berechtigung» abgewiesen

## 🗂️ Datenanforderungen / Attribute

| Attribut      | Typ          | Pflicht | Validierung / Regeln                                                    | Beispiel                  |
|---------------|--------------|---------|-------------------------------------------------------------------------|---------------------------|
| ID            | UUIDv7       | ✅      | vom System vergeben                                                     | –                         |
| Bezeichnung   | Text         | ✅      | eindeutig, max. 100 Zeichen                                             | Spielsekretär             |
| Startoffset   | Zahl (Min.)  | ✅      | ganze Zahl, negativ = vor Schichtbeginn, 0 = mit Schichtbeginn          | −60                       |
| Dauer         | Dezimalzahl  | ✅      | Stunden, > 0, eine Dezimalstelle                                        | 3.5                       |
| Beschreibung  | Text         | ❌      | reiner Text, max. 500 Zeichen                                           | Verkauf von Kuchen        |
| Info-URL      | URL          | ❌      | gültige URL, max. 255 Zeichen                                           | https://intranet/spielsek |
| Mindestalter  | Zahl (Jahre) | ❌      | ganze Zahl 6–99; leer = keine Prüfung; nur Warnung                      | 16                        |
| Gruppen       | Liste        | ❌      | nur aktive Gruppen; mind. eine muss erfüllt sein (ODER); transitive Zugehörigkeit gilt; harter Block | Spielsekretärin, Funktionärin |
| Status        | Enum         | ✅      | aktiv / inaktiv; Standard: aktiv                                        | aktiv                     |

## 🛠️ Technische Hinweise

- Klasse `HelperAssignmentType` (`id`, `label`, `startOffsetMinutes`, `durationHours`, `description`, `infoUrl`, `minimumAge`, `requiredGroupIds`, `status`). Das Präfix `Helper` vermeidet die Namenskollision mit `Event` aus `../../models/teamplan.md`.
- Validierung von Bezeichnung, Dauer, Mindestalter und URL in den Settern (Vorgabe aus `../../Clubadmin.md`), zusätzlich im Frontend.
- Der `startOffsetMinutes` rechnet gegen die **Startzeit der Schicht**, nicht gegen die Anspielzeit. `../../models/helpers.md` ist entsprechend nachzuführen.
- API: `GET/POST /helper/assignment-types`, `PUT/DELETE /helper/assignment-types/{id}` (wie die übrigen Endpunkte mit `PUT`).
- Die Prüfung der Gruppenvoraussetzung erfolgt gegen die **abgeleitete** (transitive) Gruppenzugehörigkeit der aktuellen Saison, nicht nur gegen die direkte Mitgliedschaft.

## 🚫 Nicht im Umfang (Out of Scope)

- Zusammenstellung der Einsatzarten zu einer Anlassart (eigene Story)
- Maximalalter oder weitere Voraussetzungen (z. B. Ausbildung, J+S-Nummer)
- UND-Verknüpfung mehrerer Gruppen (es gilt ODER)
- Formatierter Text (Rich-Text) in der Beschreibung

## ❓ Offene Fragen

Keine.
