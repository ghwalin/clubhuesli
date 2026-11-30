---
name: Benutzerrollen zuweisen
about: Rollen (Admin, Coach, Spielerin, Eltern/Helfer, Geschäftsstelle) Personen zuweisen
title: "[Story] Benutzerrollen_zuweisen"
labels: ["user-story", "needs-refinement"]
assignees: []
---
## 📖 User Story

**Als** Admin oder Geschäftsstelle
**möchte ich** Personen Rollen zuweisen und wieder entziehen,
**damit** jede Person genau die Daten sehen und die Funktionen nutzen kann, die sie für ihre Aufgabe im Club braucht.

## 🧭 Kontext & Hintergrund

Die Berechtigungen hängen an der Rolle (siehe `Clubadmin.md`): Admin, Coach, Spielerin, Eltern/Freunde (Helfer) und Geschäftsstelle. Coach-Rechte gelten nur für das eigene Team. Eltern/Helfer handeln zu Gunsten einer bestimmten Spielerin. Ohne eine saubere Zuweisung bleiben die Rechte unklar oder zu weit gefasst. Das Backend wertet die Rollen bei jeder Anfrage aus (siehe [Story] Benutzer_authentifizieren).

- Epic: Benutzerverwaltung & Berechtigungen
- Verwandte Stories:
  - [Story] Benutzer_authentifizieren
  - [Story] Passkey_und_Passwort_verwalten
  - [Story] Mitglied_einem_Team_zuordnen
  - [Story] Teammitglieder_verwalten

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Rolle zuweisen
    - **Gegeben** ich bin als Admin oder Geschäftsstelle angemeldet und öffne eine Person,
    - **Wenn** ich eine Rolle auswähle und speichere,
    - **Dann** besitzt die Person die Rolle und hat beim nächsten Token die zugehörigen Berechtigungen.

- [ ] **Szenario 2:** Mehrere Rollen
    - **Gegeben** eine Person hat bereits eine Rolle,
    - **Wenn** ich eine weitere Rolle zuweise (z. B. Spielerin und Coach),
    - **Dann** gelten die Berechtigungen aller Rollen zusammen.

- [ ] **Szenario 3:** Coach-Rolle nur mit Team
    - **Gegeben** ich weise die Rolle «Coach» zu,
    - **Wenn** ich kein Team auswähle,
    - **Dann** wird nicht gespeichert und das Pflichtfeld wird markiert. Der Coach hat nur Rechte für die ausgewählten Teams.

- [ ] **Szenario 4:** Eltern/Helfer mit Spielerin verknüpfen
    - **Gegeben** ich weise die Rolle «Eltern/Helfer» zu,
    - **Wenn** ich mindestens eine Spielerin als Bezug auswähle,
    - **Dann** kann die Person Helfereinsätze nur zu Gunsten dieser Spielerinnen melden.

- [ ] **Szenario 5:** Rolle entziehen
    - **Gegeben** eine Person besitzt eine Rolle,
    - **Wenn** ich die Rolle entziehe,
    - **Dann** verliert die Person die Berechtigungen. Bestehende Sitzungen gelten höchstens bis zum Ablauf des aktuellen Access-Tokens (2 Minuten).

- [ ] **Szenario 6:** Letzten Admin schützen
    - **Gegeben** es gibt nur einen Admin im System,
    - **Wenn** ich ihm die Admin-Rolle entziehen oder ihn sperren möchte,
    - **Dann** wird das verhindert und ich erhalte einen Hinweis.

- [ ] **Szenario 7:** Admin-Rolle nur durch Admin
    - **Gegeben** ich bin in der Geschäftsstelle, aber kein Admin,
    - **Wenn** ich die Rolle «Admin» zuweisen möchte,
    - **Dann** wird die Rolle nicht angeboten und das Backend lehnt die Anfrage ab.

- [ ] **Szenario 8:** Keine Rechte zum Zuweisen
    - **Gegeben** ich bin als Coach, Spielerin oder Helfer angemeldet,
    - **Wenn** ich die Rollenverwaltung aufrufe oder die API anspreche,
    - **Dann** erhalte ich keinen Zugriff (`403 Forbidden`).

- [ ] **Szenario 9:** Rollen pro Person anzeigen
    - **Gegeben** ich bin als Admin oder Geschäftsstelle angemeldet,
    - **Wenn** ich eine Person öffne oder die Personenliste nach Rolle filtere,
    - **Dann** sehe ich die aktuellen Rollen (und bei Coach/Helfer die zugehörigen Teams bzw. Spielerinnen).

- [ ] **Szenario 10:** Änderungen nachvollziehen
    - **Gegeben** eine Rolle wurde zugewiesen oder entzogen,
    - **Wenn** ich den Verlauf der Person öffne,
    - **Dann** sehe ich, wer wann welche Änderung vorgenommen hat.

## 🗂️ Datenanforderungen / Attribute

**Rollenzuweisung (`role_assignment`)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | UUID | ja | Eindeutige ID (vom System vergeben) |
| `personId` | UUID | ja | Person, die die Rolle erhält |
| `rolle` | Enum (`admin`, `coach`, `spielerin`, `helfer`, `geschaeftsstelle`) | ja | |
| `teamId` | UUID | bedingt | Pflicht bei `coach` |
| `bezugPersonId` | UUID | bedingt | Pflicht bei `helfer`: Spielerin, zu deren Gunsten gehandelt wird |
| `gueltigVon` | Date | ja | Default: heute |
| `gueltigBis` | Date | nein | Leer heisst unbefristet |
| `erstelltVon` / `erstelltAm` | UUID / DateTime | ja | Vom System gesetzt |
| `entzogenVon` / `entzogenAm` | UUID / DateTime | nein | Vom System gesetzt, statt Löschen |

## 🛠️ Technische Hinweise

- **Berechtigungsprüfung:** Im Backend bei jedem Request, nicht nur im UI. Die Rollen kommen aus der Datenbank bzw. aus den Claims des Access-Tokens. Coach-Rechte immer zusätzlich gegen die `teamId` prüfen.
- **Rolle «Spielerin»:** Nach Möglichkeit aus der Teamzugehörigkeit ableiten (siehe [Story] Mitglied_einem_Team_zuordnen), statt doppelt zu pflegen.
- **Entzug:** Soft-Delete (`entzogenAm`), damit die Historie erhalten bleibt. Kurzlebige Access-Tokens (2 Minuten) begrenzen die Nachwirkung.
- **Eskalationsschutz:** Nur Admin darf Admin-Rollen vergeben. Niemand darf sich selbst Rollen zuweisen.
- **API (Vorschlag):**
  - `GET /persons/{id}/roles`
  - `POST /persons/{id}/roles`
  - `DELETE /persons/{id}/roles/{roleId}`
  - `GET /persons?rolle=&teamId=`
- **Audit:** Jede Änderung protokollieren (wer, wann, was, vorher/nachher).

## ❓ Offene Fragen

- [ ] Darf die Geschäftsstelle alle Rollen ausser Admin zuweisen, oder nur einen Teil?
- [ ] Sollen Coach-Rollen automatisch mit Saisonende ablaufen?
- [ ] Soll die Rolle «Spielerin» automatisch aus der Teamzugehörigkeit abgeleitet werden?
- [ ] Wie wird die Beziehung Eltern ↔ Kind bei mehreren Kindern oder getrennten Eltern abgebildet?
- [ ] Braucht es einen Co-Coach oder Assistenz-Coach mit eingeschränkten Rechten?
- [ ] Wird die zugewiesene Person über die neue Rolle benachrichtigt?
