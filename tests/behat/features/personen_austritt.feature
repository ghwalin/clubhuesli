# language: de
Funktionalität: Austritt aus dem Verein und Personen in Gruppen
  Der Austritt aus dem Verein beendet alle Gruppenmitgliedschaften der Person auf das
  Ende der aktuellen Saison (Szenarien 8, 8a und 8b von «Natürliche Personen verwalten»
  sowie 6a von «Juristische Personen verwalten»).

  Grundlage:
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U18" der Art TEAM ist erfasst
    Und die Gruppe "Passivmitglied" der Art OTHER ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL        |
      | teamMember | true           |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | birthDate  | vor 22 Jahren  |
      | email      | anna@muster.ch |

  Szenario: Szenario 8 – Austritt aus dem Verein
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Passivmitglied" zugeordnet
    Wenn ich bei "Anna Muster" den Austritt aus dem Verein wähle und die Sicherheitsabfrage bestätige
    Dann wird gespeichert
    Und hat die Zuordnung von "Anna Muster" zur Gruppe "U18" in der Saison "Aktuell" das Austrittsdatum Saisonende
    Und hat die Zuordnung von "Anna Muster" zur Gruppe "Passivmitglied" in der Saison "Aktuell" das Austrittsdatum Saisonende
    Und ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "U18"
    Und erscheint "Anna Muster" in der Personenliste

  Szenario: Szenario 8a – Austritt aus dem Verein mit bereits erfasstem Teamaustritt
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Passivmitglied" zugeordnet
    Und ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Aktuell" das Austrittsdatum heute erfasse
    Wenn ich bei "Anna Muster" den Austritt aus dem Verein wähle und die Sicherheitsabfrage bestätige
    Dann hat die Zuordnung von "Anna Muster" zur Gruppe "U18" in der Saison "Aktuell" das Austrittsdatum heute
    Und hat die Zuordnung von "Anna Muster" zur Gruppe "Passivmitglied" in der Saison "Aktuell" das Austrittsdatum Saisonende

  Szenario: Szenario 8b – Austritt aus dem Verein mit Mitgliedschaften in künftigen Saisons
    Angenommen die künftige Saison "Nächste" ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Und "Anna Muster" ist in der Saison "Nächste" der Gruppe "U18" zugeordnet als PLAYER
    Wenn ich bei "Anna Muster" den Austritt aus dem Verein wähle und die Sicherheitsabfrage bestätige
    Dann besteht die Zuordnung von "Anna Muster" zur Gruppe "U18" in der Saison "Nächste" nicht
    Und besteht die Zuordnung von "Anna Muster" zur Gruppe "U18" in der Saison "Aktuell"

  Szenario: Szenario 11 – Spielerin und Coach in einem Datensatz
    Angenommen die Gruppe "U12" der Art TEAM ist erfasst
    Wenn ich "Anna Muster" der Gruppe "U18" für die Saison "Aktuell" zuordne als PLAYER
    Und ich "Anna Muster" der Gruppe "U12" für die Saison "Aktuell" zuordne als COACH
    Dann wird gespeichert
    Und gibt es für "Anna Muster" genau 1 Personen-Datensatz
    Wenn ich bei "Anna Muster" folgende Daten speichere:
      | personType | NATURAL        |
      | teamMember | true           |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | birthDate  | vor 22 Jahren  |
      | email      | neu@muster.ch  |
    Dann wird die Person gespeichert
    Und ist das Feld "email" auf "neu@muster.ch" gesetzt
