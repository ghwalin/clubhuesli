---
name: Mitgliederliste und Datenblätter als PDF
about: Mitgliederliste einer Gruppe und Datenblätter der Spielerinnen eines Teams als PDF exportieren
title: "[Story] Mitgliederliste_und_Datenblaetter_als_PDF"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Umgesetzt (`GET /api/groups/{id}/members.pdf`, `GET /api/groups/{id}/datasheets.pdf`), Tests in `tests/unit/GroupPdfExportTest.php`. Abnahme offen.

## 📖 User Story

**Als** Administrator, Geschäftsstelle oder Coach
**möchte ich** die Mitgliederliste einer Gruppe (Admin, Geschäftsstelle und Coaches für ihr Team) und die Datenblätter der Spielerinnen eines Teams (nur Admin und Geschäftsstelle) als PDF herunterladen,
**damit** ich sie ausdrucken, weitergeben oder für Anlässe und Anmeldungen bereithalten kann.

## 🧭 Kontext & Hintergrund

- Die **Mitgliederliste** exportieren Admin und Geschäftsstelle für jede Gruppe, ein Coach nur für die Teams, die er in der aktuellen Saison coacht (wie die Mitgliederanzeige, siehe [Gruppenmitglieder anzeigen](../3_done/Gruppenmitglieder_anzeigen.md)).
- Die **Datenblätter** erstellen nur Admin und Geschäftsstelle; sie enthalten J+S- und Lizenznummer und bei Minderjährigen die Daten der Erziehungsberechtigten.
- Die PDF-Dateien entstehen im Backend ohne externe Bibliothek (`src/Pdf/SimplePdf.php`).

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Mitgliederliste exportieren
    - **Gegeben** ich sehe eine Gruppe und wähle eine Saison (Standard: aktuelle)
    - **Wenn** ich «Mitgliederliste (PDF)» wähle
    - **Dann** erhalte ich eine PDF-Datei (A4 quer) mit Gruppenname, Saison und einer Tabelle mit **Rolle / Funktion, Name, Adresse (Strasse, PLZ Ort), E-Mail, Telefon** der Mitglieder; Ehemalige (Austritt erreicht) fehlen; Seitenzahlen und Erstellungsdatum stehen im Fuss

- [x] **Szenario 2:** Minderjährige ohne eigene Kontaktdaten
    - **Gegeben** eine minderjährige Spielerin hat keine eigene Adresse, E-Mail oder Telefonnummer
    - **Wenn** die Liste erstellt wird
    - **Dann** erscheinen die Angaben ihrer Erziehungsberechtigten, mit «(Eltern)» markiert

- [x] **Szenario 3:** Datenblätter der Spielerinnen
    - **Gegeben** ich bin Administrator oder Geschäftsstelle und sehe ein Team
    - **Wenn** ich «Datenblätter Spielerinnen (PDF)» wähle
    - **Dann** erhalte ich pro Spielerin eine A4-Seite mit **Name, Adresse (Strasse), PLZ und Ort (eigene Zeile), Geburtsdatum, Telefonnummer, E-Mail-Adresse, J+S-Nummer, Lizenznummer** und bei Minderjährigen **Einverständnis Foto** (Ja/Nein); Coaches des Teams erhalten kein Datenblatt
    - **Und** mit `personId` im Aufruf entsteht nur das Datenblatt einer Spielerin

- [x] **Szenario 3a:** Erziehungsberechtigte auf dem Datenblatt
    - **Gegeben** eine Spielerin ist minderjährig und hat Erziehungsberechtigte
    - **Wenn** das Datenblatt erstellt wird
    - **Dann** folgt unter den Angaben der Spielerin ein Abschnitt «Erziehungsberechtigte» mit Name, Adresse, Telefon und E-Mail jeder Person; bei Volljährigen fehlt der Abschnitt

- [x] **Szenario 4:** Berechtigungen
    - **Gegeben** ich bin Coach
    - **Wenn** ich Datenblätter abrufe
    - **Dann** erhalte ich 403 (der Knopf fehlt); die Mitgliederliste erhalte ich nur für ein Team, das ich coache, sonst 403
    - **Und** Personen ohne Rolle Admin, Geschäftsstelle oder Coach haben keinen Zugriff

- [x] **Szenario 5:** Datenblätter nur für Teams
    - **Gegeben** eine Gruppe, die kein Team ist
    - **Wenn** Datenblätter angefordert werden
    - **Dann** wird mit 409 abgelehnt (der Knopf wird bei anderen Gruppenarten nicht gezeigt)

## 🛠️ Technische Hinweise

- Aufbau: `GroupExportController` (Rechte, Daten) → `GroupPdfBuilder` (Layout) → `SimplePdf` (PDF-Datei, Helvetica, Windows-1252).
- Die Datei wird per `fetch` mit dem Zugriffstoken geladen und im Browser als Datei gespeichert.

## 🚫 Nicht im Umfang (Out of Scope)

- Weitere Spalten oder Filter, Sortierung nach Wunsch, Excel-/CSV-Export.
- Datenblätter für Coaches und andere Gruppenarten.
- Datenblätter für Coaches (Rolle) als Empfänger; AHV-Nummer oder Notiz im PDF.

## ☑️ Definition of Done

- [x] Code implementiert
- [ ] Code reviewed
- [x] Alle Akzeptanzkriterien erfüllt
- [x] Unit-Tests geschrieben und grün
- [ ] Vom Product Owner abgenommen
