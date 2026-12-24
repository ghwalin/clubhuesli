---
name: Saisonwechsel durchführen
about: Zuordnungen der alten Saison prüfen und je Person in die neue Saison übernehmen oder den Austritt erfassen
title: "[Story] Saisonwechsel_durchfuehren"
labels: ["user-story", "needs-refinement"]
assignees: []
---
## 📖 User Story

**Als** Geschäftsstelle
**möchte ich** beim Saisonwechsel auf einer eigenen Seite sehen, wer für die neue Saison noch nicht zugeordnet ist, und je Eintrag die Gruppe übernehmen, in eine andere Gruppe wechseln oder den Austritt erfassen,
**damit** niemand vergessen geht und die Mitgliedschaften der neuen Saison vollständig sind.

> **Status:** Umgesetzt (24.12.2026), Tests in `tests/behat/features/saisonwechsel.feature` und `tests/behat/ui/saisonwechsel.feature`. Code-Review, Sichtprüfung und Abnahme offen. Keine Datenbankänderung.

## 🧭 Kontext & Hintergrund

Mitgliedschaften gelten immer für eine Saison. Heute muss die Geschäftsstelle jede Person einzeln öffnen und für die neue Saison neu zuordnen.

Die Seite «Saisonwechsel» zeigt eine Liste mit **einer Zeile pro Zuordnung** (Person, Gruppe und Rolle) der alten Saison, für die alle drei Bedingungen gelten:

- a) Die Person ist der Gruppe in der **alten Saison** zugeordnet.
- b) Bei dieser Zuordnung ist **kein Austritt** erfasst.
- c) Die Person ist derselben Gruppe mit derselben Rolle in der **neuen Saison** noch nicht zugeordnet.

Jede bearbeitete Zeile verschwindet aus der Liste. Ist die Liste leer, ist der Saisonwechsel abgeschlossen.

Bisher galt: Ein Austritt auf Ende Saison erfolgt durch Nicht-Zuordnung in der Folgesaison. Mit dieser Story wird er ausdrücklich erfasst, damit offene und entschiedene Fälle unterscheidbar sind.

- Epic: Gruppenzuordnungen verwalten
- Verwandte Stories:
  - [Story] [Saisons verwalten](Saisons_verwalten.md)
  - [Story] [Austritt aus einer Gruppe erfassen](Austritt_aus_Gruppe_erfassen.md)
  - [Story] [Person einer Gruppe zuordnen](Person_einer_Gruppe_zuordnen.md)

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Seite öffnen
    - **Gegeben** ich bin als Geschäftsstelle oder Admin angemeldet und es gibt eine aktuelle und eine folgende Saison,
    - **Wenn** ich die Seite «Saisonwechsel» öffne,
    - **Dann** ist die aktuelle Saison als alte und die folgende als neue Saison vorgewählt,
    - **Und** ich sehe pro Zeile Person, Gruppe, Rolle, Funktion und Rückennummer.

- [ ] **Szenario 2:** Wer in der Liste steht
    - **Gegeben** Anna, Lea und Mia sind in der alten Saison im Team «NLB», Lea hat einen Austritt erfasst und Mia ist in der neuen Saison schon in «NLB»,
    - **Wenn** ich die Seite öffne,
    - **Dann** sehe ich nur Anna.

- [ ] **Szenario 3:** Andere Gruppe in der neuen Saison
    - **Gegeben** Anna war in «Juniorinnen» und ist in der neuen Saison nur in «NLB»,
    - **Wenn** ich die Seite öffne,
    - **Dann** steht Anna mit «Juniorinnen» weiterhin in der Liste.

- [ ] **Szenario 4:** Gruppe für die neue Saison zuweisen
    - **Gegeben** Anna steht mit «NLB» in der Liste,
    - **Wenn** ich auf «Übernehmen» klicke,
    - **Dann** wird sie «NLB» in der neuen Saison mit derselben Rolle, Funktion und Rückennummer zugeordnet, ohne Ein- und Austrittsdatum,
    - **Und** die Zeile verschwindet.

- [ ] **Szenario 5:** Austritt per Ende der alten Saison
    - **Gegeben** Anna steht mit «NLB» in der Liste,
    - **Wenn** ich auf «Austritt» klicke und bestätige,
    - **Dann** erhält die Zuordnung der alten Saison das Enddatum dieser Saison als Austrittsdatum,
    - **Und** die Zeile verschwindet, die Historie bleibt erhalten,
    - **Und** ihre Zuordnungen zu anderen Gruppen bleiben unverändert.

- [ ] **Szenario 6:** In eine andere Gruppe wechseln
    - **Gegeben** Anna steht mit «Juniorinnen» in der Liste,
    - **Wenn** ich auf «Wechseln» klicke, die aktive Gruppe «NLB» wähle und bestätige (Rolle und Rückennummer sind vorgeschlagen und änderbar),
    - **Dann** wird sie «NLB» in der neuen Saison zugeordnet,
    - **Und** die Zuordnung zu «Juniorinnen» erhält das Enddatum der alten Saison als Austrittsdatum,
    - **Und** die Zeile verschwindet.

- [ ] **Szenario 7:** Wechsel nicht möglich
    - **Gegeben** Anna ist in der neuen Saison schon mit derselben Rolle in «NLB»,
    - **Wenn** ich bei «Juniorinnen» auf «Wechseln» klicke und «NLB» wähle,
    - **Dann** wird nichts gespeichert und ich sehe eine verständliche Meldung.

- [ ] **Szenario 8:** Zwei Rollen in derselben Gruppe
    - **Gegeben** Anna ist in der alten Saison Spielerin und Coach in «NLB»,
    - **Wenn** ich nur die Zeile «Spielerin» übernehme,
    - **Dann** bleibt die Zeile «Coach» in der Liste.

- [ ] **Szenario 9:** Inaktive Gruppe
    - **Gegeben** Anna steht mit einer inaktiven Gruppe in der Liste,
    - **Wenn** ich die Seite öffne,
    - **Dann** kann ich bei dieser Zeile nur «Wechseln» oder «Austritt» wählen.

- [ ] **Szenario 10:** Suchen und filtern
    - **Gegeben** die Liste enthält viele Einträge,
    - **Wenn** ich nach Gruppe filtere oder nach Namen suche,
    - **Dann** sehe ich nur die passenden Einträge und deren Anzahl, seitenweise wie in den anderen Listen.

- [ ] **Szenario 11:** Keine neue Saison
    - **Gegeben** nach der alten Saison ist keine Saison erfasst,
    - **Wenn** ich die Seite öffne,
    - **Dann** sehe ich einen Hinweis mit einem Link zu den Saisons und keine Buttons.

- [ ] **Szenario 12:** Nichts mehr offen
    - **Gegeben** alle Zuordnungen sind entschieden,
    - **Wenn** ich die Seite öffne,
    - **Dann** sehe ich «Alle Zuordnungen sind bearbeitet».

- [ ] **Szenario 13:** Zwischenzeitlich bearbeitet
    - **Gegeben** jemand anderes hat den Eintrag inzwischen übernommen oder den Austritt erfasst,
    - **Wenn** ich auf einen der drei Buttons klicke,
    - **Dann** wird nichts doppelt gespeichert, ich sehe eine Meldung und die Liste wird neu geladen.

- [ ] **Szenario 14:** Zugriff
    - **Gegeben** ich bin ohne die Rolle Geschäftsstelle oder Admin angemeldet,
    - **Wenn** ich die Seite oder die Schnittstelle aufrufe,
    - **Dann** wird der Zugriff verweigert.

## 🗂️ Datenanforderungen / Attribute

Keine neuen Daten. Verwendet werden die Zuordnungen (`membership`: `group_id`, `person_id`, `season_id`, `role`, `function`, `shirt_number`, `exit_date`) und die Saisons.

## 🛠️ Technische Hinweise

- Nur **direkte** Zuordnungen erscheinen; die abgeleitete Zugehörigkeit zu Obergruppen folgt daraus.
- «Austritt» setzt nur diese eine Zuordnung, anders als «Aus dem Verein austreten» bei der Person.
- Die Liste wird berechnet; ein irrtümlicher Austritt oder eine falsche Übernahme wird wie bisher bei der Person korrigiert.
- Die Rolle Kassenwart/in der [Teamkasse](Teamkasse.md) gilt pro Saison und wird nicht übernommen.

## 🔗 Voraussetzung

- Saisons, Gruppen und Gruppenzuordnungen (umgesetzt).

## 🚫 Nicht im Umfang (Out of Scope)

- Alle Einträge auf einmal übernehmen oder austragen.
- Automatisches Anlegen der neuen Saison.
- Benachrichtigungen an die Personen.

## ❓ Offene Fragen

Keine. **Entschieden am 24.12.2026:**

- [x] Zwei Rollen in derselben Gruppe? → Pro Person, Gruppe und Rolle prüfen.
- [x] Gruppenwechsel? → Eigener Button «Wechseln» auf der Seite.
- [x] Inaktive Gruppen? → Sie erscheinen, aber ohne «Übernehmen».
- [x] Rückennummer übernehmen? → Ja.

## 📏 Schätzung & Priorität

| Feld         | Wert                         |
|--------------|------------------------------|
| Story Points | 8 (Vorschlag)                |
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
