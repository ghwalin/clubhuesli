---
name: Abwesenheiten der Spielerinnen
about: Der Coach sieht Abwesenheiten in der Mitgliederliste und meldet Spielerinnen für einen Zeitraum ab
title: "[Story] Coach_meldet_Spielerinnen_ab"
labels: ["user-story"]
assignees: []
---

> **Status:** Umgesetzt (30.12.2026), Tests in `tests/behat/features/teilnahme.feature` und `tests/behat/ui/teilnahme.feature`. Code-Review und Abnahme offen. API: `GET` und `POST /groups/{id}/absences`, `DELETE /groups/{id}/absences/{absenceId}` (Coach); `GET /me/absences`, `DELETE /me/absences/{id}` (eigene und Kinder), nur für Coaches des Teams.

## 📖 User Story

**Als** Coach
**möchte ich** in der Mitgliederliste meines Teams die Abwesenheiten sehen und eine Spielerin für einen Zeitraum abmelden,
**damit** ich weiss, wer fehlt, auch wenn mir die Spielerin das nur gesagt hat.

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Abwesenheiten sehen
    - **Gegeben** eine Spielerin meines Teams ist für einen Zeitraum abgemeldet, der noch nicht vorbei ist
    - **Wenn** ich die Mitgliederliste der aktuellen Saison öffne
    - **Dann** sehe ich bei ihr Zeitraum, Grund und Kommentar

- [x] **Szenario 2:** Spielerin abmelden
    - **Gegeben** ich bin Coach des Teams
    - **Wenn** ich eine Spielerin mit «Abmelden» für einen Zeitraum mit Grund abmelde
    - **Dann** gelten dieselben Regeln wie bei [An- und Abmeldung für Trainings und Matches](An_und_Abmeldung_für_Trainings_und_Matches.md), Szenario 9
    - **Und** die Abwesenheit gilt für alle Teams der Spielerin

- [x] **Szenario 3:** Nur eigene Teams
    - **Gegeben** ich coache das Team nicht
    - **Dann** sehe ich keine Abwesenheiten und kann niemanden abmelden

- [x] **Szenario 4:** Abwesenheit löschen
    - **Gegeben** eine Spielerin meines Teams hat eine Abwesenheit, die noch nicht vorbei ist (egal, wer sie erfasst hat)
    - **Wenn** ich sie mit «Löschen» und Rückfrage entferne
    - **Dann** ist die Spielerin für die kommenden Termine, die durch sie abgemeldet wurden, wieder «offen» (oder durch eine andere Abwesenheit abgemeldet)
    - **Und** später selbst geänderte Antworten und vergangene Termine bleiben unverändert

- [x] **Szenario 5:** Eigene Abwesenheit löschen
    - **Gegeben** ich habe als Spielerin, Coach oder Elternteil (für mein Kind) eine Abwesenheit, die noch nicht vorbei ist
    - **Wenn** ich «Meine Termine» öffne
    - **Dann** sehe ich die Abwesenheiten der angezeigten Person und kann sie wie in Szenario 4 löschen, auch wenn der Coach sie erfasst hat

## 🚫 Nicht im Umfang

- Eine erfasste Abwesenheit ändern (stattdessen löschen und neu erfassen)
