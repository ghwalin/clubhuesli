---
name: 📘 Gruppenzuordnung löschen
about: Fehlerhafte Zuordnung einer Person zu einer Gruppe nach Warnung löschen
title: "[Story] Gruppenzuordnung löschen"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Umgesetzt und getestet: Die Warnung (Szenarien 1 und 3) im Browser (`tests/behat/ui/gruppen.feature`), das Löschen, die Berechtigung (Szenario 7) und die Sperre bei Teilnahmen (Szenario 8) in `tests/behat/features/gruppenzuordnung.feature`.

## 📖 User Story

**Als** Geschäftsführer
**möchte ich** eine fehlerhafte Gruppenzuordnung löschen,
**damit** die Mitgliederlisten und die Historie wieder stimmen.

## 🧭 Kontext & Hintergrund

- Epic: Gruppenzuordnungen verwalten (Grundregel 7)
- Löschen ist **nur zur Korrektur von Fehlern** gedacht. Ein regulärer Abgang wird über das Austrittsdatum oder durch Nicht-Zuordnung in der Folgesaison abgebildet, damit die Historie erhalten bleibt.
- Für Teams: siehe auch «Teamzugehörigkeit korrigieren oder löschen» (gleiche Warnung).

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Löschen mit Warnung
    - **Gegeben** Anna Muster wurde irrtümlich der Gruppe «Funktionäre» für 2026/27 zugeordnet
    - **Wenn** ich «Zuordnung löschen» wähle
    - **Dann** erscheint die Warnung «Zuordnungen sollten nur gelöscht werden, wenn sie fehlerhaft erfasst wurden. Bei einem regulären Abgang bitte stattdessen den Austritt erfassen. Wirklich löschen?» mit den Optionen «Abbrechen» und «Löschen»
- [x] **Szenario 2:** Löschen bestätigen
    - **Gegeben** die Warnung wird angezeigt
    - **Wenn** ich «Löschen» bestätige
    - **Dann** ist die Zuordnung entfernt und erscheint weder in der Mitgliederliste der Gruppe noch in der Gruppenhistorie der Person; die Personendaten bleiben erhalten
- [x] **Szenario 3:** Löschen abbrechen
    - **Gegeben** die Warnung wird angezeigt
    - **Wenn** ich «Abbrechen» wähle
    - **Dann** bleibt die Zuordnung unverändert
- [x] **Szenario 4:** Auswirkung auf Obergruppen
    - **Gegeben** Anna Muster gehört nur über die Untergruppe «Geschäftsführerin» zu «Funktionärin»
    - **Wenn** ich die Zuordnung zu «Geschäftsführerin» lösche
    - **Dann** gehört sie in dieser Saison auch nicht mehr zu «Funktionärin»
- [x] **Szenario 5:** Obergruppe bleibt bei weiterer Zuordnung
    - **Gegeben** Anna Muster gehört über «Geschäftsführerin» und «Webmaster» zu «Funktionärin»
    - **Wenn** ich die Zuordnung zu «Geschäftsführerin» lösche
    - **Dann** gehört sie weiterhin zu «Funktionärin» (über «Webmaster»)
- [x] **Szenario 6:** Vergangene Saison und inaktive Gruppe
    - **Gegeben** eine Zuordnung betrifft eine frühere Saison oder eine inaktive Gruppe
    - **Wenn** ich sie lösche und bestätige
    - **Dann** wird sie ebenfalls entfernt
- [x] **Szenario 7:** Fehlende Berechtigung
    - **Gegeben** ich bin nicht Admin oder Geschäftsstelle
    - **Wenn** ich eine Zuordnung löschen will
    - **Dann** ist die Funktion nicht verfügbar bzw. wird abgelehnt

- [x] **Szenario 8:** Zuordnung mit Teilnahmen
    - **Gegeben** die Person hat sich für einen Termin des Teams in der Saison der Zuordnung an- oder abgemeldet
    - **Wenn** ich die Zuordnung löschen will
    - **Dann** wird mit der Meldung «Die Zuordnung kann nicht gelöscht werden: Die Person hat Teilnahmen an Terminen des Teams. Bitte den Austritt erfassen.» abgelehnt (`409`); die Zuordnung bleibt bestehen und der Austritt ist weiterhin möglich

## 🚫 Nicht im Umfang (Out of Scope)

- Löschen von Personen oder Gruppen
- Änderungsprotokoll / Wiederherstellen gelöschter Zuordnungen

## ❓ Offene Fragen

- [x] Was passiert beim Löschen mit abhängigen Daten (z. B. Teilnahmen an Anlässen des Teams, siehe `../../models/teamplan.md`)? → **Das Löschen wird gesperrt, wenn die Person Teilnahmen (Anmeldung oder Abmeldung) an Terminen des Teams in der Saison der Zuordnung hat**; dann bleibt nur der Austritt (Szenario 8). Abwesenheiten und Helfereinsätze hängen an der Person, nicht an der Zuordnung, und bleiben unverändert.
