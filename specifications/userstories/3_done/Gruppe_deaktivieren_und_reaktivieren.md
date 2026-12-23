---
name: 📘 Gruppe deaktivieren und reaktivieren
about: Nicht mehr benötigte Gruppen inaktiv setzen und bei Bedarf wieder aktivieren
title: "[Story] Gruppe deaktivieren und reaktivieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Umgesetzt und getestet (`tests/behat/features/gruppen.feature`).

## 📖 User Story

**Als** Geschäftsführer
**möchte ich** nicht mehr benötigte Gruppen deaktivieren und bei Bedarf wieder aktivieren,
**damit** die Gruppenliste aktuell bleibt, ohne dass historische Mitgliedschaften verloren gehen.

## 🧭 Kontext & Hintergrund

- Epic: Gruppen verwalten (Grundregeln siehe dort)
- Gruppen werden deaktiviert. Löschen geht nur für inaktive Gruppen, die nie verwendet wurden (Szenario 6–8).
- **Aktive Mitgliedschaft:** Saison ist die aktuelle oder eine künftige und «Ausgetreten» ist leer oder noch nicht erreicht.
- Mitgliedschaften früherer Saisons müssen nachvollziehbar bleiben.

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Gruppe deaktivieren
    - **Gegeben** die Gruppe «U12» ist aktiv, hat keine aktiven Mitgliedschaften mehr und alle ihre Untergruppen sind inaktiv (oder sie hat keine)
    - **Wenn** ich sie auf «inaktiv» setze
    - **Dann** bleiben alle bisherigen Mitgliedschaften und Hierarchiebeziehungen erhalten
- [x] **Szenario 2:** Deaktivieren mit aktiven Mitgliedschaften
    - **Gegeben** die Gruppe «U12» hat aktive Mitgliedschaften
    - **Wenn** ich sie deaktivieren will
    - **Dann** wird mit der Meldung «Die Gruppe hat noch aktive Mitgliedschaften» abgelehnt
- [x] **Szenario 3:** Deaktivieren mit aktiven Untergruppen
    - **Gegeben** die Gruppe «Funktionäre» hat mindestens eine aktive Untergruppe
    - **Wenn** ich sie deaktivieren will
    - **Dann** wird mit der Meldung «Die Gruppe hat noch aktive Untergruppen» abgelehnt
- [x] **Szenario 4:** Keine neuen Personen in inaktiver Gruppe
    - **Gegeben** die Gruppe «U12» ist inaktiv
    - **Wenn** ich ihr eine Person zuordnen will
    - **Dann** wird die Gruppe nicht zur Auswahl angeboten bzw. mit der Meldung «Die Gruppe ist inaktiv» abgelehnt
- [x] **Szenario 5:** Gruppe reaktivieren
    - **Gegeben** die Gruppe «U12» ist inaktiv
    - **Wenn** ich sie auf «aktiv» setze
    - **Dann** können ihr wieder Personen zugeordnet und neue Verknüpfungen erstellt werden
- [x] **Szenario 6:** Inaktive, unbenutzte Gruppe löschen
    - **Gegeben** die Gruppe «Alt» ist inaktiv und hat keine Mitgliedschaften und keine Untergruppen
    - **Wenn** ich als Admin oder Geschäftsstelle auf «Gruppe löschen» klicke und bestätige
    - **Dann** ist die Gruppe gelöscht, samt ihrer Zuordnung zu Obergruppen
- [x] **Szenario 7:** Aktive Gruppen werden nicht gelöscht
    - **Gegeben** die Gruppe «U12» ist aktiv
    - **Wenn** ich sie löschen will
    - **Dann** wird mit der Meldung «Nur inaktive Gruppen können gelöscht werden» abgelehnt
- [x] **Szenario 8:** Verwendete Gruppen werden nicht gelöscht
    - **Gegeben** die Gruppe «U12» ist inaktiv und hat Mitgliedschaften (auch frühere), Untergruppen, Termine oder ist Voraussetzung von Einsatzarten oder Helfereinsätzen
    - **Wenn** ich sie löschen will
    - **Dann** wird mit einer Meldung abgelehnt, die den Grund nennt

## 🚫 Nicht im Umfang (Out of Scope)

- Gruppen mit Historie löschen
- Automatisches Deaktivieren von Untergruppen beim Deaktivieren einer Obergruppe (Untergruppen müssen zuerst einzeln deaktiviert werden)
