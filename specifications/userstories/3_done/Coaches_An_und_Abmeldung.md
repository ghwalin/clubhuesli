---
name: An- und Abmeldung der Coaches
about: Coaches melden sich für die Trainings und Matches ihrer Teams an und ab
title: "[Story] Coaches_An_und_Abmeldung"
labels: ["user-story"]
assignees: []
---

> **Status:** Umgesetzt (23.12.2026), Tests in `tests/behat/features/teilnahme.feature` und `tests/behat/ui/teilnahme.feature`. Code-Review und Abnahme offen. Voraussetzung für [Terminerinnerungen per Mail](Terminerinnerungen_per_Mail.md).

## 📖 User Story

**Als** Coach
**möchte ich** mich für die Trainings und Matches meiner Teams an- und abmelden,
**damit** alle wissen, ob das Training betreut ist.

## 🧭 Kontext & Hintergrund

- Heute antworten bei Trainings und Matches nur Spielerinnen (`ParticipationService::isAddressedTo`).
- Die Regeln stehen in [An- und Abmeldung für Trainings und Matches](An_und_Abmeldung_für_Trainings_und_Matches.md).
- Coach eines Teams ist, wer in der aktuellen Saison die Teamrolle Coach hat und nicht ausgetreten ist.

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Termine der gecoachten Teams
    - **Gegeben** ich bin Coach eines Teams
    - **Wenn** ich «Meine Termine» öffne
    - **Dann** sehe ich die Trainings und Matches dieses Teams und kann mich an- und abmelden

- [x] **Szenario 2:** Gleiche Regeln
    - **Gegeben** ich bin Coach eines Teams
    - **Wenn** ich antworte
    - **Dann** gelten dieselben Regeln wie für Spielerinnen (Abmeldegrund, Anmeldeschluss, «kurzfristig», gesperrte Termine)

- [x] **Szenario 3:** Sichtbar in der Teilnahme
    - **Gegeben** ein Coach hat geantwortet
    - **Wenn** ich die Teilnahme eines Termins öffne
    - **Dann** sehe ich die Coaches mit ihrem Status, getrennt von den Spielerinnen
    - **Und** die Anzahl der Angemeldeten wird für Spielerinnen und Coaches separat ausgewiesen; die Zahl der Spielerinnen enthält keine Coaches

- [x] **Szenario 4:** Abmeldung für einen Zeitraum
    - **Gegeben** ich bin Coach eines Teams
    - **Wenn** ich mich für einen Zeitraum abmelde
    - **Dann** bin ich für alle Trainings und Matches in dieser Zeit abgemeldet, auch für später erfasste

## ❓ Offene Fragen

- [x] Zählen Coaches in der Anzahl der Angemeldeten mit? → **Nein**, sie werden separat neben den Spielerinnen gezählt, z. B. «12 Spielerinnen, 1 Coach» (Entscheid 23.12.2026).
- [x] Können sich Coaches auch für einen Zeitraum abmelden? → **Ja**, wie Spielerinnen (Entscheid 23.12.2026).
