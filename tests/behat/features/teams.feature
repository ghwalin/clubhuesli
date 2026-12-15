# language: de
Funktionalität: Teammitglieder zuordnen, anzeigen, korrigieren und austreten lassen
  Als Geschäftsführer möchte ich Teammitglieder pro Saison einem Team zuordnen, die
  Teamlisten einsehen, Zuordnungen korrigieren und Austritte erfassen.
  (Stories «Mitglied einem Team zuordnen», «Teammitglieder anzeigen»,
  «Teamzugehörigkeit korrigieren» und «Austritt aus Team erfassen»)

  Grundlage:
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Und die vergangene Saison "Vorjahr" ist erfasst
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die künftige Saison "Nächste" ist erfasst
    Und die Gruppe "U18" der Art TEAM ist erfasst
    Und die Gruppe "U12" der Art TEAM ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL        |
      | teamMember | true           |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | birthDate  | vor 22 Jahren  |
      | email      | anna@muster.ch |
    Und die Person ist erfasst:
      | personType | NATURAL        |
      | teamMember | true           |
      | firstName  | Lea            |
      | lastName   | Meier          |
      | birthDate  | vor 30 Jahren  |
      | email      | lea@meier.ch   |

  # === Mitglied einem Team zuordnen ======================================

  Szenario: Zuordnen – Szenario 1: Spielerin einem Team zuordnen
    Wenn ich "Anna Muster" der Gruppe "U18" für die Saison "Aktuell" zuordne als PLAYER
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name        | role      |
      | Anna Muster | Spielerin |

  Szenario: Zuordnen – Szenario 2: Coach einem Team zuordnen
    Wenn ich "Lea Meier" der Gruppe "U12" für die Saison "Aktuell" zuordne als COACH
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U12" für die Saison "Aktuell":
      | name      | role  |
      | Lea Meier | Coach |

  Szenario: Zuordnen – Szenario 3: Spielerin und Coach, nur ein Personen-Datensatz
    Angenommen "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Wenn ich "Lea Meier" der Gruppe "U12" für die Saison "Aktuell" zuordne als COACH
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name      | role      |
      | Lea Meier | Spielerin |
    Und zeigt die Mitgliederliste der Gruppe "U12" für die Saison "Aktuell":
      | name      | role  |
      | Lea Meier | Coach |
    Und gibt es für "Lea Meier" genau 1 Personen-Datensatz

  Szenario: Zuordnen – Szenario 4: Nur Teammitglieder
    Angenommen die Person ist erfasst:
      | personType | NATURAL         |
      | firstName  | Peter           |
      | lastName   | Muster          |
      | email      | peter@muster.ch |
    Wenn ich "Peter Muster" der Gruppe "U18" für die Saison "Aktuell" zuordne als PLAYER
    Dann wird nicht gespeichert und ich sehe die Meldung "Nur Teammitglieder können einem Team zugeordnet werden"

  Szenario: Zuordnen – Szenario 4b: Juristische Person
    Angenommen die Person ist erfasst:
      | personType       | LEGAL          |
      | name             | Muster AG      |
      | contactFirstName | Beat           |
      | contactLastName  | Keller         |
      | email            | info@muster.ch |
    Wenn ich "Muster AG" der Gruppe "U18" für die Saison "Aktuell" zuordne als PLAYER
    Dann wird nicht gespeichert und ich sehe die Meldung "Nur natürliche Personen können Mitglied eines Teams sein"

  Szenario: Zuordnen – Szenario 5: Keine doppelte Zuordnung
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Wenn ich "Anna Muster" der Gruppe "U18" für die Saison "Aktuell" zuordne als PLAYER
    Dann wird nicht gespeichert und ich sehe die Meldung "Anna Muster ist in dieser Saison bereits Spielerin in diesem Team"

  Szenario: Zuordnen – Szenario 6: Mehrere Saisons
    Angenommen "Anna Muster" ist in der Saison "Vorjahr" der Gruppe "U18" zugeordnet als PLAYER
    Wenn ich "Anna Muster" der Gruppe "U18" für die Saison "Aktuell" zuordne als PLAYER
    Dann wird gespeichert
    Und zeigen die Gruppen von "Anna Muster":
      | group | season  | role   |
      | U18   | Vorjahr | PLAYER |
      | U18   | Aktuell | PLAYER |

  Szenario: Zuordnen – Szenario 7: Zuordnung für eine künftige Saison
    Wenn ich "Anna Muster" der Gruppe "U18" für die Saison "Nächste" zuordne als PLAYER
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Nächste":
      | name        |
      | Anna Muster |
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell" keine Einträge

  Szenario: Zuordnen – Szenario 8: Funktion im Team erfassen
    Wenn ich "Lea Meier" der Gruppe "U12" für die Saison "Aktuell" zuordne mit:
      | role     | COACH     |
      | function | Headcoach |
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U12" für die Saison "Aktuell":
      | name      | role  | function  |
      | Lea Meier | Coach | Headcoach |

  Szenario: Zuordnen – Szenario 9: Ohne Funktion im Team
    Wenn ich "Anna Muster" der Gruppe "U18" für die Saison "Aktuell" zuordne als PLAYER
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name        | role      | function |
      | Anna Muster | Spielerin |          |

  Szenario: Zuordnen – Szenario 10: Inaktives Team
    Angenommen die Gruppe "U10" der Art TEAM ist erfasst
    Und ich die Gruppe "U10" auf inaktiv setze
    Wenn ich "Anna Muster" der Gruppe "U10" für die Saison "Aktuell" zuordne als PLAYER
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Gruppe ist inaktiv"
    Und zeigt die nach Art TEAM und Status ACTIVE gefilterte Gruppenliste genau "U18, U12"

  Szenario: Zuordnen – Szenario 11: Nur Gruppen der Art Team stehen zur Auswahl
    Angenommen die Gruppe "Materialverantwortliche" der Art FUNCTIONARY ist erfasst
    Dann zeigt die nach Art TEAM und Status ACTIVE gefilterte Gruppenliste genau "U18, U12"

  Szenario: Zuordnen – Szenario 12: Shirtnummer erfassen
    Wenn ich "Anna Muster" der Gruppe "U18" für die Saison "Aktuell" zuordne mit:
      | role        | PLAYER |
      | shirtNumber | 10     |
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name        | shirtNumber |
      | Anna Muster | 10          |

  Szenario: Zuordnen – Szenario 13: Ohne Shirtnummer
    Wenn ich "Anna Muster" der Gruppe "U18" für die Saison "Aktuell" zuordne als PLAYER
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name        | shirtNumber |
      | Anna Muster |             |

  Szenario: Zuordnen – Szenario 14: Gleiche Shirtnummer im Team wird nicht geprüft
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet mit:
      | role        | PLAYER |
      | shirtNumber | 10     |
    Wenn ich "Lea Meier" der Gruppe "U18" für die Saison "Aktuell" zuordne mit:
      | role        | PLAYER |
      | shirtNumber | 10     |
    Dann wird gespeichert

  Szenario: Zuordnen – Szenario 15: Shirtnummer nur bei Spielerinnen
    Wenn ich "Lea Meier" der Gruppe "U12" für die Saison "Aktuell" zuordne mit:
      | role        | COACH |
      | shirtNumber | 7     |
    Dann wird nicht gespeichert und ich sehe die Meldung "Eine Shirtnummer gibt es nur bei Spielerinnen"

  Szenario: Zuordnen – Szenario 16: Mitglied gehört automatisch zu Obergruppen
    Angenommen die Gruppe "Juniorinnen" der Art OTHER ist erfasst
    Und die Gruppe "U18" ist Untergruppe von "Juniorinnen"
    Und die Gruppe "U12" ist Untergruppe von "Juniorinnen"
    Wenn ich "Anna Muster" der Gruppe "U18" für die Saison "Aktuell" zuordne als PLAYER
    Und ich "Lea Meier" der Gruppe "U12" für die Saison "Aktuell" zuordne als COACH
    Dann ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "Juniorinnen"
    Und ist "Lea Meier" in der Saison "Aktuell" Mitglied der Gruppe "Juniorinnen"

  # === Teammitglieder anzeigen ===========================================

  Szenario: Anzeigen – Szenario 1: Aktuelle Teamliste, zuerst Coaches, dann Spielerinnen, je nach Nachname
    Angenommen die Person ist erfasst:
      | personType | NATURAL        |
      | teamMember | true           |
      | firstName  | Berta          |
      | lastName   | Albrecht       |
      | birthDate  | vor 20 Jahren  |
      | email      | berta@albrecht.ch |
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet mit:
      | role        | PLAYER |
      | shirtNumber | 10     |
    Und "Berta Albrecht" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet mit:
      | role        | PLAYER      |
      | function    | Torhüterin  |
      | shirtNumber | 1           |
    Und "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet mit:
      | role     | COACH     |
      | function | Headcoach |
    Dann zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name           | role      | function   | shirtNumber |
      | Lea Meier      | Coach     | Headcoach  |             |
      | Berta Albrecht | Spielerin | Torhüterin | 1           |
      | Anna Muster    | Spielerin |            | 10          |

  Szenario: Anzeigen – Szenario 2: Andere Saison anzeigen
    Angenommen "Anna Muster" ist in der Saison "Vorjahr" der Gruppe "U18" zugeordnet als PLAYER
    Und "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Dann zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Vorjahr":
      | name        |
      | Anna Muster |
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name      |
      | Lea Meier |

  Szenario: Anzeigen – Szenario 3: Ehemalige anzeigen
    Angenommen "Anna Muster" ist in der Saison "Vorjahr" der Gruppe "U18" zugeordnet als PLAYER
    Und "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Und ich bei "Lea Meier" in der Gruppe "U18" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Dann zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell" keine Einträge
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell" mit Ehemaligen:
      | name      | former | exitDate |
      | Lea Meier | ja     | gestern  |
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell" als Ehemalige aus anderen Saisons:
      | name        | seasons |
      | Anna Muster | Vorjahr |

  Szenario: Anzeigen – Szenario 4: Teams einer Person inklusive früherer Saisons
    Angenommen "Lea Meier" ist in der Saison "Vorjahr" der Gruppe "U18" zugeordnet als PLAYER
    Und "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Und "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U12" zugeordnet mit:
      | role     | COACH     |
      | function | Headcoach |
    Dann zeigen die Gruppen von "Lea Meier":
      | group | season  | role   | function  |
      | U18   | Vorjahr | PLAYER |           |
      | U18   | Aktuell | PLAYER |           |
      | U12   | Aktuell | COACH  | Headcoach |

  Szenario: Anzeigen – Szenario 5: Coach sieht nur eigene Teams
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich die Teamlisten aufrufe
    Dann sehe ich nur die Teamliste "U12"

  Szenario: Anzeigen – Szenario 5: Coach sieht die Mitglieder des eigenen Teams
    Angenommen "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U12" zugeordnet als PLAYER
    Und ich bin als Coach des Teams "U12" angemeldet
    Dann zeigt die Mitgliederliste der Gruppe "U12" für die Saison "Aktuell":
      | name         | role        |
      | Carla Coach  | Coach       |
      | Lea Meier    | Spielerin   |

  Szenario: Anzeigen – Szenario 5: Coach sieht die Mitglieder eines fremden Teams nicht
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Und ich bin als Coach des Teams "U12" angemeldet
    Wenn ich versuche, die Teamliste "U18" zu öffnen
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Anzeigen – Szenario 6: Mitglieder einer Obergruppe, jede Person nur einmal
    Angenommen die Gruppe "Juniorinnen" der Art OTHER ist erfasst
    Und die Gruppe "U18" ist Untergruppe von "Juniorinnen"
    Und die Gruppe "U12" ist Untergruppe von "Juniorinnen"
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Und "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Und "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U12" zugeordnet als COACH
    Dann zeigt die Mitgliederliste der Gruppe "Juniorinnen" für die Saison "Aktuell":
      | name        |
      | Lea Meier   |
      | Anna Muster |

  # === Teamzugehörigkeit korrigieren =====================================

  Szenario: Korrigieren – Szenario 1: Rolle ändern entfernt die Shirtnummer
    Angenommen "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U12" zugeordnet mit:
      | role        | PLAYER |
      | shirtNumber | 5      |
    Wenn ich bei "Lea Meier" in der Gruppe "U12" und der Saison "Aktuell" folgende Daten speichere:
      | role | COACH |
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U12" für die Saison "Aktuell":
      | name      | role  | shirtNumber |
      | Lea Meier | Coach |             |

  Szenario: Korrigieren – Szenario 2: Funktion im Team ändern
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet mit:
      | role     | PLAYER     |
      | function | Torhüterin |
    Wenn ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Aktuell" folgende Daten speichere:
      | function | Torhüterin, Captain |
    Dann zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name        | function            |
      | Anna Muster | Torhüterin, Captain |

  Szenario: Korrigieren – Szenario 3: Saison korrigieren
    Angenommen "Anna Muster" ist in der Saison "Vorjahr" der Gruppe "U18" zugeordnet als PLAYER
    Wenn ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Vorjahr" folgende Daten speichere:
      | season | Aktuell |
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name        |
      | Anna Muster |
    Und besteht die Zuordnung von "Anna Muster" zur Gruppe "U18" in der Saison "Vorjahr" nicht

  Szenario: Korrigieren – Szenario 4: Korrektur mit doppelter Zuordnung
    Angenommen "Anna Muster" ist in der Saison "Vorjahr" der Gruppe "U18" zugeordnet als PLAYER
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Wenn ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Vorjahr" folgende Daten speichere:
      | season | Aktuell |
    Dann wird nicht gespeichert und ich sehe die Meldung "Anna Muster ist in dieser Saison bereits Spielerin in diesem Team"

  Szenario: Korrigieren – Szenario 5: Shirtnummer ändern
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet mit:
      | role        | PLAYER |
      | shirtNumber | 10     |
    Wenn ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Aktuell" folgende Daten speichere:
      | shirtNumber | 7 |
    Dann zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name        | shirtNumber |
      | Anna Muster | 7           |

  Szenario: Korrigieren – Szenario 6: Austritt rückgängig machen
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Und ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Wenn ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Aktuell" folgende Daten speichere:
      | exitDate | - |
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name        | former |
      | Anna Muster | nein   |

  Szenario: Korrigieren – Szenario 7: Teamzugehörigkeit löschen
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U12" zugeordnet als PLAYER
    Wenn ich die Zuordnung von "Anna Muster" zur Gruppe "U12" in der Saison "Aktuell" lösche und die Warnung bestätige
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "U12" für die Saison "Aktuell" mit Ehemaligen keine Einträge
    Und besteht die Zuordnung von "Anna Muster" zur Gruppe "U12" in der Saison "Aktuell" nicht

  # === Austritt aus Team erfassen ========================================

  Szenario: Austritt – Szenario 1: Austritt auf Ende Saison durch fehlende Zuordnung
    Angenommen "Anna Muster" ist in der Saison "Vorjahr" der Gruppe "U18" zugeordnet als PLAYER
    Dann zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell" keine Einträge
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell" als Ehemalige aus anderen Saisons:
      | name        | seasons |
      | Anna Muster | Vorjahr |
    Und besteht die Zuordnung von "Anna Muster" zur Gruppe "U18" in der Saison "Vorjahr"

  Szenario: Austritt – Szenario 2: Austritt während der laufenden Saison
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Wenn ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Dann zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell" mit Ehemaligen:
      | name        | former | exitDate |
      | Anna Muster | ja     | gestern  |
    Und besteht die Zuordnung von "Anna Muster" zur Gruppe "U18" in der Saison "Aktuell"

  Szenario: Austritt – Szenario 3: Austrittsdatum ausserhalb der Saison
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Wenn ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Aktuell" das Austrittsdatum vor dem Saisonbeginn erfasse
    Dann wird nicht gespeichert und ich sehe die Meldung "Das Austrittsdatum muss innerhalb der Saison liegen"
    Wenn ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Aktuell" das Austrittsdatum nach dem Saisonende erfasse
    Dann wird nicht gespeichert und ich sehe die Meldung "Das Austrittsdatum muss innerhalb der Saison liegen"

  Szenario: Austritt – Szenario 4: Geplanter Austritt
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Wenn ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Aktuell" das Austrittsdatum morgen erfasse
    Dann zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name        | former | exitDate |
      | Anna Muster | nein   | morgen   |

  Szenario: Austritt – Szenario 5: Andere Teams bleiben unverändert
    Angenommen "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Und "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U12" zugeordnet als COACH
    Wenn ich bei "Lea Meier" in der Gruppe "U18" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Dann zeigt die Mitgliederliste der Gruppe "U12" für die Saison "Aktuell":
      | name      | role  | former |
      | Lea Meier | Coach | nein   |
    Und zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell" keine Einträge

  Szenario: Austritt – Szenario 6: Ehemalige gehören nicht zu den Empfängern der Team-E-Mails
    # Der E-Mail-Versand folgt in einem späteren Sprint; die Empfänger ergeben sich aus der
    # Teamliste ohne Ehemalige.
    Angenommen "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Und "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Wenn ich bei "Anna Muster" in der Gruppe "U18" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Dann zeigt die Mitgliederliste der Gruppe "U18" für die Saison "Aktuell":
      | name      |
      | Lea Meier |
