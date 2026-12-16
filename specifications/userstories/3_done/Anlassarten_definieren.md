---
name: 📘 Anlassarten definieren
about: Arten von Helfereinsätzen als Vorlage erfassen; zu jeder Art gehören mehrere Einsätze
title: "[Story] Anlassarten definieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (Sprint 4):** Umgesetzt und getestet (Backend `HelperEventTypeController`, Oberfläche `#/helper/event-types`; Tests `tests/behat/features/anlassarten.feature`, `tests/behat/ui/anlassarten.feature`, `tests/unit/HelperEventTypeTest.php`). Szenario 9 (bestehende Anlässe bleiben unverändert) ist hier durch das Kopieren der Vorlage vorbereitet und wird mit dem Erfassen von Anlässen geprüft.

## 📖 User Story

**Als** Helferkoordinatorin
**möchte ich** Arten von Anlässen definieren und zu jeder Art festlegen, welche Einsätze in welcher Anzahl dazugehören,
**damit** ich beim Erfassen eines Anlasses nur noch die Art wählen muss und alle nötigen Einsätze automatisch entstehen.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](../2_doing/Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Grundlage: `../../models/helpers.md` (Anlassart: Bezeichnung, Einsätze mit Einsatzart und Anzahl)
- Eine **Anlassart** ist die Vorlage eines ganzen Anlasses: «Heimspiel NLB» braucht z. B. 1× Spielsekretär, 2× Kuchenbuffet und 1× Garderobendienst. Die einzelnen Aufgaben stammen aus [Einsatzarten definieren](Einsatzarten_definieren.md).
- Die Vorlage wird beim Erfassen eines Anlasses **kopiert** (siehe [Anlass erfassen und Einsätze generieren](../2_doing/Anlass_erfassen_und_Einsaetze_generieren.md)).
- Entscheid: Anlassarten sind **eigenständige Vorlagen** und werden nicht voneinander abgeleitet. Eine neue Art entsteht bei Bedarf durch **Duplizieren** einer bestehenden.
- Entscheid: Die **Anzahl** einer Position ist die Sollbesetzung; es gibt keine separate Mindestbesetzung. Soll ein Platz nicht zwingend besetzt werden, passt die Koordinatorin die Anzahl beim Anlass an (die Vorlage wird kopiert).

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Anlassart erfassen
    - **Gegeben** ich bin als Helferkoordinatorin angemeldet und die Einsatzarten «Spielsekretär» und «Kuchenbuffet» existieren
    - **Wenn** ich eine Anlassart «Heimspiel NLB» erfasse und ihr 1× «Spielsekretär» und 2× «Kuchenbuffet» zuordne
    - **Dann** ist die Anlassart mit drei Einsätzen gespeichert und steht beim Erfassen eines Anlasses zur Auswahl
- [x] **Szenario 2:** Bezeichnung ist eindeutig
    - **Gegeben** die Anlassart «Heimspiel NLB» existiert
    - **Wenn** ich eine zweite mit derselben Bezeichnung erfasse
    - **Dann** wird sie mit der Meldung «Eine Anlassart mit dieser Bezeichnung existiert bereits» abgelehnt
- [x] **Szenario 3:** Anzahl pro Einsatzart
    - **Gegeben** ich stelle die Anlassart «Heimturnier» zusammen
    - **Wenn** ich der Einsatzart «Kuchenbuffet» die Anzahl 4 gebe
    - **Dann** werden daraus beim Erfassen eines Anlasses 4 einzelne Einsätze generiert
- [x] **Szenario 4:** Ungültige Anzahl
    - **Gegeben** ich ordne einer Anlassart eine Einsatzart zu
    - **Wenn** ich als Anzahl 0 oder einen negativen Wert eingebe
    - **Dann** wird mit der Meldung «Die Anzahl muss mindestens 1 sein» abgelehnt
- [x] **Szenario 5:** Einsatzart nur einmal pro Anlassart
    - **Gegeben** die Anlassart «Heimspiel NLB» enthält bereits «Kuchenbuffet» mit Anzahl 2
    - **Wenn** ich «Kuchenbuffet» ein zweites Mal zuordne
    - **Dann** wird die Zuordnung abgelehnt und ich werde auf das Ändern der Anzahl hingewiesen
- [x] **Szenario 6:** Nur aktive Einsatzarten
    - **Gegeben** die Einsatzart «Festwirtschaft» ist inaktiv
    - **Wenn** ich eine Anlassart zusammenstelle
    - **Dann** wird sie nicht zur Auswahl angeboten; in bestehenden Anlassarten bleibt sie erhalten
- [x] **Szenario 7:** Einsatz aus einer Anlassart entfernen
    - **Gegeben** die Anlassart «Heimspiel NLB» enthält «Garderobendienst»
    - **Wenn** ich diesen Einsatz entferne und speichere
    - **Dann** enthält die Anlassart ihn nicht mehr; bereits erfasste Anlässe behalten ihre Einsätze (Grundregel 2)
- [x] **Szenario 8:** Anlassart ohne Einsätze
    - **Gegeben** ich erfasse eine neue Anlassart
    - **Wenn** ich sie ohne eine einzige Einsatzart speichern will
    - **Dann** wird mit der Meldung «Eine Anlassart braucht mindestens einen Einsatz» abgelehnt
- [x] **Szenario 9:** Anlassart bearbeiten wirkt nicht zurück
    - **Gegeben** die Anlassart «Heimspiel NLB» ist bei fünf erfassten Anlässen verwendet
    - **Wenn** ich die Anzahl «Kuchenbuffet» von 2 auf 3 erhöhe
    - **Dann** haben nur **neu** erfasste Anlässe drei Kuchenbuffet-Einsätze; die fünf bestehenden bleiben bei zwei
- [x] **Szenario 10:** Anlassart deaktivieren
    - **Gegeben** die Anlassart «Heimspiel 1. Liga» wird nicht mehr gebraucht
    - **Wenn** ich sie deaktiviere
    - **Dann** wird sie beim Erfassen neuer Anlässe nicht mehr angeboten; bestehende Anlässe bleiben unverändert
- [x] **Szenario 11:** Anlassart löschen
    - **Gegeben** die Anlassart «Testart» ist in keinem Anlass verwendet
    - **Wenn** ich sie lösche
    - **Dann** wird sie entfernt; ist sie verwendet, wird das Löschen mit der Meldung «Die Anlassart ist in Verwendung und kann nur deaktiviert werden» abgelehnt
- [x] **Szenario 12:** Übersicht der Anlassarten
    - **Gegeben** es existieren mehrere Anlassarten
    - **Wenn** ich die Liste öffne
    - **Dann** sehe ich pro Anlassart die Bezeichnung, die Anzahl Einsätze insgesamt und den Status
- [x] **Szenario 13:** Keine Berechtigung
    - **Gegeben** ich bin als Benutzer ohne die Rolle Helferkoordinatorin oder Admin angemeldet (z. B. Coach, Geschäftsstelle, Spielerin)
    - **Wenn** ich Anlassarten erfassen oder ändern will
    - **Dann** wird die Funktion nicht angeboten bzw. die Anfrage mit «Keine Berechtigung» abgewiesen
- [x] **Szenario 14:** Anlassart duplizieren
    - **Gegeben** die Anlassart «Heimspiel NLB» mit 1× «Spielsekretär» und 2× «Kuchenbuffet» existiert
    - **Wenn** ich sie dupliziere
    - **Dann** entsteht eine Kopie «Heimspiel NLB (Kopie)» mit allen Einsätzen und Anzahlen, die ich vor dem Speichern umbenennen und anpassen muss (Bezeichnung bleibt eindeutig)
- [x] **Szenario 15:** Kopie ist unabhängig vom Original
    - **Gegeben** ich habe «Heimturnier» durch Duplizieren von «Heimspiel NLB» erstellt
    - **Wenn** ich später «Heimspiel NLB» ändere
    - **Dann** bleibt «Heimturnier» unverändert (keine Verbindung nach dem Duplizieren)

## 🗂️ Datenanforderungen / Attribute

### Anlassart

| Attribut    | Typ     | Pflicht | Validierung / Regeln                     | Beispiel        |
|-------------|---------|---------|------------------------------------------|-----------------|
| ID          | UUIDv7  | ✅      | vom System vergeben                      | –               |
| Bezeichnung | Text    | ✅      | eindeutig, max. 100 Zeichen              | Heimspiel NLB   |
| Status      | Enum    | ✅      | aktiv / inaktiv; Standard: aktiv         | aktiv           |
| Einsätze    | Liste   | ✅      | mindestens ein Eintrag                   | siehe unten     |

### Einsatz einer Anlassart (Position)

| Attribut   | Typ         | Pflicht | Validierung / Regeln                                      | Beispiel      |
|------------|-------------|---------|-----------------------------------------------------------|---------------|
| Einsatzart | Verknüpfung | ✅      | nur aktive Einsatzarten; pro Anlassart höchstens einmal   | Kuchenbuffet  |
| Anzahl     | Zahl        | ✅      | ganze Zahl ≥ 1                                            | 2             |

## 🛠️ Technische Hinweise

- Klassen `HelperEventType` (`id`, `label`, `status`) und `HelperEventTypePosition` (`eventTypeId`, `assignmentTypeId`, `quantity`), eindeutig pro (`eventTypeId`, `assignmentTypeId`).
- API: `GET/POST /helper/event-types`, `PUT/DELETE /helper/event-types/{id}`, `POST /helper/event-types/{id}/duplicate`, Positionen als Teil des Objekts (vollständiges Ersetzen beim `PUT`). Das Duplizieren speichert die Kopie sofort als «… (Kopie)»; die Oberfläche öffnet sie zum Umbenennen und Anpassen.
- Das Kopieren der Positionen in konkrete Einsätze gehört in [Anlass erfassen und Einsätze generieren](../2_doing/Anlass_erfassen_und_Einsaetze_generieren.md); diese Story speichert nur die Vorlage.

## 🚫 Nicht im Umfang (Out of Scope)

- Erfassen der Einsatzarten selbst (eigene Story)
- Anlassart pro Team oder Liga unterschiedlich ausgestalten
- Reihenfolge bzw. Sortierung der Einsätze innerhalb der Anlassart
- Ableitung bzw. Vererbung einer Anlassart von einer anderen (Ersatz: Duplizieren)
- Mindestbesetzung pro Position (die Anzahl ist die Sollbesetzung)

## ❓ Offene Fragen

Keine.
