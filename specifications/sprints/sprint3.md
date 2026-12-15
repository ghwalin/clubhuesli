# Sprint 3
## Dauer
21.12.2026 - 3.1.2027

## User Stories
* [Teammitglieder_verwalten](../userstories/3_done/Teammitglieder_verwalten.md) *(Epic)*
  * **Umgesetzt:** Teammitglieder anzeigen (Szenario 5, Rolle Coach); die übrigen Stories des Epics waren schon fertig
  * Coach sieht die Mitglieder der **eigenen Teams** (Voraussetzung für Trainings und Teilnahme)
* [Trainings_erstellen](../userstories/2_doing/Trainings_erstellen.md) *(Trainings **und Matches**, umgesetzt)*
  * Coach erstellt, bearbeitet, sagt ab und **löscht** Trainings und Matches seines Teams (nur eigene Teams)
  * Matches werden von Hand erfasst (Gegner, Heim/Auswärts); Pflichtfelder und Zeitvalidierung, wöchentliche Wiederholung von Trainings als Serie
* [An_und_Abmeldung_für_Trainings_und_Matches](../userstories/2_doing/An_und_Abmeldung_für_Trainings_und_Matches.md) *(umgesetzt, ohne Aufgebot und Benachrichtigungen)*
  * Spieler/innen sehen die Termine ihres Teams und melden sich an oder mit Grund ab (bis zum Anmeldeschluss); bei Matches ohne Aufgebot melden sich alle frei an
  * Abmeldung nach Anmeldeschluss als «kurzfristig» (im Kalender markiert); Termine abgesagt oder vergangen: gesperrt
  * Verschobene Termine setzen den Status auf «offen» zurück; Abmeldung für einen Zeitraum
  * Abmeldegründe sehen nur die Coaches des Teams

## Abhängigkeiten
* **Trainings_erstellen** vor **An_und_Abmeldung**: Ohne Termine gibt es nichts anzumelden. Trainings und Matches teilen sich Struktur und Teilnahme (`art` bzw. `terminTyp`).
* **Teammitglieder anzeigen** und die **Rolle Coach** (Sprint 2) sind Voraussetzung für Trainings und die Berechtigungen «nur eigene Teams».

## Datenmodell
Siehe sprint3_Modell.md *(wird im Sprint erstellt; Änderungen gegenüber [Sprint 2](sprint2_Modell.md))*.

## Zurückgestellt (späterer Sprint)
* **Benachrichtigungen und E-Mail-Versand** (Trainings, Teilnahme): eigener Sprint
* **Teamkasse**: zurückgestellt, die Story wird noch vervollständigt (liegt wieder in `1_open`)
* Matches aus dem Verbandsspielplan importieren, Aufgebot (Szenario 6 der An- und Abmeldung)
* Erinnerungen an fehlende Antworten, Teilnahmeübersicht für Coaches, Anwesenheit erfassen

## Entscheide (Defaults)
* Sprint-Dauer 21.12.2026 – 3.1.2027.
* Trainings und Matches teilen sich die Tabelle `team_event` (`art`); Datum und Zeiten sind lokale Zeit (Europe/Zurich), nicht UTC. Bestehende Datenbanken: `database/migrate_events.sql`.
* Anmeldung: Tabellen `participation` und `absence` (`database/migrate_participation.sql`); «offen» = kein Eintrag; Verschieben setzt die Antworten zurück; `maxTeilnehmende` wird noch nicht durchgesetzt.
* Admin und Geschäftsstelle lesen jeden Kalender, nur ein Coach des Teams ändert Termine.
* Coach ist, wer in der aktuellen Saison `membership.role = 'COACH'` im Team hat.
* Der Status «offen» wird aus einem fehlenden Teilnahme-Eintrag abgeleitet.
* Änderung oder Löschen einer Serie betrifft nur den einzelnen Termin; nur wöchentliche Wiederholung; Ort als Freitext.
* Standard-Anmeldeschluss: 24 Stunden vor dem Start, vom Coach änderbar.
* Eltern melden Kinder noch nicht an (Prüfung «darf Person A für Person B handeln?» offen); Spieler/innen handeln nur für sich.
* Spieler/innen sehen nur die eigene Teilnahme und die Anzahl Anmeldungen; Abmeldegründe nur die Coaches des Teams.

## Offene Punkte
* Eltern: Dürfen Eltern ihre Kinder an- und abmelden (Rolle Elternteil, siehe Sprint 2)
* Weitere Wiederholungen, Änderungen an ganzen Serien, Ortsliste, Überschneidungen von Terminen (siehe Fragen in der Story)
* Teammitglieder_anzeigen (Story des Epics) ist umgesetzt und liegt in `3_done`
