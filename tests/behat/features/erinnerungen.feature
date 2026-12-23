# language: de
Funktionalität: Terminerinnerungen per Mail
  Als Spielerin möchte ich erinnert werden, wenn ich noch nicht geantwortet habe, und direkt aus der Mail antworten,
  damit ich meine Anmeldung nicht vergesse und der Coach früh weiss, wer kommt.
  (Story «Terminerinnerungen per Mail»)

  Grundlage:
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U12" der Art TEAM ist erfasst
    Und "Paula Spieler" ist Spielerin im Team "U12"
    Und "Carla Coach" ist Coach im Team "U12"

  Szenario: Szenario 1 und 7 – Spielerinnen und Coaches werden 10 und 5 Tage vorher je einmal erinnert
    Angenommen im Team "U12" gibt es ein Training "Technik" in 10 Tagen
    Wenn der Erinnerungsjob läuft
    Dann gehen Erinnerungen an:
      | address                   | links |
      | paula.spieler@example.org | ja    |
      | carla.coach@example.org   | ja    |
    Und steht in der Erinnerung an "paula.spieler@example.org" der Text "Training U12"
    Wenn der Erinnerungsjob läuft
    Dann geht keine Erinnerung raus
    Wenn der Erinnerungsjob läuft in 5 Tagen
    Dann gehen Erinnerungen an:
      | address                   | links |
      | paula.spieler@example.org | ja    |
      | carla.coach@example.org   | ja    |

  Szenario: Szenario 1 – Vor dem ersten Zeitpunkt wird niemand erinnert
    Angenommen im Team "U12" gibt es ein Training "Technik" in 11 Tagen
    Wenn der Erinnerungsjob läuft
    Dann geht keine Erinnerung raus

  Szenario: Szenario 2 – Wer geantwortet hat oder abwesend ist, wird nicht erinnert
    Angenommen im Team "U12" gibt es ein Training "Technik" in 10 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Technik" anmelde
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich mich vom in 1 Tagen bis in 30 Tagen mit dem Grund "vacation" abmelde
    Wenn der Erinnerungsjob läuft
    Dann geht keine Erinnerung raus

  Szenario: Szenario 2 – Abgesagte Termine und abgelaufener Anmeldeschluss
    Angenommen im Team "U12" gibt es ein Training "Abgesagt" in 10 Tagen
    Und im Team "U12" gibt es ein Training "Zu spät" in 5 Tagen
    Und der Anmeldeschluss des Termins "Zu spät" ist vorbei
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich den Termin "Abgesagt" absage
    Wenn der Erinnerungsjob läuft
    Dann geht keine Erinnerung raus

  Szenario: Szenario 3 – Das Öffnen des Links speichert nichts, erst die Bestätigung
    Angenommen im Team "U12" gibt es ein Training "Technik" in 10 Tagen
    Und der Erinnerungsjob läuft
    Wenn ich den Antwort-Link der Erinnerung an "paula.spieler@example.org" öffne
    Dann zeigt der Link den Status "open" für "Paula Spieler"
    Wenn ich über den Link der Erinnerung an "paula.spieler@example.org" die Antwort "absent" bestätige
    Dann wird das Feld "reason" markiert
    Wenn ich über den Link der Erinnerung an "paula.spieler@example.org" die Antwort "absent" mit dem Grund "sick" bestätige
    Dann wird gespeichert
    Wenn ich den Antwort-Link der Erinnerung an "paula.spieler@example.org" öffne
    Dann zeigt der Link den Status "absent" für "Paula Spieler"
    Wenn ich über den Link der Erinnerung an "paula.spieler@example.org" die Antwort "attending" bestätige
    Dann wird gespeichert

  Szenario: Szenario 4 – Unbekannter Link
    Wenn ich den Antwort-Link der Erinnerung an "niemand@example.org" öffne
    Dann meldet der Link "Dieser Link ist ungültig."

  Szenario: Szenario 4 – Nach dem Anmeldeschluss wird nichts gespeichert
    Angenommen im Team "U12" gibt es ein Training "Technik" in 10 Tagen
    Und der Erinnerungsjob läuft
    Und der Anmeldeschluss des Termins "Technik" ist vorbei
    Wenn ich über den Link der Erinnerung an "paula.spieler@example.org" die Antwort "absent" mit dem Grund "sick" bestätige
    Dann meldet der Link "Der Anmeldeschluss ist vorbei."

  Szenario: Szenario 4 – Der Link eines verschobenen Termins gilt nicht mehr, der Termin wird neu erinnert
    Angenommen im Team "U12" gibt es ein Training "Technik" in 10 Tagen
    Und der Erinnerungsjob läuft
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich den Termin "Technik" in 11 Tagen verschiebe
    Wenn ich den Antwort-Link der Erinnerung an "paula.spieler@example.org" öffne
    Dann meldet der Link "Der Termin wurde verschoben."
    Wenn der Erinnerungsjob läuft in 1 Tagen
    Dann gehen Erinnerungen an:
      | address                   | links |
      | paula.spieler@example.org | ja    |
      | carla.coach@example.org   | ja    |

  Szenario: Szenario 5 – Verpasstes wird mit einer Mail nachgeholt
    Angenommen im Team "U12" gibt es ein Training "Technik" in 12 Tagen
    Wenn der Erinnerungsjob läuft in 8 Tagen
    Dann gehen Erinnerungen an:
      | address                   | links |
      | paula.spieler@example.org | ja    |
      | carla.coach@example.org   | ja    |
    Wenn der Erinnerungsjob läuft in 8 Tagen
    Dann geht keine Erinnerung raus

  Szenario: Szenario 6 – Bei einem spät erfassten Termin entfällt der vergangene Zeitpunkt
    Angenommen im Team "U12" gibt es ein Training "Technik" in 7 Tagen
    Wenn der Erinnerungsjob läuft
    Dann geht keine Erinnerung raus
    Wenn der Erinnerungsjob läuft in 2 Tagen
    Dann gehen Erinnerungen an:
      | address                   | links |
      | paula.spieler@example.org | ja    |
      | carla.coach@example.org   | ja    |

  Szenario: Szenario 8 – Der Coach stellt die Zeitpunkte ein
    Angenommen im Team "U12" gibt es ein Training "Technik" in 12 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Dann erinnert das Team "U12" an den Tagen "10, 5"
    Wenn ich die Erinnerungen des Teams "U12" auf "3, 7" setze
    Dann erinnert das Team "U12" an den Tagen "7, 3"
    Wenn der Erinnerungsjob läuft in 2 Tagen
    Dann geht keine Erinnerung raus
    Wenn der Erinnerungsjob läuft in 5 Tagen
    Dann gehen Erinnerungen an:
      | address                   | links |
      | paula.spieler@example.org | ja    |
      | carla.coach@example.org   | ja    |

  Szenario: Szenario 8 – Leer heisst keine Erinnerungen
    Angenommen im Team "U12" gibt es ein Training "Technik" in 10 Tagen
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich die Erinnerungen des Teams "U12" auf "" setze
    Dann wird gespeichert
    Wenn der Erinnerungsjob läuft
    Dann geht keine Erinnerung raus

  Szenario: Szenario 8 – Ungültige Eingabe und fremde Personen
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich die Erinnerungen des Teams "U12" auf "0, zehn" setze
    Dann wird das Feld "days" markiert
    Angenommen ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich die Erinnerungen des Teams "U12" auf "3" setze
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 9 – Gruppentermine erinnern nur, wenn es eingeschaltet ist
    Angenommen in der Gruppe "U12" gibt es einen Termin "Team-Abend" in 10 Tagen
    Wenn der Erinnerungsjob läuft
    Dann geht keine Erinnerung raus
    Wenn ich für den Termin "Team-Abend" die Erinnerung einschalte
    Dann wird gespeichert
    Wenn der Erinnerungsjob läuft
    Dann gehen Erinnerungen an:
      | address                   | links |
      | paula.spieler@example.org | ja    |
      | carla.coach@example.org   | ja    |

  Szenario: Eltern minderjähriger Kinder werden ohne Antwort-Link informiert
    Angenommen "Mia Muster" ist minderjährige Spielerin im Team "U12"
    Und "Maria Muster" ist als Person ohne Team erfasst
    Und ich "Maria Muster" als erziehungsberechtigt mit "Mia Muster" verknüpfe
    Und im Team "U12" gibt es ein Training "Technik" in 10 Tagen
    Wenn der Erinnerungsjob läuft
    Dann gehen Erinnerungen an:
      | address                   | links |
      | paula.spieler@example.org | ja    |
      | carla.coach@example.org   | ja    |
      | mia.muster@example.org    | ja    |
      | maria.muster@example.org  | nein  |
    Und steht in der Erinnerung an "maria.muster@example.org" der Text "Mia Muster hat noch nicht geantwortet"
