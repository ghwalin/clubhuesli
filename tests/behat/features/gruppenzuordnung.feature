# language: de
Funktionalität: Gruppenzuordnungen verwalten
  Als Geschäftsführer möchte ich natürliche und juristische Personen pro Saison
  Gruppen zuordnen.

  Grundlage:
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL          |
      | teamMember | true             |
      | firstName  | Anna             |
      | lastName   | Muster           |
      | birthDate  | vor 22 Jahren    |
      | email      | anna@muster.ch   |
    Und die Person ist erfasst:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Beat           |
      | contactLastName  | Keller         |
      | email            | info@jensen.ch |

  Szenario: Natürliche Person einer Gruppe zuordnen
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Wenn ich "Anna Muster" der Gruppe "Funktionäre" für die Saison "Aktuell" zuordne
    Dann wird gespeichert
    Und ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "Funktionäre"

  Szenario: Juristische Person einer Gruppe zuordnen
    Angenommen die Gruppe "Sponsoren" der Art OTHER ist erfasst
    Wenn ich "Jensen AG" der Gruppe "Sponsoren" für die Saison "Aktuell" zuordne
    Dann wird gespeichert
    Und ist "Jensen AG" in der Saison "Aktuell" Mitglied der Gruppe "Sponsoren"

  Szenario: Juristische Person nicht in einem Team
    Angenommen die Gruppe "U18" der Art TEAM ist erfasst
    Wenn ich "Jensen AG" der Gruppe "U18" für die Saison "Aktuell" zuordne als PLAYER
    Dann wird nicht gespeichert und ich sehe die Meldung "Nur natürliche Personen können Mitglied eines Teams sein"

  Szenario: Keine doppelte Zuordnung
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich "Anna Muster" der Gruppe "Funktionäre" für die Saison "Aktuell" zuordne
    Dann wird nicht gespeichert und ich sehe die Meldung "Anna Muster ist in dieser Saison bereits dieser Gruppe zugeordnet"

  Szenario: Keine Zuordnung zu einer inaktiven Gruppe
    Angenommen die Gruppe "Alt" der Art OTHER ist erfasst
    Und ich die Gruppe "Alt" auf inaktiv setze
    Wenn ich "Anna Muster" der Gruppe "Alt" für die Saison "Aktuell" zuordne
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Gruppe ist inaktiv"

  Szenario: Mitglied der Untergruppe gehört zur Obergruppe
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Wenn ich "Anna Muster" der Gruppe "Geschäftsführerin" für die Saison "Aktuell" zuordne
    Dann ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "Funktionärin"

  Szenario: Austrittsdatum ausserhalb der Saison
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich bei "Anna Muster" in der Gruppe "Funktionäre" und der Saison "Aktuell" das Austrittsdatum 1999-01-01 erfasse
    Dann wird nicht gespeichert und ich sehe die Meldung "Das Austrittsdatum muss innerhalb der Saison liegen"

  Szenario: Zuordnung löschen entfernt auch die Zugehörigkeit zur Obergruppe
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Geschäftsführerin" zugeordnet
    Wenn ich die Zuordnung von "Anna Muster" zur Gruppe "Geschäftsführerin" in der Saison "Aktuell" lösche und die Warnung bestätige
    Dann wird gespeichert
    Und ist "Anna Muster" in der Saison "Aktuell" nicht Mitglied der Gruppe "Funktionärin"

  Szenario: Zuordnung beenden und wieder aufnehmen
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich bei "Anna Muster" in der Gruppe "Funktionäre" und der Saison "Aktuell" das Austrittsdatum heute erfasse
    Dann ist die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Aktuell" beendet
    Wenn ich die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Aktuell" wieder aufnehme
    Dann wird gespeichert
    Und ist die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Aktuell" aktiv

  # --- Person einer Gruppe zuordnen ---------------------------------------

  Szenario: Zuordnen – Szenario 2c: Jede Person in Nicht-Team-Gruppen
    Angenommen die Gruppe "Helfer" der Art OTHER ist erfasst
    Wenn ich "Anna Muster" der Gruppe "Helfer" für die Saison "Aktuell" zuordne
    Dann wird gespeichert
    Wenn ich "Jensen AG" der Gruppe "Helfer" für die Saison "Aktuell" zuordne
    Dann wird gespeichert

  Szenario: Zuordnen – Szenario 3: Saison ist Pflicht, Vorgabe ist die aktuelle Saison
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Wenn ich "Anna Muster" der Gruppe "Funktionäre" ohne Saison zuordne
    Dann wird gespeichert
    Und ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "Funktionäre"

  Szenario: Zuordnen – Szenario 3: Ohne aktuelle Saison wird das Feld Saison markiert
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und alle Saisons sind gelöscht
    Wenn ich "Anna Muster" der Gruppe "Funktionäre" ohne Saison zuordne
    Dann wird nicht gespeichert
    Und wird das Feld "seasonId" markiert

  Szenario: Zuordnen – Szenario 4: Mehrere Saisons
    Angenommen die vergangene Saison "Vorjahr" ist erfasst
    Und die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Vorjahr" der Gruppe "Funktionäre" zugeordnet
    Wenn ich "Anna Muster" der Gruppe "Funktionäre" für die Saison "Aktuell" zuordne
    Dann wird gespeichert
    Und zeigen die Gruppen von "Anna Muster":
      | group       | season  |
      | Funktionäre | Vorjahr |
      | Funktionäre | Aktuell |

  Szenario: Zuordnen – Szenario 5: Künftige Saison gilt erst ab Saisonbeginn als aktuell
    Angenommen die künftige Saison "Nächste" ist erfasst
    Und die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Wenn ich "Anna Muster" der Gruppe "Funktionäre" für die Saison "Nächste" zuordne
    Dann wird gespeichert
    Und ist "Anna Muster" in der Saison "Nächste" Mitglied der Gruppe "Funktionäre"
    Und zeigt die Mitgliederliste der Gruppe "Funktionäre" für die Saison "Aktuell" keine Einträge

  Szenario: Zuordnen – Szenario 6: Mehrere Gruppen, ein Personen-Datensatz
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Helfer" der Art OTHER ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich "Anna Muster" der Gruppe "Helfer" für die Saison "Aktuell" zuordne
    Dann wird gespeichert
    Und ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "Funktionäre"
    Und ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "Helfer"
    Und gibt es für "Anna Muster" genau 1 Personen-Datensatz

  Szenario: Zuordnen – Szenario 9: Funktion erfassen
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Wenn ich "Anna Muster" der Gruppe "Funktionäre" für die Saison "Aktuell" zuordne mit:
      | function | Kassierin |
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "Funktionäre" für die Saison "Aktuell":
      | name        | function  |
      | Anna Muster | Kassierin |

  Szenario: Zuordnen – Szenario 9: Ohne Funktion wird ebenfalls gespeichert
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Wenn ich "Anna Muster" der Gruppe "Funktionäre" für die Saison "Aktuell" zuordne
    Dann wird gespeichert

  Szenario: Zuordnen – Szenario 10: Zugehörigkeit zu Obergruppen
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Wenn ich "Anna Muster" der Gruppe "Geschäftsführerin" für die Saison "Aktuell" zuordne
    Dann ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "Funktionärin"
    Und zeigen die Gruppen von "Anna Muster":
      | group        | season  | via               |
      | Funktionärin | Aktuell | Geschäftsführerin |

  Szenario: Zuordnen – Szenario 11: Direkte Zuordnung zur Obergruppe, Person erscheint nur einmal
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Geschäftsführerin" zugeordnet
    Wenn ich "Anna Muster" der Gruppe "Funktionärin" für die Saison "Aktuell" zuordne
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "Funktionärin" für die Saison "Aktuell":
      | name        | via |
      | Anna Muster |     |

  Szenario: Zuordnen – Szenario 12: Fehlende Berechtigung für Coach oder Spielerin
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und ich bin mit der Rolle Coach angemeldet
    Wenn ich "Anna Muster" der Gruppe "Funktionäre" für die Saison "Aktuell" zuordne
    Dann wird die Anfrage abgewiesen

  Szenario: Zuordnen – Szenario 12: Ohne Anmeldung keine Zuordnung
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und ich bin nicht angemeldet
    Wenn ich "Anna Muster" der Gruppe "Funktionäre" für die Saison "Aktuell" zuordne
    Dann wird die Anfrage abgewiesen

  # --- Austritt aus Gruppe erfassen ---------------------------------------

  Szenario: Austritt – Szenario 1: Austritt erfassen, Zuordnung bleibt erhalten
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich bei "Anna Muster" in der Gruppe "Funktionäre" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Dann wird gespeichert
    Und besteht die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Aktuell"
    Und zeigt die Mitgliederliste der Gruppe "Funktionäre" für die Saison "Aktuell" keine Einträge
    Und zeigt die Mitgliederliste der Gruppe "Funktionäre" für die Saison "Aktuell" mit Ehemaligen:
      | name        | former | exitDate |
      | Anna Muster | ja     | gestern  |

  Szenario: Austritt – Szenario 2: Juristische Person
    Angenommen die Gruppe "Sponsoren" der Art OTHER ist erfasst
    Und "Jensen AG" ist in der Saison "Aktuell" der Gruppe "Sponsoren" zugeordnet
    Wenn ich bei "Jensen AG" in der Gruppe "Sponsoren" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "Sponsoren" für die Saison "Aktuell" mit Ehemaligen:
      | name      | former |
      | Jensen AG | ja     |

  Szenario: Austritt – Szenario 3: Datum vor dem Saisonbeginn
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich bei "Anna Muster" in der Gruppe "Funktionäre" und der Saison "Aktuell" das Austrittsdatum vor dem Saisonbeginn erfasse
    Dann wird nicht gespeichert und ich sehe die Meldung "Das Austrittsdatum muss innerhalb der Saison liegen"

  Szenario: Austritt – Szenario 3: Datum nach dem Saisonende
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich bei "Anna Muster" in der Gruppe "Funktionäre" und der Saison "Aktuell" das Austrittsdatum nach dem Saisonende erfasse
    Dann wird nicht gespeichert und ich sehe die Meldung "Das Austrittsdatum muss innerhalb der Saison liegen"

  Szenario: Austritt – Szenario 4: Geplanter Austritt, Person bleibt bis zum Datum Mitglied
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich bei "Anna Muster" in der Gruppe "Funktionäre" und der Saison "Aktuell" das Austrittsdatum morgen erfasse
    Dann wird gespeichert
    Und zeigt die Mitgliederliste der Gruppe "Funktionäre" für die Saison "Aktuell":
      | name        | former | exitDate |
      | Anna Muster | nein   | morgen   |

  Szenario: Austritt – Szenario 4b: Austritt am heutigen Tag, Person ist bis und mit heute Mitglied
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich bei "Anna Muster" in der Gruppe "Funktionäre" und der Saison "Aktuell" das Austrittsdatum heute erfasse
    Dann zeigt die Mitgliederliste der Gruppe "Funktionäre" für die Saison "Aktuell":
      | name        | former |
      | Anna Muster | nein   |

  Szenario: Austritt – Szenario 5: Austritt rückgängig machen
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Und ich bei "Anna Muster" in der Gruppe "Funktionäre" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Wenn ich die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Aktuell" wieder aufnehme
    Dann wird gespeichert
    Und hat die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Aktuell" das Austrittsdatum keines
    Und zeigt die Mitgliederliste der Gruppe "Funktionäre" für die Saison "Aktuell":
      | name        | former |
      | Anna Muster | nein   |

  Szenario: Austritt – Szenario 6: Der Austritt gilt auch für die Obergruppe
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Geschäftsführerin" zugeordnet
    Wenn ich bei "Anna Muster" in der Gruppe "Geschäftsführerin" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Dann zeigt die Mitgliederliste der Gruppe "Funktionärin" für die Saison "Aktuell" keine Einträge
    Und zeigt die Mitgliederliste der Gruppe "Funktionärin" für die Saison "Aktuell" mit Ehemaligen:
      | name        | via               | former | exitDate |
      | Anna Muster | Geschäftsführerin | ja     | gestern  |

  Szenario: Austritt – Szenario 7: Andere Gruppen bleiben unverändert
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Helfer" der Art OTHER ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Helfer" zugeordnet
    Wenn ich bei "Anna Muster" in der Gruppe "Funktionäre" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Dann ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "Helfer"
    Und hat die Zuordnung von "Anna Muster" zur Gruppe "Helfer" in der Saison "Aktuell" das Austrittsdatum keines

  Szenario: Austritt – Szenario 8: Ehemalige gehören nicht mehr zu den aktuellen Mitgliedern (Empfängerliste)
    # Der E-Mail-Versand folgt in einem späteren Sprint; die Empfänger ergeben sich aus der
    # Mitgliederliste ohne Ehemalige.
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich bei "Anna Muster" in der Gruppe "Funktionäre" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Dann zeigt die Mitgliederliste der Gruppe "Funktionäre" für die Saison "Aktuell" keine Einträge

  Szenario: Austritt – Szenario 9: Nach den Austritten kann die Gruppe deaktiviert werden
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich die Gruppe "Funktionäre" auf inaktiv setze
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Gruppe hat noch aktive Mitgliedschaften"
    Wenn ich bei "Anna Muster" in der Gruppe "Funktionäre" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Und ich die Gruppe "Funktionäre" auf inaktiv setze
    Dann wird gespeichert
    Und ist die Gruppe "Funktionäre" inaktiv

  # --- Gruppenzuordnung löschen -------------------------------------------

  Szenario: Löschen – Szenario 2: Löschen bestätigen, Personendaten bleiben erhalten
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Aktuell" lösche und die Warnung bestätige
    Dann wird gespeichert
    Und besteht die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Aktuell" nicht
    Und ist "Anna Muster" in der Saison "Aktuell" nicht Mitglied der Gruppe "Funktionäre"
    Und erscheint "Anna Muster" in der Personenliste

  Szenario: Löschen – Szenario 4: Auswirkung auf Obergruppen
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Geschäftsführerin" zugeordnet
    Wenn ich die Zuordnung von "Anna Muster" zur Gruppe "Geschäftsführerin" in der Saison "Aktuell" lösche und die Warnung bestätige
    Dann ist "Anna Muster" in der Saison "Aktuell" nicht Mitglied der Gruppe "Funktionärin"

  Szenario: Löschen – Szenario 5: Obergruppe bleibt bei weiterer Zuordnung
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Webmaster" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Und die Gruppe "Webmaster" ist Untergruppe von "Funktionärin"
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Geschäftsführerin" zugeordnet
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Webmaster" zugeordnet
    Wenn ich die Zuordnung von "Anna Muster" zur Gruppe "Geschäftsführerin" in der Saison "Aktuell" lösche und die Warnung bestätige
    Dann ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "Funktionärin"
    Und zeigt die Mitgliederliste der Gruppe "Funktionärin" für die Saison "Aktuell":
      | name        | via     |
      | Anna Muster | Webmaster |

  Szenario: Löschen – Szenario 6: Vergangene Saison
    Angenommen die vergangene Saison "Vorjahr" ist erfasst
    Und die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Vorjahr" der Gruppe "Funktionäre" zugeordnet
    Wenn ich die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Vorjahr" lösche und die Warnung bestätige
    Dann wird gespeichert
    Und besteht die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Vorjahr" nicht

  Szenario: Löschen – Szenario 6: Inaktive Gruppe
    Angenommen die Gruppe "Alt" der Art OTHER ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Alt" zugeordnet
    Und ich bei "Anna Muster" in der Gruppe "Alt" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Und ich die Gruppe "Alt" auf inaktiv setze
    Wenn ich die Zuordnung von "Anna Muster" zur Gruppe "Alt" in der Saison "Aktuell" lösche und die Warnung bestätige
    Dann wird gespeichert
    Und besteht die Zuordnung von "Anna Muster" zur Gruppe "Alt" in der Saison "Aktuell" nicht

  Szenario: Löschen – Teilnahmen am Team verhindern das Löschen
    Angenommen die Gruppe "U12" der Art TEAM ist erfasst
    Und "Paula Spieler" ist Spielerin im Team "U12"
    Und im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" anmelde
    Und ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Zuordnung von "Paula Spieler" zur Gruppe "U12" in der Saison "Aktuell" lösche und die Warnung bestätige
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Zuordnung kann nicht gelöscht werden: Die Person hat Teilnahmen an Terminen des Teams. Bitte den Austritt erfassen."
    Und besteht die Zuordnung von "Paula Spieler" zur Gruppe "U12" in der Saison "Aktuell"

  Szenario: Löschen – Ohne Teilnahmen kann die Teamzuordnung gelöscht werden
    Angenommen die Gruppe "U12" der Art TEAM ist erfasst
    Und "Paula Spieler" ist Spielerin im Team "U12"
    Und im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Wenn ich die Zuordnung von "Paula Spieler" zur Gruppe "U12" in der Saison "Aktuell" lösche und die Warnung bestätige
    Dann wird gespeichert

  Szenario: Löschen – Szenario 7: Ohne Anmeldung kann nichts gelöscht werden
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Und ich bin nicht angemeldet
    Wenn ich die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Aktuell" lösche und die Warnung bestätige
    Dann wird die Anfrage abgewiesen

  Szenario: Löschen – Szenario 7: Coach darf keine Zuordnung löschen
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Und ich bin mit der Rolle Coach angemeldet
    Wenn ich die Zuordnung von "Anna Muster" zur Gruppe "Funktionäre" in der Saison "Aktuell" lösche und die Warnung bestätige
    Dann wird die Anfrage abgewiesen

  # --- Gruppenmitglieder anzeigen -----------------------------------------

  Szenario: Mitglieder – Szenario 1: Mitglieder der aktuellen Saison, alphabetisch mit Funktion
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | firstName  | Hans            |
      | lastName   | Albrecht        |
      | email      | hans@albrecht.ch |
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet mit:
      | function | Kassierin |
    Und "Jensen AG" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Und "Hans Albrecht" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Dann zeigt die Mitgliederliste der Gruppe "Funktionäre" für die Saison "Aktuell":
      | name          | function  |
      | Hans Albrecht |           |
      | Jensen AG     |           |
      | Anna Muster   | Kassierin |

  Szenario: Mitglieder – Szenario 2: Andere Saison
    Angenommen die vergangene Saison "Vorjahr" ist erfasst
    Und die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist in der Saison "Vorjahr" der Gruppe "Funktionäre" zugeordnet
    Und "Jensen AG" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Dann zeigt die Mitgliederliste der Gruppe "Funktionäre" für die Saison "Vorjahr":
      | name        |
      | Anna Muster |
    Und zeigt die Mitgliederliste der Gruppe "Funktionäre" für die Saison "Aktuell":
      | name      |
      | Jensen AG |

  Szenario: Mitglieder – Szenario 3: Direkte und abgeleitete Mitglieder, jede Person nur einmal
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Geschäftsführerin" zugeordnet
    Und "Jensen AG" ist in der Saison "Aktuell" der Gruppe "Funktionärin" zugeordnet
    Dann zeigt die Mitgliederliste der Gruppe "Funktionärin" für die Saison "Aktuell":
      | name        | via               |
      | Jensen AG   |                   |
      | Anna Muster | Geschäftsführerin |

  Szenario: Mitglieder – Szenario 4: Gruppen einer Person nach Saison, direkt und abgeleitet
    Angenommen die vergangene Saison "Vorjahr" ist erfasst
    Und die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Helfer" der Art OTHER ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Geschäftsführerin" zugeordnet
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Helfer" zugeordnet
    Und "Anna Muster" ist in der Saison "Vorjahr" der Gruppe "Helfer" zugeordnet
    Dann zeigen die Gruppen von "Anna Muster":
      | group             | season  | via               |
      | Geschäftsführerin | Aktuell |                   |
      | Funktionärin      | Aktuell | Geschäftsführerin |
      | Helfer            | Aktuell |                   |
      | Helfer            | Vorjahr |                   |

  Szenario: Mitglieder – Szenario 5: Filter nach Personenart
    Angenommen die Gruppe "Sponsoren" der Art OTHER ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Sponsoren" zugeordnet
    Und "Jensen AG" ist in der Saison "Aktuell" der Gruppe "Sponsoren" zugeordnet
    Dann zeigt die Mitgliederliste der Gruppe "Sponsoren" für die Saison "Aktuell" gefiltert nach Personenart LEGAL genau "Jensen AG"
    Und zeigt die Mitgliederliste der Gruppe "Sponsoren" für die Saison "Aktuell" gefiltert nach Personenart NATURAL genau "Anna Muster"
