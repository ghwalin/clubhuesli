---
name: 📗 Stammdaten verwalten
about: Epic für die Verwaltung aller Personen-Stammdaten
title: "[Epic] Stammdaten verwalten"
labels: ["epic"]
assignees: []
---

> **Status:** Offen: nur das Kriterium zum E-Mail-Versand an eine Gruppe (Gruppen-Mails, noch keine Story umgesetzt). Natürliche und juristische Personen und Adressen sind umgesetzt. Das Kriterium bleibt bewusst im Epic offen, bis der Gruppen-Mail-Versand entschieden und gebaut ist (Stand 17.12.2026: mehrere Entscheidungen offen, noch keine Story).

## 📖 EPIC: Stammdaten verwalten

**Als** Geschäftsführer
**möchte ich** die Stammdaten von Mitgliedern, Erziehungsberechtigten, Sponsoren, Gönnern, Partnern und Gemeinden zentral verwalten,
**damit** wir sie den passenden Gruppen zuordnen und sie kontaktieren können.

## 🧭 Kontext & Hintergrund

- Grundlage: `../../models/people.md`
- Berechtigt: Rollen Admin und Geschäftsstelle

## 🧩 Zugehörige User Stories

- [x] Natürliche Personen verwalten
- [x] Juristische Personen verwalten (inkl. Kontaktperson)
- [x] Adressen verwalten

## ✅ Epic ist abgeschlossen, wenn

- [x] alle zugehörigen User Stories erledigt sind
- [x] natürliche und juristische Personen erfasst, bearbeitet und gelöscht werden können
- [x] beim Austritt aus dem Verein alle Gruppenmitgliedschaften einer Person auf Ende der aktuellen Saison enden
- [x] nur die Rollen Admin und Geschäftsstelle Stammdaten ändern können
- [ ] beim E-Mail-Versand an eine Gruppe nur Personen berücksichtigt werden, die in der aktuellen Saison Mitglied dieser Gruppe und nicht ausgetreten sind
    - *Die Empfängerregel gibt es schon:* `MembershipReader::currentMemberIds()` (aktuelle Saison, inkl. Untergruppen, ohne Ausgetretene). Der Versand und die Story «Gruppen-Mails» fehlen noch.

## 🚫 Nicht im Umfang (Out of Scope)

- Gruppen und Gruppenzuordnungen (eigenes Epic)
- Import bestehender Daten (z. B. aus Excel)
