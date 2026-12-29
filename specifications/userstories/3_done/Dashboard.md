---
name: 📘 Dashboard
about: Startseite jeder Rolle nach dem Login und über das Logo
title: "[Story] Dashboard"
labels: ["user-story"]
assignees: []
---

> **Status (25.12.2026):** Umgesetzt und getestet in `tests/behat/ui/dashboard.feature`. Oberfläche: `#/dashboard`. Welche Elemente wer sieht und was sie enthalten, steht in [dashboard.md](../../dashboard.md).
> Ergänzung 29.12.2026: Rolle J+S-Koordination und Element «Offene J+S Anlässe» (Test in `tests/behat/ui/js_anwesenheit.feature`).

## 📖 User Story

**Als** angemeldete Person
**möchte ich** nach dem Login auf einen Blick sehen, was für meine Rollen ansteht,
**damit** ich nichts verpasse.

## ✅ Akzeptanzkriterien

- [x] Jede Person landet nach dem Login und über das Logo auf dem Dashboard.
- [x] Die Elemente entsprechen der Tabelle in [dashboard.md](../../dashboard.md); mehrere Rollen werden kombiniert.
- [x] Alle erhalten den Hinweis auf fehlende Angaben im Profil.
