# language: de
Funktionalität: Trainings und Matches eines Teams erfassen, ändern, absagen und löschen
  Als Coach möchte ich die Trainings und Matches meines Teams verwalten,
  damit die Spielerinnen wissen, wann und wo trainiert oder gespielt wird.
  (Story «Trainings und Matches erstellen»; Benachrichtigungen folgen in einem späteren Sprint)

  Grundlage:
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U12" der Art TEAM ist erfasst
    Und die Gruppe "U18" der Art TEAM ist erfasst

  # === Erstellen ===========================================================

  Szenario: Szenario 1 – Coach erstellt ein Training
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Training erstelle mit:
      | title     | Techniktraining |
      | date      | in 7 Tagen      |
      | startTime | 18:00           |
      | endTime   | 19:30           |
      | location  | Sportplatz Nord |
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | title           | kind      | date       | startTime | endTime | location        | status |
      | Techniktraining | training | in 7 Tagen | 18:00     | 19:30   | Sportplatz Nord | planned |

  Szenario: Szenario 1a – Coach erstellt ein Match
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Match erstelle mit:
      | title     | Cup-Spiel       |
      | date      | in 10 Tagen     |
      | startTime | 14:00           |
      | endTime   | 16:00           |
      | location  | Sporthalle Süd  |
      | opponent  | VBC Beispiel    |
      | home      | ja              |
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | title      | kind   | opponent     | home | status  |
      | Cup-Spiel  | match | VBC Beispiel | ja   | planned |

  Szenario: Szenario 1 – Ohne Anmeldeschluss gilt 24 Stunden vor dem Start
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Training erstelle mit:
      | title     | Techniktraining |
      | date      | in 7 Tagen      |
      | startTime | 18:00           |
      | endTime   | 19:30           |
      | location  | Sportplatz Nord |
    Dann zeigt der Kalender des Teams "U12":
      | title           | deadline           |
      | Techniktraining | in 6 Tagen 18:00   |

  Szenario: Szenario 2 – Pflichtfelder fehlen
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Training erstelle mit:
      | title | Techniktraining |
    Dann wird nicht gespeichert
    Und wird das Feld "date" markiert
    Und wird das Feld "startTime" markiert
    Und wird das Feld "endTime" markiert
    Und wird das Feld "location" markiert
    Und zeigt der Kalender des Teams "U12" keine Termine

  Szenario: Szenario 2 – Beim Match gehören Gegner und Heim oder Auswärts dazu
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Match erstelle mit:
      | date      | in 10 Tagen    |
      | startTime | 14:00          |
      | endTime   | 16:00          |
      | location  | Sporthalle Süd |
    Dann wird nicht gespeichert
    Und wird das Feld "opponent" markiert
    Und wird das Feld "home" markiert

  Szenario: Szenario 3 – Die Endzeit liegt vor der Startzeit
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Training erstelle mit:
      | date      | in 7 Tagen      |
      | startTime | 19:30           |
      | endTime   | 18:00           |
      | location  | Sportplatz Nord |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Endzeit muss nach der Startzeit liegen"

  Szenario: Szenario 3 – Das Datum liegt in der Vergangenheit
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Training erstelle mit:
      | date      | gestern         |
      | startTime | 18:00           |
      | endTime   | 19:30           |
      | location  | Sportplatz Nord |
    Dann wird nicht gespeichert und ich sehe die Meldung "Das Datum darf nicht in der Vergangenheit liegen"

  Szenario: Szenario 3 – Der Anmeldeschluss liegt nach dem Beginn
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Training erstelle mit:
      | date      | in 7 Tagen       |
      | startTime | 18:00            |
      | endTime   | 19:30            |
      | location  | Sportplatz Nord  |
      | deadline  | in 7 Tagen 18:30 |
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Anmeldeschluss muss vor dem Beginn liegen"

  # === Berechtigung ========================================================

  Szenario: Szenario 4 – Ein Coach erstellt nichts für ein fremdes Team
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U18" ein Training erstelle mit:
      | date      | in 7 Tagen      |
      | startTime | 18:00           |
      | endTime   | 19:30           |
      | location  | Sportplatz Nord |
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 4 – Ein Coach ändert, sagt ab und löscht nichts in einem fremden Team
    Angenommen im Team "U18" gibt es ein Training "Fremdes Training" in 7 Tagen
    Und ich bin als Coach des Teams "U12" angemeldet
    Wenn ich den Termin "Fremdes Training" mit folgenden Daten ändere:
      | location | Anderer Ort |
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich den Termin "Fremdes Training" absage
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich den Termin "Fremdes Training" lösche
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich den Kalender des Teams "U18" öffne
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 4 – Eine Spielerin erstellt keine Termine
    Angenommen ich bin als Spielerin des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Training erstelle mit:
      | date      | in 7 Tagen      |
      | startTime | 18:00           |
      | endTime   | 19:30           |
      | location  | Sportplatz Nord |
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 4 – Die Geschäftsstelle liest den Kalender, erstellt aber nichts
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Wenn ich den Kalender des Teams "U12" öffne
    Dann wird gespeichert
    Wenn ich im Team "U12" ein Training erstelle mit:
      | date      | in 7 Tagen      |
      | startTime | 18:00           |
      | endTime   | 19:30           |
      | location  | Sportplatz Nord |
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 4 – Ohne Anmeldung kein Zugriff
    Angenommen ich bin nicht angemeldet
    Wenn ich den Kalender des Teams "U12" öffne
    Dann erhalte ich keinen Zugriff (401 Unauthorized)

  # === Serie ===============================================================

  Szenario: Szenario 5 – Wöchentliches Training bis zum Enddatum
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Training erstelle mit:
      | title       | Techniktraining |
      | date        | in 7 Tagen      |
      | startTime   | 18:00           |
      | endTime     | 19:30           |
      | location    | Sportplatz Nord |
      | repeat      | woechentlich    |
      | repeatUntil | in 28 Tagen     |
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | title           | date        | deadline          |
      | Techniktraining | in 7 Tagen  | in 6 Tagen 18:00  |
      | Techniktraining | in 14 Tagen | in 13 Tagen 18:00 |
      | Techniktraining | in 21 Tagen | in 20 Tagen 18:00 |
      | Techniktraining | in 28 Tagen | in 27 Tagen 18:00 |

  Szenario: Szenario 5 – Das Enddatum der Wiederholung fehlt
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Training erstelle mit:
      | date      | in 7 Tagen      |
      | startTime | 18:00           |
      | endTime   | 19:30           |
      | location  | Sportplatz Nord |
      | repeat    | woechentlich    |
    Dann wird nicht gespeichert
    Und wird das Feld "repeatUntil" markiert

  Szenario: Szenario 5 – Ein Match wiederholt sich nicht
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Match erstelle mit:
      | title       | Cup-Spiel      |
      | date        | in 10 Tagen    |
      | startTime   | 14:00          |
      | endTime     | 16:00          |
      | location    | Sporthalle Süd |
      | opponent    | VBC Beispiel   |
      | home        | nein           |
      | repeat      | woechentlich   |
      | repeatUntil | in 40 Tagen    |
    Dann zeigt der Kalender des Teams "U12":
      | title     | home |
      | Cup-Spiel | nein |

  Szenario: Szenario 5 – Zweiwöchentliches Training
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich im Team "U12" ein Training erstelle mit:
      | title       | Techniktraining |
      | date        | in 7 Tagen      |
      | startTime   | 18:00           |
      | endTime     | 19:30           |
      | location    | Sportplatz Nord |
      | repeat      | zweiwoechentlich |
      | repeatUntil | in 35 Tagen     |
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | title           | date        |
      | Techniktraining | in 7 Tagen  |
      | Techniktraining | in 21 Tagen |
      | Techniktraining | in 35 Tagen |

  # === Bearbeiten ==========================================================

  Szenario: Szenario 6 – Training bearbeiten
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als Coach des Teams "U12" angemeldet
    Wenn ich den Termin "Techniktraining" mit folgenden Daten ändere:
      | location  | Sporthalle Süd |
      | startTime | 19:00          |
      | endTime   | 20:30          |
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | title           | location       | startTime | endTime | deadline         |
      | Techniktraining | Sporthalle Süd | 19:00     | 20:30   | in 6 Tagen 19:00 |

  Szenario: Szenario 6 – Ungültige Änderung wird abgelehnt und nichts geändert
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als Coach des Teams "U12" angemeldet
    Wenn ich den Termin "Techniktraining" mit folgenden Daten ändere:
      | endTime | 17:00 |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Endzeit muss nach der Startzeit liegen"
    Und zeigt der Kalender des Teams "U12":
      | title           | endTime |
      | Techniktraining | 19:30   |

  Szenario: Szenario 6 – Bei einer Serie ändert sich nur dieser Termin
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Und ich im Team "U12" ein Training erstelle mit:
      | title       | Techniktraining |
      | date        | in 7 Tagen      |
      | startTime   | 18:00           |
      | endTime     | 19:30           |
      | location    | Sportplatz Nord |
      | repeat      | woechentlich    |
      | repeatUntil | in 14 Tagen     |
    Wenn ich den Termin "Techniktraining" vom in 14 Tagen mit folgenden Daten ändere:
      | location | Sporthalle Süd |
    Dann zeigt der Kalender des Teams "U12":
      | date        | location        |
      | in 7 Tagen  | Sportplatz Nord |
      | in 14 Tagen | Sporthalle Süd  |

  Szenario: Szenario 6 – Bei einer Serie ändern sich dieser und alle folgenden Termine
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Und ich im Team "U12" ein Training erstelle mit:
      | title       | Techniktraining |
      | date        | in 7 Tagen      |
      | startTime   | 18:00           |
      | endTime     | 19:30           |
      | location    | Sportplatz Nord |
      | repeat      | woechentlich    |
      | repeatUntil | in 21 Tagen     |
    Wenn ich den Termin "Techniktraining" vom in 14 Tagen mit folgenden Daten ändere (diesen und alle folgenden):
      | location  | Sporthalle Süd |
      | startTime | 19:00          |
      | endTime   | 20:30          |
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | date        | location        | startTime | deadline          |
      | in 7 Tagen  | Sportplatz Nord | 18:00     | in 6 Tagen 18:00  |
      | in 14 Tagen | Sporthalle Süd  | 19:00     | in 13 Tagen 19:00 |
      | in 21 Tagen | Sporthalle Süd  | 19:00     | in 20 Tagen 19:00 |

  Szenario: Szenario 6 – Das Datum verschiebt alle folgenden Termine um dieselbe Anzahl Tage
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Und ich im Team "U12" ein Training erstelle mit:
      | title       | Techniktraining |
      | date        | in 7 Tagen      |
      | startTime   | 18:00           |
      | endTime     | 19:30           |
      | location    | Sportplatz Nord |
      | repeat      | woechentlich    |
      | repeatUntil | in 21 Tagen     |
    Wenn ich den Termin "Techniktraining" vom in 14 Tagen mit folgenden Daten ändere (diesen und alle folgenden):
      | date | in 15 Tagen |
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | date        | deadline          |
      | in 7 Tagen  | in 6 Tagen 18:00  |
      | in 15 Tagen | in 14 Tagen 18:00 |
      | in 22 Tagen | in 21 Tagen 18:00 |

  Szenario: Szenario 6 – Eine ungültige Änderung für alle folgenden ändert nichts
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Und ich im Team "U12" ein Training erstelle mit:
      | title       | Techniktraining |
      | date        | in 7 Tagen      |
      | startTime   | 18:00           |
      | endTime     | 19:30           |
      | location    | Sportplatz Nord |
      | repeat      | woechentlich    |
      | repeatUntil | in 14 Tagen     |
    Wenn ich den Termin "Techniktraining" vom in 7 Tagen mit folgenden Daten ändere (diesen und alle folgenden):
      | endTime | 17:00 |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Endzeit muss nach der Startzeit liegen"
    Und zeigt der Kalender des Teams "U12":
      | date        | endTime |
      | in 7 Tagen  | 19:30   |
      | in 14 Tagen | 19:30   |

  # === Absagen =============================================================

  Szenario: Szenario 7 – Termin absagen
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als Coach des Teams "U12" angemeldet
    Wenn ich den Termin "Techniktraining" absage
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | title           | status   |
      | Techniktraining | cancelled |

  Szenario: Szenario 7 – Bei einer Serie werden dieser und alle folgenden Termine abgesagt
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Und ich im Team "U12" ein Training erstelle mit:
      | title       | Techniktraining |
      | date        | in 7 Tagen      |
      | startTime   | 18:00           |
      | endTime     | 19:30           |
      | location    | Sportplatz Nord |
      | repeat      | woechentlich    |
      | repeatUntil | in 21 Tagen     |
    Wenn ich den Termin "Techniktraining" vom in 14 Tagen absage (diesen und alle folgenden)
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | date        | status   |
      | in 7 Tagen  | planned  |
      | in 14 Tagen | cancelled |
      | in 21 Tagen | cancelled |

  # === Löschen =============================================================

  Szenario: Szenario 8 – Termin löschen
    Angenommen im Team "U12" gibt es ein Match "Cup-Spiel" in 7 Tagen
    Und im Team "U12" gibt es ein Training "Techniktraining" in 8 Tagen
    Und ich bin als Coach des Teams "U12" angemeldet
    Wenn ich den Termin "Cup-Spiel" lösche
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | title           |
      | Techniktraining |

  Szenario: Szenario 8 – Bei einer Serie wird nur dieser Termin gelöscht
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Und ich im Team "U12" ein Training erstelle mit:
      | title       | Techniktraining |
      | date        | in 7 Tagen      |
      | startTime   | 18:00           |
      | endTime     | 19:30           |
      | location    | Sportplatz Nord |
      | repeat      | woechentlich    |
      | repeatUntil | in 21 Tagen     |
    Wenn ich den Termin "Techniktraining" vom in 14 Tagen lösche
    Dann zeigt der Kalender des Teams "U12":
      | date        |
      | in 7 Tagen  |
      | in 21 Tagen |

  Szenario: Szenario 8 – Bei einer Serie werden dieser und alle folgenden Termine gelöscht
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Und ich im Team "U12" ein Training erstelle mit:
      | title       | Techniktraining |
      | date        | in 7 Tagen      |
      | startTime   | 18:00           |
      | endTime     | 19:30           |
      | location    | Sportplatz Nord |
      | repeat      | woechentlich    |
      | repeatUntil | in 21 Tagen     |
    Wenn ich den Termin "Techniktraining" vom in 14 Tagen lösche (diesen und alle folgenden)
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | date       |
      | in 7 Tagen |

  # === Vergangene Termine ==================================================

  Szenario: Szenario 9 – Vergangene Termine bleiben unverändert
    Angenommen im Team "U12" gibt es ein Training "Altes Training" vor 3 Tagen
    Und ich bin als Coach des Teams "U12" angemeldet
    Wenn ich den Termin "Altes Training" mit folgenden Daten ändere:
      | location | Anderer Ort |
    Dann erhalte ich keinen Zugriff (409 Conflict)
    Wenn ich den Termin "Altes Training" absage
    Dann erhalte ich keinen Zugriff (409 Conflict)
    Wenn ich den Termin "Altes Training" lösche
    Dann erhalte ich keinen Zugriff (409 Conflict)
    Und zeigt der Kalender des Teams "U12":
      | title          | status  | location        |
      | Altes Training | planned | Sportplatz Nord |

  Szenario: Szenario 9 – Ein Termin lässt sich nicht in die Vergangenheit verschieben
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als Coach des Teams "U12" angemeldet
    Wenn ich den Termin "Techniktraining" mit folgenden Daten ändere:
      | date | gestern |
    Dann wird nicht gespeichert und ich sehe die Meldung "Das Datum darf nicht in der Vergangenheit liegen"
