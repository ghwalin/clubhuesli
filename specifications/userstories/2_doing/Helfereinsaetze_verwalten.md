---
name: 📗 Helfereinsätze verwalten
about: Epic für Einsatzarten, Anlassarten, Anlässe mit Schichten, die Anmeldung von Helfern und die Ausschreibung
title: "[Epic] Helfereinsätze verwalten"
labels: ["epic"]
assignees: []
---

> **Status (Sprint 4):** Weitgehend umgesetzt: sechs der sieben Sub-Stories sind erledigt, bei «Helfereinsätze ausschreiben» fehlen noch die Szenarien 4c, 12c und 18. Alle Fragen sind geklärt.

## 📖 EPIC: Helfereinsätze verwalten

**Als** Helferkoordinatorin
**möchte ich** die Helfereinsätze für alle Anlässe planen, ausschreiben und nachverfolgen,
**damit** jeder Anlass genügend Helfer hat und die Pflichteinsätze der Teams erfüllt werden.

## 🧭 Kontext & Hintergrund

- Grundlage: `../../models/helpers.md` (Anlass, Einsatz, Einsatzart, Anlassart)
- Angrenzend: `../../models/teamplan.md` (Spiele und Trainings der Teams — Grundlage der Konfliktprüfung), `../../models/groups.md` (Gruppen als Voraussetzung, Teams), `../../models/season.md` (Pflichteinsätze pro Saison), `../../models/people.md` (Geburtsdatum, Erziehungsberechtigte)
- Heute werden Helfereinsätze ausserhalb der Applikation koordiniert (Listen, E-Mail, Chat). Niemand hat den Überblick, welche Einsätze noch offen sind und wer seine Pflichteinsätze schon geleistet hat.
- Dieses Epic löst die offene Frage «Anlässe mit mehreren Schichten (Tagesrunde, Trophy, …)» und «Abgleich mit Anzahl Pflichteinsätze der Teammitglieder» aus `../../models/helpers.md`.
- Dieses Epic löst die zurückgestellten Szenarien **3a** und **3b** aus [Natürliche_Personen_verwalten](../3_done/Natürliche_Personen_verwalten.md) (Helfer ohne Geburtsdatum, Mindestalter) ab — siehe «Abhängigkeiten».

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

1. Die **Helferkoordinatorin** pflegt Einsatzarten, Anlassarten, Anlässe und Pflichteinsätze. Der **Admin** darf dasselbe. Die **Geschäftsstelle** hat bei den Helfereinsätzen **keine besonderen Rechte** und wird wie ein normaler Benutzer behandelt.
   - **Spielerin** ist keine Rolle: sie ergibt sich aus der Teammitgliedschaft (`PLAYER`) in der aktuellen Saison. **Eltern, Freunde, Partner, Geschwister** sind einfach Benutzer. **Helferkoordinatorin** ist eine eigene Rolle (`helper_coordinator`) mit den Rechten für die Verwaltung der Helfereinsätze, clubweit und ohne Bezug.
2. Einsätze werden beim Zuweisen der Anlassart zum Anlass **kopiert** (instanziiert). Spätere Änderungen an Anlassart oder Einsatzart wirken **nicht** auf bereits erfasste Anlässe zurück.
3. Hat ein Anlass mehr als eine Schicht, wird der Einsatzbestand der Anlassart **pro Schicht** kopiert. Jede Schicht hat eine eigene Start- und Endzeit.
4. Die Voraussetzung **Gruppen** einer Einsatzart ist ein **harter Block** (Reglement): Wer in keiner der geforderten Gruppen Mitglied ist (ODER-Verknüpfung, transitiv), kann den Einsatz nicht übernehmen. Ohne Gruppe darf jede Person.
5. Das **Mindestalter** ist **kein harter Block**: Ist der Helfer zu jung, erscheint die Warnung «Für diesen Einsatz musst du mindestens xx Jahre alt sein. Akzeptiere nur, wenn ein Freund oder Familienmitglied den Einsatz für dich übernimmt», und er muss eine **Vertretung namentlich** erfassen. Das System prüft die Vertretung nicht; der Helfer **bestätigt** ihre Voraussetzungen.
6. Fehlt das **Geburtsdatum**, gilt die Person **immer als «zu jung»**.
7. Ein Helfer meldet sich **nur in eigenem Namen** an (Entscheid aus `../../sprints/sprint2.md`). Die **Gutschrift** kann zu Gunsten **jeder** Spielerin erfolgen, nicht nur des eigenen Kindes.
8. Die Anzahl **Pflichteinsätze** wird **pro Saison und Team** festgelegt und gilt für alle Spielerinnen des Teams. Sie kann **pro Spielerin überschrieben** werden (0 = Befreiung); die Überschreibung hat Vorrang.
9. **Jeder angemeldete Benutzer** sieht pro Anlass die offenen und die abgedeckten Einsätze.
10. Bei **Spielerinnen** sind in der Kommunikation immer auch deren **Erziehungsberechtigte** eingeschlossen.
11. Eine Person kann sich für **mehrere Einsätze** anmelden, auch für überlappende oder gleichzeitige Schichten. Bei Überlappung erscheint eine **Warnung**, keine Sperre.
12. Es gibt **keinen Anmeldeschluss**: Die Anmeldung ist bis zum **Ende der Schicht** möglich. Selbst zurückziehen kann sich der Helfer bis **10 Tage vor Schichtbeginn**; danach muss er die Koordinatorin kontaktieren. Die Koordinatorin darf Einträge jederzeit einfügen, ändern und löschen.
13. Ein Einsatz hat den Status **offen**, **angemeldet**, **geleistet** oder **nicht erschienen**. Er zählt erst als **geleistet**, wenn der Anlass vorbei ist: Angemeldete Einsätze eines vergangenen Anlasses gelten **nach 7 Tagen automatisch als geleistet**, solange die Koordinatorin sie nicht auf «nicht erschienen» setzt. Die Pflichteinsatz-Bilanz zählt nur **geleistete** Einsätze; angemeldete werden als «geplant» separat angezeigt.
14. Einsätze von Helfern **ohne Gutschrift** (z. B. Funktionäre, Alumni) füllen die Besetzung, zählen aber für keine Bilanz. Sie erscheinen als eigene Zahl «Einsätze ohne Gutschrift» pro Saison. Hilft ein Teammitglied für sich selbst, ist die Gutschrift mit ihm vorbelegt.
15. Wird ein **Anlass abgesagt** oder die **Anzahl Schichten/Plätze reduziert**, werden die betroffenen Helfer informiert; die Einsätze verfallen und zählen weder als geplant noch als geleistet. Ein Anlass wird abgesagt (Status), nicht gelöscht.
16. Die **Gutschrift** kann der Helfer bis zum Anlass selbst ändern; danach nur die Koordinatorin, mit Protokoll (Datum, Person).
## 🧩 Zugehörige User Stories

- [x] [Einsatzarten definieren](../3_done/Einsatzarten_definieren.md) — Vorlagen für die einzelnen Aufgaben inkl. Voraussetzungen
- [x] [Anlassarten definieren](../3_done/Anlassarten_definieren.md) — welche Einsatzarten in welcher Anzahl zu einer Anlassart gehören
- [x] [Anlass erfassen und Einsätze generieren](../3_done/Anlass_erfassen_und_Einsaetze_generieren.md) — Anlass, Schichten und das Kopieren der Einsätze
- [x] [Für einen Einsatz anmelden](../3_done/Fuer_Einsatz_anmelden.md) — Anmeldung, Gruppenvoraussetzung, Mindestalter und Vertretung
- [x] [Einsätze pro Anlass anzeigen](../3_done/Einsaetze_pro_Anlass_anzeigen.md) — offene/abgedeckte Einsätze und die Statistik
- [x] [Pflichteinsätze festlegen](../3_done/Pflichteinsaetze_festlegen.md) — Anzahl pro Saison und Team, Überschreibung pro Spielerin, Stand pro Spielerin
- [x] [Helfereinsätze ausschreiben](../3_done/Helfereinsaetze_ausschreiben.md) — E-Mail pro Anlass an Spielerinnen mit offenen Pflichteinsätzen, optional an weitere Empfängergruppen (Spielerinnen mit genügend Einsätzen, Coaches, sonstige Helfer)

## ✅ Epic ist abgeschlossen, wenn

- [x] alle zugehörigen User Stories erledigt sind
- [ ] die Grundregeln 1–16 in allen Stories eingehalten werden
- [x] die Szenarien 3a und 3b von «Natürliche Personen verwalten» abgelöst und angepasst sind
- [ ] die offenen Fragen «mehrere Schichten» und «Abgleich Pflichteinsätze» in `../../models/helpers.md` nachgeführt sind

## 🔗 Abhängigkeiten

| Abhängigkeit | Woher | Bemerkung |
|---|---|---|
| Rolle **Helferkoordinatorin** | neu | In `../../Clubadmin.md` (Berechtigungen) und in [Benutzerrollen_zuweisen](../2_doing/Benutzerrollen_zuweisen.md) (Szenario 4a, Enum `helper_coordinator`) beschrieben, noch nicht umgesetzt |
| **Spielerin** (aus der Teammitgliedschaft der Saison) | [Mitglied_einem_Team_zuordnen](../3_done/Mitglied_einem_Team_zuordnen.md) | Keine Rolle; umgesetzt. Eltern und Freunde brauchen keine Rolle, nur ein Konto (Basiszugang inkl. Helfereinsätze) |
| Spiele und Trainings pro Team | [Trainings_erstellen](../3_done/Trainings_erstellen.md), [Matches_aus_Verbandsspielplan_importieren](../1_open/Matches_aus_Verbandsspielplan_importieren.md) | Grundlage der Konfliktprüfung in «Helfereinsätze ausschreiben» |
| E-Mail-Versand | offen | Laut `../../sprints/sprint1.md` ist bisher nur die **Empfängerliste** umgesetzt, der Versand folgt mit einer eigenen Story |
| Geburtsdatum / Erziehungsberechtigte | [Natürliche_Personen_verwalten](../3_done/Natürliche_Personen_verwalten.md) | Umgesetzt |

## 🛠️ Nötige Modelländerungen in `../../models/helpers.md`

1. **Anlass:** `Anspielzeit` wird ersetzt durch `Startzeit` und `Endzeit`; neu `Anzahl Schichten`.
2. **Schicht:** neue Klasse zwischen Anlass und Einsatz (`Nummer`, `Startzeit`, `Endzeit`).
3. **Einsatz:** wird als **Kopie** der Einsatzart geführt (Bezeichnung, Startzeit, Dauer, Beschreibung, Info-URL, Mindestalter, Gruppen als Snapshot); neu `Vertretung` (Name, Telefon, Bestätigung) und `Status` (offen / angemeldet / geleistet / nicht erschienen).
3a. **Einsatzart:** `Beschreibung` (Text, max. 500 Zeichen) und `Info-URL`; `Gruppe` wird zur Liste `Gruppen` (ODER).
3b. **Anlass:** Status aktiv / abgesagt; optionale Verknüpfung mit 0..n Spielen aus dem Teamplan.
4. **Einsatzart:** `Startoffset` rechnet gegen die **Startzeit der Schicht** (bisher «gegenüber Anspielzeit»).
5. **Pflichteinsätze:** neue Zuordnung Anzahl pro **Saison und Team**, plus Überschreibung pro **Saison und Spielerin** (mit Grund).

## 🚫 Nicht im Umfang (Out of Scope)

- Helfer durch die Koordinatorin **zuteilen** (es gilt Selbstanmeldung; eine Zuteilung kann später kommen)
- Tausch oder Abgabe eines übernommenen Einsatzes an eine andere Person
- Abrechnung, Entschädigung oder Bussen für nicht geleistete Pflichteinsätze
- Erinnerungen und Push-Benachrichtigungen vor dem Einsatz
- Übernahme der Einsätze aus der Vorsaison
- Detaillierte Anwesenheitskontrolle (Zeiterfassung); es genügt der Status geleistet / nicht erschienen
- Strafen oder Bussen bei «nicht erschienen» oder kurzfristiger Abmeldung

## ❓ Offene Fragen

Keine.
