# language: de
Funktionalität: An- und Abmeldung für Trainings und Matches
  Als Spielerin möchte ich mich für Trainings und Matches meines Teams an- oder abmelden,
  damit der Coach weiss, wer dabei ist.
  (Story «An- und Abmeldung für Trainings und Matches»; Aufgebot, Eltern und Benachrichtigungen folgen später)

  Grundlage:
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U12" der Art TEAM ist erfasst
    Und die Gruppe "U18" der Art TEAM ist erfasst
    Und "Paula Spieler" ist Spielerin im Team "U12"
    Und "Pia Spieler" ist Spielerin im Team "U12"
    Und "Carla Coach" ist Coach im Team "U12"

  # === Szenario 1: Termine sehen ===========================================

  Szenario: Szenario 1 – Die Spielerin sieht die kommenden Termine ihres Teams mit Status «offen»
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und im Team "U12" gibt es ein Match "Cup-Spiel" in 10 Tagen
    Und im Team "U12" gibt es ein Training "Altes Training" vor 3 Tagen
    Und im Team "U18" gibt es ein Training "Fremdes Training" in 8 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | kind      | myStatus | canRespond |
      | Techniktraining | training | open     | ja         |
      | Cup-Spiel       | match    | open     | ja         |

  Szenario: Szenario 1 – Wer in keinem Team spielt und keines coacht, sieht keine Termine
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und "Nora Niemand" ist als Person ohne Team erfasst
    Und ich bin als "Nora Niemand" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender keine Termine

  # === Szenario 2: Anmelden ================================================

  Szenario: Szenario 2 – Anmelden, der Coach sieht es sofort
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Techniktraining" anmelde
    Dann wird gespeichert
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | myStatus   | registeredCount | openCount | cancelledCount |
      | Techniktraining | attending  | 1               | 1         | 0              |
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Dann zeigt die Teilnahme zum Termin "Techniktraining":
      | name           | status     |
      | Paula Spieler  | attending  |
      | Pia Spieler    | open       |

  # === Szenario 3: Abmelden mit Grund ======================================

  Szenario: Szenario 3 – Abmelden mit Grund und Kommentar
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Techniktraining" mit dem Grund "sick" und dem Kommentar "Grippe" abmelde
    Dann wird gespeichert
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | myStatus   | reason | comment | shortNotice |
      | Techniktraining | absent     | sick   | Grippe  | nein        |

  Szenario: Szenario 3 – Die Spielerinnen sehen die Anzahl angemeldet, offen und abgemeldet
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" mit dem Grund "sick" abmelde
    Und ich bin als "Pia Spieler" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | myStatus | registeredCount | openCount | cancelledCount |
      | Techniktraining | open     | 0               | 1         | 1              |

  Szenario: Szenario 3 – Eine Abmeldung braucht einen Grund
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Techniktraining" ohne Grund abmelde
    Dann wird nicht gespeichert
    Und wird das Feld "reason" markiert

  Szenario: Szenario 3 – Ein unbekannter Grund wird abgelehnt
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Techniktraining" mit dem Grund "keine Lust" abmelde
    Dann wird nicht gespeichert
    Und wird das Feld "reason" markiert

  Szenario: Szenario 3 – Die Abmeldegründe sehen nur die Coaches
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" mit dem Grund "injured" und dem Kommentar "Knie" abmelde
    Wenn ich mich für den Termin "Techniktraining" anmelde
    Dann wird gespeichert
    Angenommen ich bin als "Pia Spieler" ohne Rolle angemeldet
    Wenn ich versuche, die Teilnahme zum Termin "Techniktraining" zu öffnen
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 3 – Der Coach sieht Grund und Kommentar
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" mit dem Grund "injured" und dem Kommentar "Knie" abmelde
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Dann zeigt die Teilnahme zum Termin "Techniktraining":
      | name          | status     | reason   | comment |
      | Paula Spieler | absent     | injured  | Knie    |
      | Pia Spieler   | open       |          |         |

  # === Szenario 4: Status ändern ===========================================

  Szenario: Szenario 4 – Vor dem Anmeldeschluss die Antwort ändern
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" mit dem Grund "vacation" abmelde
    Wenn ich mich für den Termin "Techniktraining" anmelde
    Dann wird gespeichert
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | myStatus   | reason | registeredCount |
      | Techniktraining | attending  |        | 1               |

  # === Szenario 5: Anmeldeschluss erreicht =================================

  Szenario: Szenario 5 – Nach dem Anmeldeschluss ist keine Anmeldung mehr möglich
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen mit Anmeldeschluss gestern 12:00
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Techniktraining" anmelde
    Dann erhalte ich keinen Zugriff (409 Conflict)
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | myStatus | canRespond | canRegister |
      | Techniktraining | open     | ja         | nein        |

  Szenario: Szenario 5 – Nach dem Anmeldeschluss ist die Abmeldung als kurzfristig markiert
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen mit Anmeldeschluss gestern 12:00
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" mit dem Grund "sick" abmelde
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | myStatus   | shortNotice |
      | Techniktraining | absent     | ja          |
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Dann zeigt die Teilnahme zum Termin "Techniktraining":
      | name          | status     | shortNotice |
      | Paula Spieler | absent     | ja          |
      | Pia Spieler   | open       |             |

  Szenario: Szenario 5 – Wer sich vor dem Schluss angemeldet hat, kann sich danach noch abmelden
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" anmelde
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich den Termin "Techniktraining" mit folgenden Daten ändere:
      | deadline | gestern 12:00 |
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Techniktraining" mit dem Grund "sick" abmelde
    Dann wird gespeichert
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | myStatus   | shortNotice |
      | Techniktraining | absent     | ja          |

  # === Szenario 7: abgesagt oder vergangen =================================

  Szenario: Szenario 7 – Bei einem abgesagten Termin ist keine Antwort möglich
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich den Termin "Techniktraining" absage
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Techniktraining" anmelde
    Dann erhalte ich keinen Zugriff (409 Conflict)
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | status   | canRespond |
      | Techniktraining | cancelled | nein       |

  Szenario: Szenario 7 – Bei einem vergangenen Termin ist keine Antwort möglich
    Angenommen im Team "U12" gibt es ein Training "Altes Training" vor 3 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Altes Training" anmelde
    Dann erhalte ich keinen Zugriff (409 Conflict)
    Wenn ich mich für den Termin "Altes Training" mit dem Grund "sick" abmelde
    Dann erhalte ich keinen Zugriff (409 Conflict)

  # === Berechtigung ========================================================

  Szenario: Berechtigung – Nur Spielerinnen des Teams antworten
    Angenommen im Team "U18" gibt es ein Training "Fremdes Training" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich für den Termin "Fremdes Training" anmelde
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Berechtigung – Ohne Anmeldung kein Zugriff
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin nicht angemeldet
    Wenn ich meine Termine öffne
    Dann erhalte ich keinen Zugriff (401 Unauthorized)

  Szenario: Berechtigung – Ein Coach des Teams, aber nicht fremder Teams, sieht die Teilnahmen
    Angenommen im Team "U18" gibt es ein Training "Fremdes Training" in 7 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich versuche, die Teilnahme zum Termin "Fremdes Training" zu öffnen
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  # === Szenario 8: Verschobener Termin =====================================

  Szenario: Szenario 8 – Ein verschobener Termin setzt die Antworten auf «offen» zurück
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" anmelde
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich den Termin "Techniktraining" mit folgenden Daten ändere:
      | date | in 8 Tagen |
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | date       | myStatus | registeredCount |
      | Techniktraining | in 8 Tagen | open     | 0               |

  Szenario: Szenario 8 – Ein anderer Ort lässt die Antworten bestehen
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" anmelde
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich den Termin "Techniktraining" mit folgenden Daten ändere:
      | location | Sporthalle Süd |
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | myStatus   |
      | Techniktraining | attending  |

  Szenario: Szenario 8 – Ein Termin mit Antworten lässt sich nicht löschen, nur absagen
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" anmelde
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich den Termin "Techniktraining" lösche
    Dann erhalte ich keinen Zugriff (409 Conflict)
    Und zeigt die Teilnahme zum Termin "Techniktraining":
      | name          | status     |
      | Paula Spieler | attending  |
      | Pia Spieler   | open       |
    Wenn ich den Termin "Techniktraining" absage
    Dann wird gespeichert
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich meine Termine öffne
    Und zeigt mein Terminkalender:
      | title           | status   | myStatus   |
      | Techniktraining | cancelled | attending  |

  Szenario: Szenario 8 – Alle folgenden löschen: Termine mit Antworten werden nur abgesagt
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich im Team "U12" ein Training erstelle mit:
      | title       | Techniktraining |
      | date        | in 7 Tagen      |
      | startTime   | 18:00           |
      | endTime     | 19:30           |
      | location    | Sportplatz Nord |
      | repeat      | woechentlich    |
      | repeatUntil | in 21 Tagen     |
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" vom in 14 Tagen anmelde
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich den Termin "Techniktraining" vom in 14 Tagen lösche (diesen und alle folgenden)
    Dann wird gespeichert
    Und zeigt der Kalender des Teams "U12":
      | date        | status   |
      | in 7 Tagen  | planned  |
      | in 14 Tagen | cancelled |

  # === Szenario 9: Zeitraum ================================================

  Szenario: Szenario 9 – Für einen Zeitraum abmelden
    Angenommen im Team "U12" gibt es ein Training "Training 1" in 7 Tagen
    Und im Team "U12" gibt es ein Match "Match 2" in 10 Tagen
    Und im Team "U12" gibt es ein Training "Training 3" in 30 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich vom in 5 Tagen bis in 14 Tagen mit dem Grund "vacation" abmelde
    Dann wird gespeichert
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title      | myStatus   | reason |
      | Training 1 | absent     | vacation |
      | Match 2    | absent     | vacation |
      | Training 3 | open       |        |

  Szenario: Szenario 9 – Die Abwesenheit gilt auch für später erstellte Termine
    Angenommen ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich vom in 5 Tagen bis in 14 Tagen mit dem Grund "vacation" abmelde
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich im Team "U12" ein Training erstelle mit:
      | title     | Spätes Training |
      | date      | in 8 Tagen      |
      | startTime | 18:00           |
      | endTime   | 19:30           |
      | location  | Sportplatz Nord |
    Und ich im Team "U12" ein Training erstelle mit:
      | title     | Zu spät         |
      | date      | in 20 Tagen     |
      | startTime | 18:00           |
      | endTime   | 19:30           |
      | location  | Sportplatz Nord |
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | myStatus   | reason |
      | Spätes Training | absent     | vacation |
      | Zu spät         | open       |        |

  Szenario: Szenario 9 – Der Zeitraum braucht Datum und Grund
    Angenommen ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich mich vom in 14 Tagen bis in 5 Tagen mit dem Grund "vacation" abmelde
    Dann wird nicht gespeichert
    Und wird das Feld "to" markiert

  # === Link aus dem Kalender-Abo: einzelner Termin ==========================

  Szenario: Die Spielerin öffnet einen einzelnen Termin ihres Teams
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich den Termin "Techniktraining" einzeln öffne
    Dann zeigt der einzelne Termin "Techniktraining" mit meinem Status "open"

  Szenario: Ein Termin eines fremden Teams ist nicht zugänglich
    Angenommen im Team "U18" gibt es ein Training "Fremdes Training" in 8 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich den Termin "Fremdes Training" einzeln öffne
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  # === Eltern und Kinder (Story «Eltern und Kinder verknüpfen») =============

  Szenario: Eltern – Szenario 1: Zwischen den Kindern umschalten
    Angenommen "Mia Muster" ist minderjährige Spielerin im Team "U12"
    Und "Max Muster" ist minderjährige Spielerin im Team "U18"
    Und "Maria Muster" ist als Person ohne Team erfasst
    Und ich "Maria Muster" als erziehungsberechtigt mit "Mia Muster" verknüpfe
    Und ich "Maria Muster" als erziehungsberechtigt mit "Max Muster" verknüpfe
    Und im Team "U12" gibt es ein Training "Training U12" in 7 Tagen
    Und im Team "U18" gibt es ein Training "Training U18" in 8 Tagen
    Und ich bin als "Maria Muster" ohne Rolle angemeldet
    Wenn ich meine Kinder abrufe
    Dann kann ich zwischen den Terminen von "Max Muster, Mia Muster" umschalten
    Wenn ich die Termine von "Mia Muster" öffne
    Dann zeigt mein Terminkalender:
      | title        | myStatus | canRespond |
      | Training U12 | open     | ja         |
    Wenn ich die Termine von "Max Muster" öffne
    Dann zeigt mein Terminkalender:
      | title        | myStatus | canRespond |
      | Training U18 | open     | ja         |

  Szenario: Eltern – Szenario 2: Das Kind abmelden, der Coach sieht wer geantwortet hat
    Angenommen "Mia Muster" ist minderjährige Spielerin im Team "U12"
    Und "Maria Muster" ist als Person ohne Team erfasst
    Und ich "Maria Muster" als erziehungsberechtigt mit "Mia Muster" verknüpfe
    Und im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Maria Muster" ohne Rolle angemeldet
    Wenn ich "Mia Muster" für den Termin "Techniktraining" mit dem Grund "sick" abmelde
    Dann wird gespeichert
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Dann zeigt die Teilnahme zum Termin "Techniktraining":
      | name          | status | reason | answeredBy   |
      | Mia Muster    | absent | sick   | Maria Muster |
      | Paula Spieler | open   |        |              |
      | Pia Spieler   | open   |        |              |

  Szenario: Eltern – Szenario 2: Für das Kind gelten dieselben Regeln
    Angenommen "Mia Muster" ist minderjährige Spielerin im Team "U12"
    Und "Maria Muster" ist als Person ohne Team erfasst
    Und ich "Maria Muster" als erziehungsberechtigt mit "Mia Muster" verknüpfe
    Und im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich den Termin "Techniktraining" absage
    Und wird gespeichert
    Und ich bin als "Maria Muster" ohne Rolle angemeldet
    Wenn ich "Mia Muster" für den Termin "Techniktraining" anmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Termin ist abgesagt"

  Szenario: Eltern – Szenario 3: Zwei Erziehungsberechtigte, die letzte Antwort gilt
    Angenommen "Mia Muster" ist minderjährige Spielerin im Team "U12"
    Und "Maria Muster" ist als Person ohne Team erfasst
    Und "Moritz Muster" ist als Person ohne Team erfasst
    Und ich "Maria Muster" und "Moritz Muster" als erziehungsberechtigt mit "Mia Muster" verknüpfe
    Und im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Maria Muster" ohne Rolle angemeldet
    Und ich "Mia Muster" für den Termin "Techniktraining" mit dem Grund "vacation" abmelde
    Und ich bin als "Moritz Muster" ohne Rolle angemeldet
    Und ich "Mia Muster" für den Termin "Techniktraining" anmelde
    Und ich bin als "Maria Muster" ohne Rolle angemeldet
    Wenn ich die Termine von "Mia Muster" öffne
    Dann zeigt mein Terminkalender:
      | title           | myStatus  |
      | Techniktraining | attending |

  Szenario: Eltern – Szenario 5: Das Kind für einen Zeitraum abmelden, auch für später erfasste Termine
    Angenommen "Mia Muster" ist minderjährige Spielerin im Team "U12"
    Und "Maria Muster" ist als Person ohne Team erfasst
    Und ich "Maria Muster" als erziehungsberechtigt mit "Mia Muster" verknüpfe
    Und im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Maria Muster" ohne Rolle angemeldet
    Wenn ich "Mia Muster" von in 5 Tagen bis in 20 Tagen mit dem Grund "vacation" abmelde
    Dann wird gespeichert
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich im Team "U12" ein Training erstelle mit:
      | title     | Später erfasst |
      | date      | in 12 Tagen    |
      | startTime | 18:00          |
      | endTime   | 19:30          |
      | location  | Halle          |
    Dann zeigt die Teilnahme zum Termin "Techniktraining":
      | name          | status | reason   | answeredBy   |
      | Mia Muster    | absent | vacation | Maria Muster |
      | Paula Spieler | open   |          |              |
      | Pia Spieler   | open   |          |              |
    Und zeigt die Teilnahme zum Termin "Später erfasst":
      | name          | status | reason   | answeredBy   |
      | Mia Muster    | absent | vacation | Maria Muster |
      | Paula Spieler | open   |          |              |
      | Pia Spieler   | open   |          |              |

  Szenario: Coaches – Szenario 1 und 2: Der Coach sieht die Termine und antwortet
    Angenommen im Team "U12" gibt es ein Match "Cup" in 10 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title | myStatus | canRespond |
      | Cup   | open     | ja         |
    Wenn ich mich für den Termin "Cup" anmelde
    Dann wird gespeichert
    Wenn ich mich für den Termin "Cup" ohne Grund abmelde
    Dann wird nicht gespeichert
    Und wird das Feld "reason" markiert

  Szenario: Coaches – Szenario 3: Separat gezählt und gelistet
    Angenommen im Team "U12" gibt es ein Match "Cup" in 10 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich mich für den Termin "Cup" anmelde
    Dann zählt der Termin "Cup" 0 Spielerinnen und 1 von 1 Coaches als angemeldet
    Wenn ich versuche, die Teilnahme zum Termin "Cup" zu öffnen
    Dann listet die Teilnahme die Coaches "Carla Coach" und die Spielerinnen "Paula Spieler, Pia Spieler"

  Szenario: Coaches – Szenario 4: Abmeldung für einen Zeitraum gilt auch für später erfasste Termine
    Angenommen im Team "U12" gibt es ein Match "Cup" in 10 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich mich vom in 1 Tagen bis in 30 Tagen mit dem Grund "vacation" abmelde
    Dann wird gespeichert
    Wenn ich im Team "U12" ein Training erstelle mit:
      | title     | Nachgereicht |
      | date      | in 12 Tagen  |
      | location  | Turnhalle    |
      | startTime | 18:00        |
      | endTime   | 19:30        |
    Dann wird gespeichert
    Und zählt der Termin "Cup" 0 Spielerinnen und 0 von 1 Coaches als angemeldet
    Wenn ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title        | myStatus |
      | Cup          | absent   |
      | Nachgereicht | absent   |

  Szenario: Kalender – Zugesagte Helfereinsätze der Person und ihrer Kinder
    Angenommen "Mia Muster" ist minderjährige Spielerin im Team "U12"
    Und "Maria Muster" ist als Person ohne Team erfasst
    Und ich "Maria Muster" als erziehungsberechtigt mit "Mia Muster" verknüpfe
    Und ich bin mit der Rolle Admin angemeldet
    Und die Einsatzart ist erfasst:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | 0            |
      | durationHours      | 2            |
    Und die Anlassart "Heimspiel" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 1      |
    Und der Anlass ist erfasst:
      | label     | Heimspiel Mia |
      | eventType | Heimspiel     |
      | date      | in 6 Tagen    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Und der Anlass ist erfasst:
      | label     | Heimspiel Maria |
      | eventType | Heimspiel       |
      | date      | in 9 Tagen      |
      | startTime | 18:00           |
      | endTime   | 22:00           |
    Und "Mia Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Mia" angemeldet
    Und "Maria Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Maria" angemeldet
    Und ich bin als "Maria Muster" ohne Rolle angemeldet
    Wenn ich meine Helfereinsätze im Kalender öffne
    Dann zeigt der Kalender die Einsätze "Heimspiel Maria"
    Wenn ich die Helfereinsätze von "Mia Muster" im Kalender öffne
    Dann zeigt der Kalender die Einsätze "Heimspiel Mia"
    Angenommen ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich die Helfereinsätze von "Mia Muster" im Kalender öffne
    Dann wird die Anfrage abgewiesen

  Szenario: Eltern – Szenario 4: Keine fremden Kinder
    Angenommen "Mia Muster" ist minderjährige Spielerin im Team "U12"
    Und "Maria Muster" ist als Person ohne Team erfasst
    Und im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Maria Muster" ohne Rolle angemeldet
    Wenn ich die Termine von "Mia Muster" öffne
    Dann wird die Anfrage abgewiesen
    Wenn ich "Mia Muster" für den Termin "Techniktraining" anmelde
    Dann wird die Anfrage abgewiesen
    Wenn ich "Mia Muster" von in 5 Tagen bis in 20 Tagen mit dem Grund "vacation" abmelde
    Dann wird die Anfrage abgewiesen

  # === Abwesenheiten durch den Coach =======================================

  Szenario: Der Coach meldet eine Spielerin für einen Zeitraum ab und sieht die Abwesenheit
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich "Paula Spieler" im Team "U12" von in 5 Tagen bis in 14 Tagen mit dem Grund "vacation" abmelde
    Dann wird gespeichert
    Und sehe ich im Team "U12" diese Abwesenheiten:
      | name          | reason   |
      | Paula Spieler | vacation |
    Und zeigt die Teilnahme zum Termin "Techniktraining":
      | name          | status | reason   |
      | Paula Spieler | absent | vacation |
      | Pia Spieler   | open   |          |

  Szenario: Der Coach löscht eine Abwesenheit, die Termine sind wieder «offen»
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und im Team "U12" gibt es ein Training "Zusage" in 9 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich "Paula Spieler" im Team "U12" von in 5 Tagen bis in 14 Tagen mit dem Grund "vacation" abmelde
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Zusage" anmelde
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich die Abwesenheit von "Paula Spieler" im Team "U12" lösche
    Dann zeigt die Teilnahme zum Termin "Techniktraining":
      | name          | status | reason |
      | Paula Spieler | open   |        |
      | Pia Spieler   | open   |        |
    Und zeigt die Teilnahme zum Termin "Zusage":
      | name          | status    | reason |
      | Paula Spieler | attending |        |
      | Pia Spieler   | open      |        |

  Szenario: Die Spielerin löscht ihre Abwesenheit
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich vom in 5 Tagen bis in 14 Tagen mit dem Grund "vacation" abmelde
    Wenn ich meine Abwesenheit lösche
    Und ich meine Termine öffne
    Dann zeigt mein Terminkalender:
      | title           | myStatus | reason |
      | Techniktraining | open     |        |

  Szenario: Berechtigung – Abwesenheiten nur für den Coach des Teams und seine Spielerinnen
    Angenommen "Ute Spieler" ist Spielerin im Team "U18"
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich "Ute Spieler" im Team "U12" von in 5 Tagen bis in 14 Tagen mit dem Grund "vacation" abmelde
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich versuche, die Abwesenheiten im Team "U18" zu öffnen
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Angenommen ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich versuche, die Abwesenheiten im Team "U12" zu öffnen
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  # === Rolle Sportchefin ===================================================

  Szenario: Die Sportchefin hat ohne Teamzuordnung die Rechte eines Coaches in allen Teams
    Angenommen "Ute Spieler" ist Spielerin im Team "U18"
    Und im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als Sportchefin ohne Team angemeldet
    Wenn ich im Team "U18" ein Training erstelle mit:
      | title     | Sondertraining  |
      | date      | in 8 Tagen      |
      | startTime | 18:00           |
      | endTime   | 19:30           |
      | location  | Sportplatz Nord |
    Dann wird gespeichert
    Und zeigt die Teilnahme zum Termin "Techniktraining":
      | name          | status | reason |
      | Paula Spieler | open   |        |
      | Pia Spieler   | open   |        |
    Wenn ich "Ute Spieler" im Team "U18" von in 5 Tagen bis in 14 Tagen mit dem Grund "vacation" abmelde
    Dann wird gespeichert
    Und sehe ich im Team "U18" diese Abwesenheiten:
      | name        | reason   |
      | Ute Spieler | vacation |
    Und zeigt die Teilnahme zum Termin "Sondertraining":
      | name        | status | reason   |
      | Ute Spieler | absent | vacation |

