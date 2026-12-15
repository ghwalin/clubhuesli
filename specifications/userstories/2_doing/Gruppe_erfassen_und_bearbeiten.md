---
name: 📘 Gruppe erfassen und bearbeiten
about: Neue Gruppen mit Bezeichnung, Gruppenart und Status anlegen und ändern
title: "[Story] Gruppe erfassen und bearbeiten"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Umgesetzt bis auf Szenario 5: Heute können nur Admin und Geschäftsstelle Gruppen ändern (alle anderen werden abgewiesen). Die Benutzerrollen Coach und Spielerin gibt es noch nicht, deshalb ist das Szenario noch nicht prüfbar (Behat-Tag `@nicht-umgesetzt`). Getestet in `tests/behat/features/gruppen.feature`.

## 📖 User Story

**Als** Geschäftsführer
**möchte ich** Gruppen mit Bezeichnung, Gruppenart und Status erfassen und bearbeiten,
**damit** ich Teams, Funktionärsgruppen und weitere Gruppen des Vereins abbilden kann.

## 🧭 Kontext & Hintergrund

- Epic: Gruppen verwalten (Grundregeln siehe dort)
- Grundlage: `../../models/groups.md`
- Verwandte Stories: Ober- und Untergruppen zuordnen, Gruppe deaktivieren und reaktivieren

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Gruppe anlegen
    - **Gegeben** ich bin mit der Rolle Admin oder Geschäftsstelle angemeldet
    - **Wenn** ich die Gruppe «NLB» mit Gruppenart «Team» erfasse und speichere
    - **Dann** ist die Gruppe mit Status «aktiv» gespeichert und in der Gruppenliste sichtbar
- [x] **Szenario 2:** Gruppe bearbeiten
    - **Gegeben** die Gruppe «NLB» existiert
    - **Wenn** ich die Bezeichnung auf «NLB Frauen» ändere und speichere
    - **Dann** wird die neue Bezeichnung überall angezeigt, Mitgliedschaften und Hierarchie bleiben unverändert
- [x] **Szenario 2b:** Gruppenart ändern
    - **Gegeben** die Gruppe «Helfer» hat die Gruppenart «andere» und es existieren Mitgliedschaften
    - **Wenn** ich die Gruppenart auf «Funktionäre» ändere und speichere
    - **Dann** ist die neue Gruppenart gespeichert, Mitgliedschaften und Hierarchie bleiben unverändert
- [x] **Szenario 3:** Doppelte Bezeichnung
    - **Gegeben** die Gruppe «NLB» existiert
    - **Wenn** ich eine weitere Gruppe «NLB» erfasse
    - **Dann** wird nicht gespeichert und ich sehe die Meldung «Diese Gruppe existiert bereits»
- [x] **Szenario 4:** Pflichtfelder
    - **Gegeben** ich erfasse eine Gruppe
    - **Wenn** Bezeichnung oder Gruppenart fehlt
    - **Dann** wird nicht gespeichert und das fehlende Feld wird markiert
- [ ] **Szenario 5:** Fehlende Berechtigung
    - **Gegeben** ich bin als Coach oder Spielerin angemeldet
    - **Wenn** ich Gruppen erfassen oder bearbeiten will
    - **Dann** ist die Funktion nicht verfügbar bzw. wird mit «Keine Berechtigung» abgelehnt

## 🗂️ Datenanforderungen / Attribute

| Attribut    | Typ  | Pflicht | Validierung / Regeln                        | Beispiel |
|-------------|------|---------|---------------------------------------------|----------|
| ID          | UUIDv7 | automatisch | wird von der Anwendung erzeugt, nicht änderbar | 018f4c7e-3b1a-7c2d-9e4f-0123456789ab |
| Bezeichnung | Text | ✅      | eindeutig, max. 100 Zeichen                 | NLB      |
| Gruppenart  | Enum | ✅      | Team / Funktionäre / andere; nachträglich änderbar | Team |
| Status      | Enum | ✅      | aktiv / inaktiv; Standard bei Neuanlage: aktiv | aktiv |
