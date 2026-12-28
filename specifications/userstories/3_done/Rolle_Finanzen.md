---
name: Rolle Finanzen
about: Neue Rolle «Finanzen» mit lesendem Zugriff auf Kontaktangaben und Gruppen aller Personen
title: "[Story] Rolle_Finanzen"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (27.12.2026):** Umgesetzt und getestet (`tests/behat/features/finanzen.feature`, `tests/behat/ui/finanzen.feature`, `tests/unit/FinanceRoleApiTest.php`). Finanzen ohne Admin- oder Geschäftsstellen-Rolle hat eine eigene Ansicht «Personen» (`#/contacts`). Migration `database/migrations/2026-12-27_1_finance_role.sql`. Code-Review, Sichtprüfung und Abnahme offen.

## 📖 User Story

**Als** Finanzverantwortliche Person (Rolle «Finanzen»)
**möchte ich** die Kontaktangaben und Gruppen aller Personen nachschlagen können,
**damit** ich für die Buchhaltung die richtigen Angaben habe, ohne Einsicht in weitere Personendaten zu erhalten.

## 🧭 Kontext & Hintergrund

- Die Rolle ist die Voraussetzung für den [CashCtrl-Abgleich](CashCtrl_Abgleich.md).
- Epic: Benutzerverwaltung & Berechtigungen
- Verwandte Stories:
  - [Story] [Benutzerrollen zuweisen](Benutzerrollen_zuweisen.md)

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Rolle zuweisen
    - **Gegeben** ich bin als Admin angemeldet und öffne eine natürliche Person (Tab «Rollen»),
    - **Wenn** ich ihr die Rolle «Finanzen» zuweise,
    - **Dann** ist die Rolle gespeichert und im Protokoll festgehalten,
    - **Und** die Geschäftsstelle kann diese Rolle weder vergeben noch entziehen (`403 Forbidden`).

- [x] **Szenario 2:** Personen lesen
    - **Gegeben** ich bin nur mit der Rolle Finanzen angemeldet,
    - **Wenn** ich die Personenliste oder eine Person öffne,
    - **Dann** sehe ich von **allen** natürlichen und juristischen Personen Vorname, Nachname, Firmenname, Kontaktperson, Adresse (Strasse, Zusatz, PLZ, Ort, Land) und E-Mail,
    - **Und** ich sehe keine anderen Personalien (insbesondere kein Geburtsdatum, keine Telefonnummer, keine AHV-, J+S- oder Lizenznummer, keine Notiz, keine Einwilligung Foto, keine Erziehungsberechtigten, keine Rollen). Das Backend liefert diese Felder gar nicht aus.

- [x] **Szenario 3:** Gruppenzugehörigkeit sehen
    - **Gegeben** ich bin mit der Rolle Finanzen angemeldet,
    - **Wenn** ich eine Person öffne,
    - **Dann** sehe ich ihre Gruppenzuordnungen pro Saison (Gruppe, Rolle in der Gruppe, Eintritt, Austritt), die aktuelle Saison zuerst,
    - **Und** ich kann die Personenliste nach Gruppe filtern.

- [x] **Szenario 4:** Nur lesen
    - **Gegeben** ich bin nur mit der Rolle Finanzen angemeldet,
    - **Wenn** ich versuche, eine Person oder Gruppenzuordnung zu erfassen, zu ändern oder zu löschen,
    - **Dann** wird die Anfrage abgelehnt (`403 Forbidden`). Der Basiszugang (eigene Personalien bearbeiten) bleibt, und weitere Rollen der Person behalten ihre Rechte.

## 🗂️ Datenanforderungen / Attribute

| Attribut | Typ | Beschreibung |
|---|---|---|
| Rolle `finance` | Enum-Wert in `person_role.role` | Anzeige «Finanzen» |

**Sichtbar für die Rolle Finanzen:** Vorname, Nachname, Firmenname, Kontaktperson, Adresse (Strasse, Zusatz, PLZ, Ort, Land), E-Mail und Gruppenzuordnungen.

## 🎨 Design / Mockups

Die Personenliste und die Personenansicht zeigen der Rolle Finanzen nur die erlaubten Angaben, ohne Bearbeitungsmöglichkeit.

## 🛠️ Technische Hinweise

- **Rolle:** `Role::FINANCE` erhält nur ein eigenes, eingeschränktes Leserecht (nicht `mayManagePersons()`). `mayCapturePersons()` schliesst heute nur die Helferkoordinatorin aus und muss auch Finanzen ausschliessen.
- **Starke Anmeldung:** Weil die Rolle alle Adressen sieht, gelten für sie dieselben Anmeldeanforderungen wie für Admin und Geschäftsstelle.
- **Datenbank:** Enum `person_role.role` um `finance` erweitern, Migration mit `USE clubhuesli;`.

## 🚫 Nicht im Umfang (Out of Scope)

- Abgleich mit CashCtrl (siehe [CashCtrl-Abgleich](CashCtrl_Abgleich.md))
- Export der Personenliste (CSV)

## ❓ Offene Fragen

- [x] Sollen Finanzen ihre Liste exportieren können? → **Vorerst nein.**

## 📏 Schätzung & Priorität

| Feld         | Wert                         |
|--------------|------------------------------|
| Story Points | 5                            |
| Priorität    | Mittel                       |
| Sprint       |                              |

## ☑️ Definition of Ready

- [ ] Story ist verständlich und vom Team besprochen
- [ ] Akzeptanzkriterien sind definiert und testbar
- [ ] Abhängigkeiten sind geklärt
- [ ] Story ist geschätzt
- [ ] Story passt in einen Sprint

## 🏁 Definition of Done

- [ ] Code implementiert und reviewed
- [x] Alle Akzeptanzkriterien erfüllt
- [x] Unit- und Integrationstests geschrieben und grün
- [x] Dokumentation aktualisiert
- [ ] Vom Product Owner abgenommen
