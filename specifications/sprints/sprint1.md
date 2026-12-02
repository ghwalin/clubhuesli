# Sprint 1
## Dauer
20.11.2026 - 7.12.2026

## User Stories
* Natürliche_Personen_verwalten.md (ohne die unten zurückgestellten Szenarien; inkl. Szenarien 8, 8a, 8b: Austritt aus dem Verein)
* Adressen_verwalten.md
* Juristische_Personen_verwalten.md (wird von Adressen_verwalten, Szenario 3, vorausgesetzt)
* Minimaler Login für die Rollen Admin und Geschäftsstelle (Stub; keine eigene Story vorhanden, die volle Authentifizierung mit OAuth/Passkey folgt später)
* Saisons_verwalten
* Mitglied_einem_Team_zuordnen
* Teammitglieder_anzeigen
* Teammitglieder_verwalten
* Teamzugehörigkeit_korrigieren
* Austritt_aus_Team_erfassen
* Gruppen_verwalten (Epic)
  * Gruppe_erfassen_und_bearbeiten
  * Gruppe_deaktivieren_und_reaktivieren
  * Ober_und_Untergruppen_zuordnen
  * Gruppenhierarchie_anzeigen
* Gruppenzuordnungen_verwalten (Epic)
  * Person_einer_Gruppe_zuordnen
  * Austritt_aus_Gruppe_erfassen
  * Gruppenzuordnung_loeschen
  * Gruppenmitglieder_anzeigen

## Datenmodell
Siehe [sprint1_Modell.md](sprint1_Modell.md) (UML-Klassendiagramm und ERM).

## Zurückgestellt (späterer Sprint)
Diese Szenarien aus «Natürliche Personen verwalten» hängen von Einsätzen ab (nicht Teil von Sprint 1):

* Szenario 3a: Helfer ohne Geburtsdatum (benötigt Einsätze, `models/helpers.md`)
* Szenario 3b: Mindestalter für Helfer (benötigt Einsatzarten, `models/helpers.md`)

Einschränkungen in Sprint 1:
* Szenario 9 (Person löschen) entfernt die Person, ihre Beziehungen (Erziehungsberechtigte), die Adresse und ihre Gruppenmitgliedschaften; Teilnahmen und Helfereinsätze kommen mit den späteren Stories dazu.
* «Anzahl Helfereinsätze pro Saison» ist nicht Teil von Sprint 1 und wird später zusammen mit dem Helfer-Modell behandelt.

## Offene Punkte
* Berechtigungskonzept (AHV-Nummer nur für Admin und Geschäftsstelle sichtbar) als eigene Story planen.

## Umsetzungsstand (Stand 02.12.2026)
Alle Stories sind umgesetzt und mit Behat getestet; die Dateien liegen in `userstories/3_done`, ausser den folgenden mit offenen Szenarien (in `userstories/1_open`):

* Natürliche_Personen_verwalten: Szenarien 3a und 3b (Helfer; zurückgestellt, siehe oben)
* Gruppe_erfassen_und_bearbeiten: Szenario 5 (Coach/Spielerin ohne Berechtigung)
* Person_einer_Gruppe_zuordnen: Szenario 12 (dito)
* Gruppenzuordnung_loeschen: Szenario 7 (dito)
* Teammitglieder_anzeigen: Szenario 5 (Coach sieht nur eigene Teams)

Diese vier Szenarien brauchen die Benutzerrollen Coach und Spielerin (Sprint 2, [Benutzerrollen_zuweisen](../userstories/2_doing/Benutzerrollen_zuweisen.md)); die Behat-Szenarien sind mit `@nicht-umgesetzt` markiert und werden nicht ausgeführt. Der E-Mail-Versand (Austritt aus Team und Gruppe, jeweils Szenario 6 bzw. 8) ist als Empfängerliste umgesetzt; der Versand folgt mit einer eigenen Story.
