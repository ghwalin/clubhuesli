---
name: 📗 Helfereinsätze verwalten
about: Epic für Einsatzarten, Anlassarten, Anlässe mit Schichten, die Anmeldung von Helfern und die Ausschreibung
title: "[Epic] Helfereinsätze verwalten"
labels: ["epic"]
assignees: []
---

> **Status:** Neu, noch nicht umgesetzt. Alle Sub-Stories sind offen.

## 📖 EPIC: Helfereinsätze verwalten

**Als** Helferkoordinatorin
**möchte ich** die Helfereinsätze für alle Anlässe planen, ausschreiben und nachverfolgen,
**damit** jeder Anlass genügend Helfer hat und die Pflichteinsätze der Teams erfüllt werden.

## 🧭 Kontext & Hintergrund

- Grundlage: `../../models/helpers.md` (Anlass, Einsatz, Einsatzart, Anlassart)
- Angrenzend: `../../models/teamplan.md` (Spiele und Trainings der Teams — Grundlage der Konfliktprüfung), `../../models/groups.md` (Gruppen als Voraussetzung, Teams), `../../models/season.md` (Pflichteinsätze pro Saison), `../../models/people.md` (Geburtsdatum, Erziehungsberechtigte)
- Heute werden Helfereinsätze ausserhalb der Applikation koordiniert (Listen, E-Mail, Chat). Niemand hat den Überblick, welche Einsätze noch offen sind und wer seine Pflichteinsätze schon geleistet hat.
- Dieses Epic löst die offene Frage «Anlässe mit mehreren Schichten (Tagesrunde, Trophy, …)» und «Abgleich mit Anzahl Pflichteinsätze der Teammitglieder» aus `../../models/helpers.md`.
- Dieses Epic löst die zurückgestellten Szenarien **3a** und **3b** aus [Natürliche_Personen_verwalten](../2_doing/Natürliche_Personen_verwalten.md) (Helfer ohne Geburtsdatum, Mindestalter) ab — siehe «Abhängigkeiten».

## 🧩 Begriffe

| Begriff        | Bedeutung                                                                                  |
|----------------|--------------------------------------------------------------------------------------------|
| **Einsatzart** | Vorlage einer Aufgabe: Bezeichnung, Startoffset, Dauer, Voraussetzungen (z. B. «Spielsekretär») |
| **Anlassart**  | Vorlage eines Anlasses: welche Einsatzarten in welcher Anzahl nötig sind (z. B. «Heimspiel NLB») |
| **Anlass**     | Konkreter Termin mit Datum, Start- und Endzeit (z. B. «Heimspiel NLB vom 14.03.2027»)      |
| **Schicht**    | Zeitabschnitt eines Anlasses; ein Anlass hat 1..n Schichten mit eigener Start- und Endzeit |
| **Einsatz**    | Konkreter Platz in einer Schicht, den genau ein Helfer übernimmt                           |
| **Gutschrift** | Die Spielerin, der der geleistete Einsatz als Pflichteinsatz angerechnet wird (beliebig wählbar) |

## 📏 Grundregeln (gelten für alle Sub-Stories)

1. Die **Helferkoordinatorin** pflegt Einsatzarten, Anlassarten, Anlässe und Pflichteinsätze. Admin und Geschäftsstelle dürfen dasselbe.
2. Einsätze werden beim Zuweisen der Anlassart zum Anlass **kopiert** (instanziiert). Spätere Änderungen an Anlassart oder Einsatzart wirken **nicht** auf bereits erfasste Anlässe zurück.
3. Hat ein Anlass mehr als eine Schicht, wird der Einsatzbestand der Anlassart **pro Schicht** kopiert. Jede Schicht hat eine eigene Start- und Endzeit.
4. Die Voraussetzung **Gruppe** einer Einsatzart ist ein **harter Block** (Reglement): Wer nicht Mitglied der geforderten Gruppe ist, kann den Einsatz nicht übernehmen.
5. Das **Mindestalter** ist **kein harter Block**: Ist der Helfer zu jung, wird er darauf hingewiesen und muss eine **Vertretung namentlich** erfassen, die den Einsatz an seiner Stelle mit dem geforderten Alter übernimmt.
6. Fehlt das **Geburtsdatum**, gilt die Person **immer als «zu jung»**.
7. Ein Helfer meldet sich **nur in eigenem Namen** an (Entscheid aus `../../sprints/sprint2.md`). Die **Gutschrift** kann zu Gunsten **jeder** Spielerin erfolgen, nicht nur des eigenen Kindes.
8. Die Anzahl **Pflichteinsätze** wird **pro Saison und Team** festgelegt und gilt für alle Spielerinnen des Teams. Sie kann **pro Spielerin überschrieben** werden (0 = Befreiung); die Überschreibung hat Vorrang.
9. **Jeder angemeldete Benutzer** sieht pro Anlass die offenen und die abgedeckten Einsätze.
10. Bei **Spielerinnen** sind in der Kommunikation immer auch deren **Erziehungsberechtigte** eingeschlossen.

## 🧩 Zugehörige User Stories

- [ ] [Einsatzarten definieren](Einsatzarten_definieren.md) — Vorlagen für die einzelnen Aufgaben inkl. Voraussetzungen
- [ ] [Anlassarten definieren](Anlassarten_definieren.md) — welche Einsatzarten in welcher Anzahl zu einer Anlassart gehören
- [ ] [Anlass erfassen und Einsätze generieren](Anlass_erfassen_und_Einsaetze_generieren.md) — Anlass, Schichten und das Kopieren der Einsätze
- [ ] [Für einen Einsatz anmelden](Fuer_Einsatz_anmelden.md) — Anmeldung, Gruppenvoraussetzung, Mindestalter und Vertretung
- [ ] [Einsätze pro Anlass anzeigen](Einsaetze_pro_Anlass_anzeigen.md) — offene/abgedeckte Einsätze und die Statistik
- [ ] [Pflichteinsätze festlegen](Pflichteinsaetze_festlegen.md) — Anzahl pro Saison und Team, Überschreibung pro Spielerin, Stand pro Spielerin
- [ ] [Helfereinsätze ausschreiben](Helfereinsaetze_ausschreiben.md) — E-Mail pro Anlass mit drei Empfängermodi

## ✅ Epic ist abgeschlossen, wenn

- [ ] alle zugehörigen User Stories erledigt sind
- [ ] die Grundregeln 1–10 in allen Stories eingehalten werden
- [ ] die Szenarien 3a und 3b von «Natürliche Personen verwalten» abgelöst und angepasst sind
- [ ] die offenen Fragen «mehrere Schichten» und «Abgleich Pflichteinsätze» in `../../models/helpers.md` nachgeführt sind

## 🔗 Abhängigkeiten

| Abhängigkeit | Woher | Bemerkung |
|---|---|---|
| Rolle **Helferkoordinatorin** | neu | In `../../Clubadmin.md` (Berechtigungen) und in [Benutzerrollen_zuweisen](../2_doing/Benutzerrollen_zuweisen.md) (Szenario 4a, Enum `helper_coordinator`) beschrieben, noch nicht umgesetzt |
| Rollen **Spielerin** und **Eltern/Helfer** | [Benutzerrollen_zuweisen](../2_doing/Benutzerrollen_zuweisen.md) | In `../../sprints/sprint2.md` noch unter «Offene Punkte» |
| Spiele und Trainings pro Team | [Trainings_erstellen](../3_done/Trainings_erstellen.md), [Matches_aus_Verbandsspielplan_importieren](Matches_aus_Verbandsspielplan_importieren.md) | Grundlage der Konfliktprüfung in «Helfereinsätze ausschreiben» |
| E-Mail-Versand | offen | Laut `../../sprints/sprint1.md` ist bisher nur die **Empfängerliste** umgesetzt, der Versand folgt mit einer eigenen Story |
| Geburtsdatum / Erziehungsberechtigte | [Natürliche_Personen_verwalten](../2_doing/Natürliche_Personen_verwalten.md) | Umgesetzt |

## 🛠️ Nötige Modelländerungen in `../../models/helpers.md`

1. **Anlass:** `Anspielzeit` wird ersetzt durch `Startzeit` und `Endzeit`; neu `Anzahl Schichten`.
2. **Schicht:** neue Klasse zwischen Anlass und Einsatz (`Nummer`, `Startzeit`, `Endzeit`).
3. **Einsatz:** wird als **Kopie** der Einsatzart geführt (Bezeichnung, Startzeit, Dauer, Beschreibung, Mindestalter, Gruppe als Snapshot); neu `Vertretung` (Name, Telefon) und `Status`.
4. **Einsatzart:** `Startoffset` rechnet gegen die **Startzeit der Schicht** (bisher «gegenüber Anspielzeit»).
5. **Pflichteinsätze:** neue Zuordnung Anzahl pro **Saison und Team**, plus Überschreibung pro **Saison und Spielerin** (mit Grund).

## 🚫 Nicht im Umfang (Out of Scope)

- Helfer durch die Koordinatorin **zuteilen** (es gilt Selbstanmeldung; eine Zuteilung kann später kommen)
- Tausch oder Abgabe eines übernommenen Einsatzes an eine andere Person
- Abrechnung, Entschädigung oder Bussen für nicht geleistete Pflichteinsätze
- Erinnerungen und Push-Benachrichtigungen vor dem Einsatz
- Übernahme der Einsätze aus der Vorsaison
- Anwesenheitskontrolle (ob der Einsatz tatsächlich geleistet wurde)

## ❓ Offene Fragen

- Zählt ein Einsatz als geleistet, sobald er angemeldet ist, oder braucht es eine Bestätigung nach dem Anlass?
- Wie werden Einsätze von Helfern **ohne** Gutschrift an ein Teammitglied gezählt (z. B. Funktionäre, Alumni)?
- Darf sich eine Person für mehrere Einsätze derselben Schicht anmelden?
- Was passiert mit bereits angemeldeten Einsätzen, wenn ein Anlass abgesagt oder die Anzahl Schichten reduziert wird?
