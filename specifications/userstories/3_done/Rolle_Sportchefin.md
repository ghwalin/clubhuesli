---
name: Rolle Sportchefin
about: Rechte eines Coaches für alle Teams
title: "[Story] Rolle_Sportchefin"
labels: ["user-story"]
assignees: []
---

> **Status:** Umgesetzt (30.12.2026), Tests in `tests/behat/features/teilnahme.feature` und `tests/behat/ui/teilnahme.feature`. Code-Review und Abnahme offen. Migration: `database/migrations/2026-12-30_2_sports_manager_role.sql`.

## 📖 User Story

**Als** Sportchefin
**möchte ich** die Rechte eines Coaches für alle Teams haben,
**damit** ich die Teams betreuen kann, ohne in jedem als Coach eingetragen zu sein.

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Rechte in allen aktiven Teams
    - **Gegeben** ich habe die Rolle Sportchefin und keine Teamzuordnung
    - **Dann** kann ich in jedem aktiven Team alles, was dessen Coach kann (Mitglieder, Personen erfassen und bearbeiten, Termine, Teilnahme, Abwesenheiten, Team-Mails, Teamkasse)

- [x] **Szenario 2:** Kein Teammitglied
    - **Dann** erscheine ich in keiner Mitglieder- oder Teilnahmeliste, bekomme keine Erinnerungen und habe unter «Meine Termine» keine Termine dieser Teams

- [x] **Szenario 3:** Vergabe
    - Admin und Geschäftsstelle vergeben die Rolle; eine Teamzuordnung ist dafür nicht nötig

- [x] **Szenario 4:** Anmeldung
    - Anmeldung mit Passkey oder Microsoft wie bei Admin und Geschäftsstelle: Das Passwort gilt nur, solange beides fehlt, und höchstens 14 Tage ab der Rollenzuweisung
