# Teamplanning: Classes and Attributes
## Anlass
### Attribute
- Team (Beziehung zu Gruppe)
- Bezeichnung
- Datum und Uhrzeit
  - Start
  - Ende
  - An/Abmeldefrist
- Bemerkungen
- Status (aktiv, inaktiv)

Ein Spiel kann mit einem **Helferanlass** verknüpft sein (siehe `helpers.md`); ein Spiel gehört zu höchstens einem Helferanlass. Spiele und Trainings sind zudem die Grundlage der Konfliktprüfung bei der Ausschreibung und der Anlassliste: Es zählen Teilnahmen mit Status *Zusage* oder *Offen* (keine Antwort), eine *Absage* nicht.

## Teilnahme
### Attribut
- Spielerin (Beziehung zu Teammitglied)
- Status (Offen, Zusage, Absage)
- Bemerkung