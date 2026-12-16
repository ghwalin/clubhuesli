# Sprint 4
## Dauer
4.1.2027 - 17.1.2027

## User Stories
* [Helfereinsaetze_verwalten](../userstories/2_doing/Helfereinsaetze_verwalten.md) *(Epic)*
  * Grundregeln 1–16: Rollen, Kopieren der Einsätze, Gruppen (ODER) als harter Block, Mindestalter als Warnung, Mehrfachanmeldung mit Warnung, Anmeldung bis Schichtende, Status der Einsätze, Absage von Anlässen
* [Einsatzarten_definieren](../userstories/2_doing/Einsatzarten_definieren.md)
  * Vorlage einer Aufgabe: Startoffset, Dauer, Beschreibung (Text, max. 500 Zeichen) und Info-URL, Mindestalter, mehrere Gruppen (ODER)
* [Anlassarten_definieren](../userstories/2_doing/Anlassarten_definieren.md)
  * Vorlage eines Anlasses mit Einsatzarten und Anzahl (= Sollbesetzung); Duplizieren statt Ableiten
* [Anlass_erfassen_und_Einsaetze_generieren](../userstories/2_doing/Anlass_erfassen_und_Einsaetze_generieren.md)
  * Anlass mit 1..n Schichten, Einsätze als Kopie, optionale Verknüpfung mit Spielen, Absage mit Benachrichtigung, überlappende Schichten erlaubt
* [Fuer_Einsatz_anmelden](../userstories/2_doing/Fuer_Einsatz_anmelden.md)
  * Anmeldung bis Schichtende, Gutschrift an jede Spielerin, Vertretung mit Bestätigung, Selbstabmeldung bis 10 Tage vor Schichtbeginn
* [Einsaetze_pro_Anlass_anzeigen](../userstories/2_doing/Einsaetze_pro_Anlass_anzeigen.md)
  * Anlassliste ohne Kollisionen mit eigenen Spielen/Trainings; Namen der Helfer nur für Koordinatorin und Admin; Statistik und Druckansicht
* [Pflichteinsaetze_festlegen](../userstories/2_doing/Pflichteinsaetze_festlegen.md)
  * Anzahl pro Saison und Team, individuelles Soll pro Spielerin, Bilanz «Pflicht / geleistet / geplant / offen»
* [Helfereinsaetze_ausschreiben](../userstories/2_doing/Helfereinsaetze_ausschreiben.md)
  * Drei Empfängermodi, Konfliktprüfung, Mindestabstand 24 Stunden, optionale Kopie an Coaches, Erinnerung an die Koordinatorin 7 Tage vor dem Anlass

## Abhängigkeiten
* **Einsatzarten** vor **Anlassarten** vor **Anlass erfassen** vor **Für Einsatz anmelden**: Jede Story baut auf der vorherigen auf.
* **Einsätze pro Anlass anzeigen** und **Pflichteinsätze festlegen** brauchen angemeldete Einsätze (Anmeldung) und den Status der Einsätze.
* **Helfereinsätze ausschreiben** braucht die Pflichteinsatz-Berechnung (Modus 1) und die Konfliktprüfung gegen Spiele und Trainings aus [Sprint 3](sprint3.md).
* Die Rolle **Helferkoordinatorin** aus [Benutzerrollen_zuweisen](../userstories/2_doing/Benutzerrollen_zuweisen.md) ist noch nicht umgesetzt und Voraussetzung. Spielerin ist keine Rolle (Teammitgliedschaft), Eltern und Freunde sind normale Benutzer; der Basiszugang wird um die Helfereinsätze erweitert.

## Datenmodell
Siehe sprint4_Modell.md *(wird im Sprint erstellt; Änderungen gegenüber [Sprint 3](sprint3_Modell.md))*. Die nötigen Änderungen an `models/helpers.md` stehen im Epic.

## Zurückgestellt (späterer Sprint)
* Der eigentliche **E-Mail-Versand** (Ausschreibung, Absage, Erinnerung): Bis zur Versand-Story genügen Empfängerliste und Vorschau
* Export als CSV/PDF, Serienanlässe, Import aus dem Verbandsspielplan
* Tausch von Einsätzen, Warteliste, Zeiterfassung, Bussen, Pflichteinsätze für Coaches und Funktionäre, Familien-Bilanz

## Entscheide (Defaults)
* Sprint-Dauer 4.1.2027 – 17.1.2027 *(angenommen im Anschluss an Sprint 3; bitte prüfen)*.
* Ein Einsatz hat die Stati offen / angemeldet / geleistet / nicht erschienen; er gilt 7 Tage nach dem Anlass automatisch als geleistet.
* Die Anmeldung ist bis Schichtende möglich, es gibt keinen Anmeldeschluss; Selbstabmeldung bis 10 Tage vor Schichtbeginn.
* Mehrfachanmeldung ist erlaubt; bei Überlappung gibt es eine Warnung, keine Sperre.
* Gruppenvoraussetzung: mehrere Gruppen mit ODER, harter Block. Mindestalter: Warnung, Vertretung als Name mit Bestätigung.
* Rollen: Spielerin (Teammitgliedschaft) und Eltern/Freunde (normale Benutzer) sind keine Rollen; nur die Helferkoordinatorin ist eine eigene Rolle. Die Geschäftsstelle hat bei den Helfereinsätzen keine besonderen Rechte.
* Namen der Helfer sehen nur Helferkoordinatorin und Admin; alle anderen sehen offen/abgedeckt und ihre eigenen Einsätze.
* Pflichteinsätze nur für Spielerinnen und Spieler, ganze Einsätze, individuelles Soll pro Spielerin.

## Offene Punkte
* E-Mail-Versand ist noch nicht umgesetzt (siehe Zurückgestellt).
* Rolle Helferkoordinatorin ist noch nicht umgesetzt; der Basiszugang muss um die Helfereinsätze erweitert werden.
* `models/helpers.md`, `models/people.md` und `Clubadmin.md` sind noch an die Entscheide anzupassen.
