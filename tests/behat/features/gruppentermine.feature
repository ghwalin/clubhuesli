# language: de
Funktionalität: Termine für beliebige Gruppen erstellen
  Als Geschäftsstelle oder Administrator möchte ich Termine für beliebige Gruppen erfassen
  (z. B. eine Vereinsversammlung), die allen Mitgliedern unter «Meine Termine» angezeigt werden.
  (Story «Termine für Gruppen erstellen»)

  Grundlage:
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U12" der Art TEAM ist erfasst
    Und die Gruppe "Verein" der Art OTHER ist erfasst
    Und die Gruppe "Vorstand" der Art OTHER ist erfasst
    Und die Gruppe "U12" ist Untergruppe von "Verein"
    Und "Paula Spieler" ist Spielerin im Team "U12"
    Und "Carla Coach" ist Coach im Team "U12"
    Und "Vera Vorstand" ist als Person ohne Team erfasst
    Und "Vera Vorstand" ist in der Saison "Aktuell" der Gruppe "Vorstand" zugeordnet
    Und "Vera Vorstand" ist in der Saison "Aktuell" der Gruppe "Verein" zugeordnet

  # === Szenario 1, 7: Erstellen und Pflichtfelder ============================

  Szenario: Szenario 1 – Die Geschäftsstelle erstellt einen Termin für eine Gruppe
    Wenn ich in der Gruppe "Verein" einen Termin erstelle mit:
      | title     | Vereinsversammlung |
      | date      | in 14 Tagen        |
      | startTime | 19:00              |
      | endTime   | 21:30              |
      | location  | Vereinslokal       |
    Dann wird gespeichert
    Und zeigt der Kalender der Gruppe "Verein":
      | title              | kind    | kindLabel | date        | status  |
      | Vereinsversammlung | event  | Anlass   | in 14 Tagen | planned |

  Szenario: Szenario 1 – Der Administrator erstellt ebenfalls Termine
    Angenommen ich bin mit der Rolle Admin angemeldet
    Wenn ich in der Gruppe "Vorstand" einen Termin erstelle mit:
      | title     | Vorstandsabend |
      | date      | in 5 Tagen     |
      | startTime | 19:00          |
      | endTime   | 21:00          |
      | location  | Sitzungszimmer |
    Dann wird gespeichert

  Szenario: Szenario 7 – Titel, Datum, Zeiten und Ort sind Pflicht
    Wenn ich in der Gruppe "Verein" einen Termin erstelle mit:
      | description | Traktanden |
    Dann wird nicht gespeichert
    Und wird das Feld "title" markiert
    Und wird das Feld "date" markiert
    Und wird das Feld "startTime" markiert
    Und wird das Feld "endTime" markiert
    Und wird das Feld "location" markiert

  Szenario: Szenario 7 – Datum in der Vergangenheit und Endzeit vor dem Start
    Wenn ich in der Gruppe "Verein" einen Termin erstelle mit:
      | title     | Vereinsversammlung |
      | date      | vor 2 Tagen        |
      | startTime | 21:00              |
      | endTime   | 19:00              |
      | location  | Vereinslokal       |
    Dann wird nicht gespeichert
    Und wird das Feld "date" markiert
    Und wird das Feld "endTime" markiert

  # === Szenario 2, 3, 4, 11: Wer sieht den Termin ============================

  Szenario: Szenario 2 – Ein Mitglied der Gruppe sieht den Termin unter «Meine Termine»
    Angenommen in der Gruppe "Vorstand" gibt es einen Termin "Vorstandsabend" in 5 Tagen
    Und ich bin als "Vera Vorstand" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title          | kind    | myStatus | canRespond | teamName |
      | Vorstandsabend | event  | open     | ja         | Vorstand |

  Szenario: Szenario 3 – Wer nicht zur Gruppe gehört, sieht den Termin nicht
    Angenommen in der Gruppe "Vorstand" gibt es einen Termin "Vorstandsabend" in 5 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender keine Termine

  Szenario: Szenario 4 – Die Mitglieder einer Untergruppe sehen den Termin der Obergruppe, Spielerin und Coach
    Angenommen in der Gruppe "Verein" gibt es einen Termin "Vereinsversammlung" in 14 Tagen
    Und im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title              | kind      |
      | Techniktraining    | training |
      | Vereinsversammlung | event    |
    Angenommen ich bin als "Carla Coach" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title              | kind     |
      | Techniktraining    | training |
      | Vereinsversammlung | event    |

  Szenario: Szenario 4 – Die Obergruppe sieht die Termine der Untergruppe nicht
    Angenommen in der Gruppe "U12" gibt es einen Termin "Team-Abend" in 6 Tagen
    Und ich bin als "Vera Vorstand" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender keine Termine

  Szenario: Szenario 11 – Wer aus der Gruppe ausgetreten ist, sieht den Termin nicht mehr
    Angenommen in der Gruppe "Vorstand" gibt es einen Termin "Vorstandsabend" in 5 Tagen
    Und ich bei "Vera Vorstand" in der Gruppe "Vorstand" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Und wird gespeichert
    Und ich bin als "Vera Vorstand" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender keine Termine

  # === Szenario 5, 6: An- und Abmeldung, Teilnahme ===========================

  Szenario: Szenario 5 – Anmelden und Abmelden wie bei Trainings
    Angenommen in der Gruppe "Verein" gibt es einen Termin "Vereinsversammlung" in 14 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Vereinsversammlung" anmelde
    Dann wird gespeichert
    Wenn ich mich für den Termin "Vereinsversammlung" mit dem Grund "vacation" abmelde
    Dann wird gespeichert
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title              | myStatus   | cancelledCount |
      | Vereinsversammlung | absent     | 1              |

  Szenario: Szenario 5 – Wer nicht zur Gruppe gehört, kann sich nicht anmelden
    Angenommen in der Gruppe "Vorstand" gibt es einen Termin "Vorstandsabend" in 5 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Vorstandsabend" anmelde
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 6 – Die Geschäftsstelle sieht, wer angemeldet ist
    Angenommen in der Gruppe "Verein" gibt es einen Termin "Vereinsversammlung" in 14 Tagen
    Und ich bin als "Vera Vorstand" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Vereinsversammlung" anmelde
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Dann zeigt die Teilnahme zum Termin "Vereinsversammlung":
      | name           | status     |
      | Carla Coach    | open       |
      | Paula Spieler  | open       |
      | Vera Vorstand  | attending  |

  Szenario: Szenario 6 – Ein Coach sieht die Teilnahme eines Gruppentermins nicht
    Angenommen in der Gruppe "Verein" gibt es einen Termin "Vereinsversammlung" in 14 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich versuche, die Teilnahme zum Termin "Vereinsversammlung" zu öffnen
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  # === Szenario 8, 9: Ändern, Absagen, Löschen, Serie ========================

  Szenario: Szenario 8 – Eine verschobene Zeit setzt die Anmeldungen zurück
    Angenommen in der Gruppe "Verein" gibt es einen Termin "Vereinsversammlung" in 14 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Vereinsversammlung" anmelde
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich den Termin "Vereinsversammlung" mit folgenden Daten ändere:
      | startTime | 20:00 |
      | endTime   | 22:00 |
    Dann wird gespeichert
    Und zeigt die Teilnahme zum Termin "Vereinsversammlung":
      | name           | status |
      | Carla Coach    | open   |
      | Paula Spieler  | open   |
      | Vera Vorstand  | open   |

  Szenario: Szenario 8 – Absagen und Löschen
    Angenommen in der Gruppe "Verein" gibt es einen Termin "Vereinsversammlung" in 14 Tagen
    Und in der Gruppe "Verein" gibt es einen Termin "Grillabend" in 20 Tagen
    Wenn ich den Termin "Vereinsversammlung" absage
    Dann wird gespeichert
    Wenn ich den Termin "Grillabend" lösche
    Dann wird gespeichert
    Und zeigt der Kalender der Gruppe "Verein":
      | title              | status   |
      | Vereinsversammlung | cancelled |

  Szenario: Szenario 9 – Wöchentlicher Termin bis zu einem Enddatum
    Wenn ich in der Gruppe "Verein" einen Termin erstelle mit:
      | title       | Helferabend |
      | date        | in 7 Tagen  |
      | startTime   | 19:00       |
      | endTime     | 21:00       |
      | location    | Vereinslokal |
      | repeat      | woechentlich |
      | repeatUntil | in 21 Tagen |
    Dann wird gespeichert
    Und zeigt der Kalender der Gruppe "Verein":
      | title       | date        |
      | Helferabend | in 7 Tagen  |
      | Helferabend | in 14 Tagen |
      | Helferabend | in 21 Tagen |

  # === Szenario 10: Berechtigung =============================================

  Szenario: Szenario 10 – Ein Coach erstellt, ändert und löscht keine Gruppentermine
    Angenommen in der Gruppe "Verein" gibt es einen Termin "Vereinsversammlung" in 14 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich in der Gruppe "Verein" einen Termin erstelle mit:
      | title     | Eigener Termin |
      | date      | in 7 Tagen     |
      | startTime | 19:00          |
      | endTime   | 21:00          |
      | location  | Vereinslokal   |
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich den Termin "Vereinsversammlung" mit folgenden Daten ändere:
      | location | Anderer Ort |
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich den Termin "Vereinsversammlung" absage
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich den Termin "Vereinsversammlung" lösche
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich versuche, die Termine der Gruppe "Verein" zu öffnen
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 10 – Ein Coach legt über die Team-Route keinen Gruppentermin an
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich im Team "U12" einen Anlass erstelle mit:
      | title     | Eigener Termin |
      | date      | in 7 Tagen     |
      | startTime | 19:00          |
      | endTime   | 21:00          |
      | location  | Vereinslokal   |
    Dann wird nicht gespeichert
    Und wird das Feld "kind" markiert

  Szenario: Szenario 10 – Eine Spielerin erstellt keine Gruppentermine
    Angenommen ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich in der Gruppe "Verein" einen Termin erstelle mit:
      | title     | Eigener Termin |
      | date      | in 7 Tagen     |
      | startTime | 19:00          |
      | endTime   | 21:00          |
      | location  | Vereinslokal   |
    Dann erhalte ich keinen Zugriff (403 Forbidden)
