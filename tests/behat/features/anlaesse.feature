# language: de
Funktionalität: Anlass erfassen und Einsätze generieren
  Als Helferkoordinatorin möchte ich einen Anlass mit Datum, Zeiten und Anzahl Schichten erfassen und ihm eine
  Anlassart zuweisen, damit alle nötigen Einsätze automatisch pro Schicht entstehen.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die Saison "2026/27" von 2026-07-01 bis 2027-06-30 ist erfasst
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Und die Einsatzart ist erfasst:
      | label              | Spielsekretär |
      | startOffsetMinutes | -30           |
      | durationHours      | 4.5           |
      | minimumAge         | 16            |
    Und die Einsatzart ist erfasst:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | 0            |
      | durationHours      | 2            |
    Und die Einsatzart "Garderobendienst" ist erfasst
    Und die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart    | Anzahl |
      | Spielsekretär | 1      |
      | Kuchenbuffet  | 2      |
    Und die Anlassart "Heimturnier" ist erfasst mit diesen Einsätzen:
      | Einsatzart    | Anzahl |
      | Spielsekretär | 1      |
      | Kuchenbuffet  | 2      |

  Szenario: Szenario 1 – Anlass mit einer Schicht erfassen
    Wenn ich den Anlass erfasse:
      | label     | Heimspiel NLB – Chilis vs. Zürich |
      | eventType | Heimspiel NLB                     |
      | date      | 2027-03-14                        |
      | startTime | 18:00                             |
      | endTime   | 22:00                             |
    Dann wird gespeichert
    Und erhalte ich keine Warnung
    Und hat der Anlass "Heimspiel NLB – Chilis vs. Zürich" 3 Einsätze
    Und hat der Anlass "Heimspiel NLB – Chilis vs. Zürich" die Saison "2026/27"
    Und hat im Anlass "Heimspiel NLB – Chilis vs. Zürich" der Einsatz "Spielsekretär" die Zeit "2027-03-14 17:30" bis "2027-03-14 22:00"
    Und hat im Anlass "Heimspiel NLB – Chilis vs. Zürich" der Einsatz "Kuchenbuffet" die Zeit "2027-03-14 18:00" bis "2027-03-14 20:00"

  Szenario: Der Admin hat dieselben Rechte
    Angenommen ich bin mit der Rolle Admin angemeldet
    Wenn ich den Anlass erfasse:
      | label     | Heimspiel |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14 |
      | startTime | 18:00 |
      | endTime   | 22:00 |
    Dann wird gespeichert

  Szenario: Szenario 2 – Anlass mit mehreren Schichten
    Wenn ich den Anlass erfasse:
      | label      | Jun-D-Turnier                        |
      | eventType  | Heimturnier                          |
      | date       | 2027-04-25                           |
      | startTime  | 09:00                                |
      | endTime    | 18:00                                |
      | shiftCount | 3                                    |
      | shifts     | 09:00-12:00, 12:00-15:00, 15:00-18:00 |
    Dann wird gespeichert
    Und hat der Anlass "Jun-D-Turnier" 3 Schichten
    Und hat der Anlass "Jun-D-Turnier" 9 Einsätze
    Und hat Schicht 1 des Anlasses "Jun-D-Turnier" 3 Einsätze
    Und hat Schicht 2 des Anlasses "Jun-D-Turnier" 3 Einsätze
    Und hat Schicht 3 des Anlasses "Jun-D-Turnier" die Zeiten "15:00-18:00"

  Szenario: Szenario 3 – Schichtzeiten sind Pflicht
    Wenn ich den Anlass erfasse:
      | label      | Jun-D-Turnier |
      | eventType  | Heimturnier   |
      | date       | 2027-04-25    |
      | startTime  | 09:00         |
      | endTime    | 18:00         |
      | shiftCount | 3             |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte für jede Schicht eine Start- und eine Endzeit angeben"
    Und existiert der Anlass "Jun-D-Turnier" nicht
    Wenn ich den Anlass erfasse:
      | label      | Jun-D-Turnier              |
      | eventType  | Heimturnier                |
      | date       | 2027-04-25                 |
      | startTime  | 09:00                      |
      | endTime    | 18:00                      |
      | shiftCount | 3                          |
      | shifts     | 09:00-12:00, 12:00-15:00, - |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte für jede Schicht eine Start- und eine Endzeit angeben"

  Szenario: Szenario 5 – Eine Schicht übernimmt die Anlasszeiten
    Wenn ich den Anlass erfasse:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Dann hat Schicht 1 des Anlasses "Heimspiel" die Zeiten "18:00-22:00"

  Szenario: Szenario 5a – Schichten dürfen sich überschneiden
    Wenn ich den Anlass erfasse:
      | label      | Jun-D-Turnier                        |
      | eventType  | Heimturnier                          |
      | date       | 2027-04-25                           |
      | startTime  | 09:00                                |
      | endTime    | 18:00                                |
      | shiftCount | 3                                    |
      | shifts     | 09:00-18:00, 09:00-12:00, 12:00-15:00 |
    Dann wird gespeichert

  Szenario: Szenario 6 – Schichtzeiten innerhalb des Anlasses
    Wenn ich den Anlass erfasse:
      | label      | Jun-D-Turnier         |
      | eventType  | Heimturnier           |
      | date       | 2027-04-25            |
      | startTime  | 09:00                 |
      | endTime    | 18:00                 |
      | shiftCount | 2                     |
      | shifts     | 09:00-12:00, 17:00-19:00 |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Schicht muss innerhalb der Zeiten des Anlasses liegen"
    Wenn ich den Anlass erfasse:
      | label      | Jun-D-Turnier         |
      | eventType  | Heimturnier           |
      | date       | 2027-04-25            |
      | startTime  | 09:00                 |
      | endTime    | 18:00                 |
      | shiftCount | 2                     |
      | shifts     | 08:00-10:00, 12:00-15:00 |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Schicht muss innerhalb der Zeiten des Anlasses liegen"

  Szenario: Szenario 7 – Ungültige Zeitangaben
    Wenn ich den Anlass erfasse:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 22:00         |
      | endTime   | 18:00         |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Endzeit muss nach der Startzeit liegen"
    Wenn ich den Anlass erfasse:
      | label      | Jun-D-Turnier |
      | eventType  | Heimturnier   |
      | date       | 2027-04-25    |
      | startTime  | 09:00         |
      | endTime    | 18:00         |
      | shiftCount | 2             |
      | shifts     | 09:00-12:00, 15:00-15:00 |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Endzeit muss nach der Startzeit liegen"

  Szenario: Szenario 8 – Pflichtfelder fehlen
    Wenn ich den Anlass erfasse:
      | location | Sporthalle Nord |
    Dann wird die Anfrage abgewiesen
    Und werden die Felder "date, endTime, eventTypeId, label, startTime" markiert

  Szenario: Nur aktive Anlassarten
    Angenommen ich die Anlassart "Heimturnier" deaktiviere
    Wenn ich den Anlass erfasse:
      | label     | Turnier     |
      | eventType | Heimturnier |
      | date      | 2027-04-25  |
      | startTime | 09:00       |
      | endTime   | 18:00       |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte nur aktive Anlassarten wählen"

  Szenario: Szenario 9 – Einsätze sind Kopien
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich nachträglich in der Anlassart "Heimspiel NLB" die Anzahl "Kuchenbuffet" auf 3 erhöhe
    Und ich nachträglich die Dauer der Einsatzart "Kuchenbuffet" auf "5" Stunden ändere
    Dann hat der Anlass "Heimspiel" 3 Einsätze
    Und hat im Anlass "Heimspiel" der Einsatz "Kuchenbuffet" die Zeit "2027-03-14 18:00" bis "2027-03-14 20:00"
    Wenn ich den Anlass erfasse:
      | label     | Heimspiel 2   |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-21    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Dann hat der Anlass "Heimspiel 2" 4 Einsätze
    Und hat im Anlass "Heimspiel 2" der Einsatz "Kuchenbuffet" die Zeit "2027-03-21 18:00" bis "2027-03-21 23:00"

  Szenario: Szenario 10 – Anzahl Schichten nachträglich erhöhen
    Angenommen der Anlass ist erfasst:
      | label      | Jun-D-Turnier         |
      | eventType  | Heimturnier           |
      | date       | 2027-04-25            |
      | startTime  | 09:00                 |
      | endTime    | 18:00                 |
      | shiftCount | 2                     |
      | shifts     | 09:00-12:00, 12:00-15:00 |
    Und "Peter Muster" ist in Schicht 1 des Anlasses "Jun-D-Turnier" für einen Einsatz angemeldet
    Wenn ich die Schichten des Anlasses "Jun-D-Turnier" setze auf "09:00-12:00, 12:00-15:00, 15:00-18:00"
    Dann wird gespeichert
    Und hat der Anlass "Jun-D-Turnier" 3 Schichten
    Und hat der Anlass "Jun-D-Turnier" 9 Einsätze
    Und hat Schicht 3 des Anlasses "Jun-D-Turnier" 3 Einsätze
    Und hat Schicht 3 des Anlasses "Jun-D-Turnier" die Zeiten "15:00-18:00"

  Szenario: Neue Schicht erhält die Einsätze mit den Zeiten ihrer Schicht
    Angenommen der Anlass ist erfasst:
      | label      | Jun-D-Turnier      |
      | eventType  | Heimturnier        |
      | date       | 2027-04-25         |
      | startTime  | 09:00              |
      | endTime    | 18:00              |
      | shiftCount | 2                  |
      | shifts     | 09:00-12:00, 12:00-15:00 |
    Wenn ich die Schichten des Anlasses "Jun-D-Turnier" setze auf "09:00-12:00, 12:00-15:00, 15:00-18:00"
    Dann hat Schicht 3 des Anlasses "Jun-D-Turnier" 3 Einsätze

  Szenario: Szenario 11 – Anzahl Schichten reduzieren, Schicht ohne Anmeldungen
    Angenommen der Anlass ist erfasst:
      | label      | Jun-D-Turnier         |
      | eventType  | Heimturnier           |
      | date       | 2027-04-25            |
      | startTime  | 09:00                 |
      | endTime    | 18:00                 |
      | shiftCount | 3                     |
      | shifts     | 09:00-12:00, 12:00-15:00, 15:00-18:00 |
    Wenn ich die Schichten des Anlasses "Jun-D-Turnier" setze auf "09:00-12:00, 12:00-15:00"
    Dann wird gespeichert
    Und hat der Anlass "Jun-D-Turnier" 2 Schichten
    Und hat der Anlass "Jun-D-Turnier" 6 Einsätze

  Szenario: Szenario 12 – Anzahl Schichten reduzieren, Schicht mit Anmeldungen
    Angenommen der Anlass ist erfasst:
      | label      | Jun-D-Turnier         |
      | eventType  | Heimturnier           |
      | date       | 2027-04-25            |
      | startTime  | 09:00                 |
      | endTime    | 18:00                 |
      | shiftCount | 3                     |
      | shifts     | 09:00-12:00, 12:00-15:00, 15:00-18:00 |
    Und "Peter Muster" ist in Schicht 3 des Anlasses "Jun-D-Turnier" für einen Einsatz angemeldet
    Wenn ich die Schichten des Anlasses "Jun-D-Turnier" setze auf "09:00-12:00, 12:00-15:00"
    Dann wird nicht gespeichert und ich sehe die Meldung "In dieser Schicht sind 1 Helfer angemeldet"
    Und hat der Anlass "Jun-D-Turnier" 3 Schichten
    Wenn ich die Schichten des Anlasses "Jun-D-Turnier" setze auf "09:00-12:00, 12:00-15:00" und bestätige
    Dann wird gespeichert
    Und hat der Anlass "Jun-D-Turnier" 2 Schichten

  Szenario: Szenario 12 – Die betroffenen Helfer und Personen mit Gutschrift werden per Mail informiert
    Angenommen die Person "Anna Muster" ist erfasst und 30 Jahre alt
    Und der Anlass ist erfasst:
      | label      | Jun-D-Turnier         |
      | eventType  | Heimturnier           |
      | date       | 2027-04-25            |
      | startTime  | 09:00                 |
      | endTime    | 18:00                 |
      | shiftCount | 3                     |
      | shifts     | 09:00-12:00, 12:00-15:00, 15:00-18:00 |
    Und "Peter Muster" ist in Schicht 3 des Anlasses "Jun-D-Turnier" für einen Einsatz mit Gutschrift "Anna Muster" angemeldet
    Wenn ich die Schichten des Anlasses "Jun-D-Turnier" setze auf "09:00-12:00, 12:00-15:00" und bestätige
    Dann wird gespeichert
    Und liegen 1 Mail an "peter.muster@example.org" mit dem Betreff «Schicht entfällt: Jun-D-Turnier» und dem Text «Schicht 3 (15:00–18:00)» in der Warteschlange
    Und liegen 1 Mail an "peter.muster@example.org" mit dem Betreff «Schicht entfällt» und dem Text «für einen anderen offenen Einsatz anmelden» in der Warteschlange
    Und liegen 1 Mail an "anna.muster@example.org" mit dem Betreff «Schicht entfällt» und dem Text «die Gutschrift erhältst» in der Warteschlange

  Szenario: Szenario 12 – Die Mail lässt sich abwählen
    Angenommen der Anlass ist erfasst:
      | label      | Jun-D-Turnier         |
      | eventType  | Heimturnier           |
      | date       | 2027-04-25            |
      | startTime  | 09:00                 |
      | endTime    | 18:00                 |
      | shiftCount | 3                     |
      | shifts     | 09:00-12:00, 12:00-15:00, 15:00-18:00 |
    Und "Peter Muster" ist in Schicht 3 des Anlasses "Jun-D-Turnier" für einen Einsatz angemeldet
    Wenn ich die Schichten des Anlasses "Jun-D-Turnier" setze auf "09:00-12:00, 12:00-15:00" und bestätige ohne Mail
    Dann wird gespeichert
    Und hat der Anlass "Jun-D-Turnier" 2 Schichten
    Und liegt keine Mail mit dem Betreff «Schicht entfällt» in der Warteschlange

  Szenario: Szenario 12 – Schichten ohne Anmeldungen entfernen verschickt nichts
    Angenommen der Anlass ist erfasst:
      | label      | Jun-D-Turnier         |
      | eventType  | Heimturnier           |
      | date       | 2027-04-25            |
      | startTime  | 09:00                 |
      | endTime    | 18:00                 |
      | shiftCount | 3                     |
      | shifts     | 09:00-12:00, 12:00-15:00, 15:00-18:00 |
    Wenn ich die Schichten des Anlasses "Jun-D-Turnier" setze auf "09:00-12:00, 12:00-15:00"
    Dann wird gespeichert
    Und liegt keine Mail mit dem Betreff «Schicht entfällt» in der Warteschlange

  Szenario: Szenario 13 – Einzelnen Einsatz hinzufügen
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich dem Anlass "Heimspiel" in Schicht 1 einen Einsatz "Garderobendienst" hinzufüge
    Dann wird gespeichert
    Und hat der Anlass "Heimspiel" 4 Einsätze
    Und enthält die Anlassart "Heimspiel NLB" den Einsatz "Garderobendienst" nicht

  Szenario: Szenario 13 – Einsatz in unbekannter Schicht
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich dem Anlass "Heimspiel" in Schicht 2 einen Einsatz "Garderobendienst" hinzufüge
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 14 – Einzelnen Einsatz entfernen
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich im Anlass "Heimspiel" einen Einsatz "Spielsekretär" entferne
    Dann wird gespeichert
    Und hat der Anlass "Heimspiel" 2 Einsätze

  Szenario: Szenario 12a – Mit Anmeldungen lässt sich die Platzanzahl nicht reduzieren, nur erhöhen
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Und "Peter Muster" ist in Schicht 1 des Anlasses "Heimspiel" für einen Einsatz angemeldet
    Wenn ich im Anlass "Heimspiel" einen Einsatz "Spielsekretär" entferne
    Dann wird nicht gespeichert und ich sehe die Meldung "Für diesen Einsatz gibt es schon Anmeldungen; die Platzanzahl lässt sich nur noch erhöhen"
    Und hat der Anlass "Heimspiel" 3 Einsätze
    Wenn ich dem Anlass "Heimspiel" in Schicht 1 einen Einsatz "Spielsekretär" hinzufüge
    Dann wird gespeichert
    Und hat der Anlass "Heimspiel" 4 Einsätze

  Szenario: Szenario 15 – Zeiten eines Einsatzes übersteuern
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich im Anlass "Heimspiel" beim Einsatz "Spielsekretär" die Zeit auf "2027-03-14 17:00" bis "2027-03-14 21:30" setze
    Dann wird gespeichert
    Und hat im Anlass "Heimspiel" der Einsatz "Spielsekretär" die Zeit "2027-03-14 17:00" bis "2027-03-14 21:30"
    Und hat im Anlass "Heimspiel" der Einsatz "Kuchenbuffet" die Zeit "2027-03-14 18:00" bis "2027-03-14 20:00"

  Szenario: Szenario 15 – Ungültige übersteuerte Zeit
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich im Anlass "Heimspiel" beim Einsatz "Spielsekretär" die Zeit auf "2027-03-14 21:30" bis "2027-03-14 17:00" setze
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Endzeit muss nach der Startzeit liegen"

  Szenario: Szenario 16 – Anlass in der Vergangenheit
    Wenn ich den Anlass erfasse:
      | label     | Altes Spiel   |
      | eventType | Heimspiel NLB |
      | date      | 2020-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Dann wird gespeichert
    Und erhalte ich die Warnung "in der Vergangenheit"
    Und erhalte ich die Warnung "keiner Saison"
    Und hat der Anlass "Altes Spiel" die Saison ""

  Szenario: Datum ändern verschiebt die Einsätze mit
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich den Anlass "Heimspiel" ändere:
      | date      | 2027-03-21 |
      | startTime | 19:00      |
      | endTime   | 23:00      |
    Dann wird gespeichert
    Und hat im Anlass "Heimspiel" der Einsatz "Spielsekretär" die Zeit "2027-03-21 18:30" bis "2027-03-21 23:00"
    Und hat im Anlass "Heimspiel" der Einsatz "Kuchenbuffet" die Zeit "2027-03-21 19:00" bis "2027-03-21 21:00"
    Und hat Schicht 1 des Anlasses "Heimspiel" die Zeiten "19:00-23:00"

  Szenario: Die Anlassart bleibt beim Ändern
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich den Anlass "Heimspiel" ändere:
      | eventType | Heimturnier |
      | location  | Sporthalle Nord |
    Dann wird gespeichert
    Und hat der Anlass "Heimspiel" 3 Einsätze

  Szenario: Szenario 17 – Anlass absagen
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Und "Peter Muster" ist in Schicht 1 des Anlasses "Heimspiel" für einen Einsatz angemeldet
    Wenn ich den Anlass "Heimspiel" absage
    Dann wird gespeichert
    Und hat der Anlass "Heimspiel" den Status "cancelled"
    Und hat der Anlass "Heimspiel" 3 Einsätze
    Wenn ich den Anlass "Heimspiel" reaktiviere
    Dann hat der Anlass "Heimspiel" den Status "active"

  Szenario: Szenario 17c – Anlass ohne Spiel
    Wenn ich den Anlass erfasse:
      | label     | Vereinsfest   |
      | eventType | Heimspiel NLB |
      | date      | 2027-05-08    |
      | startTime | 14:00         |
      | endTime   | 23:00         |
      | location  | Festplatz     |
    Dann wird gespeichert

  Szenario: Szenario 18 – Anlass löschen
    Angenommen der Anlass ist erfasst:
      | label     | Testanlass    |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich den Anlass "Testanlass" lösche
    Dann wird gespeichert
    Und existiert der Anlass "Testanlass" nicht

  Szenario: Szenario 18 – Mit angemeldeten Helfern nur absagen
    Angenommen der Anlass ist erfasst:
      | label     | Testanlass    |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Und "Peter Muster" ist in Schicht 1 des Anlasses "Testanlass" für einen Einsatz angemeldet
    Wenn ich den Anlass "Testanlass" lösche
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Anlass hat angemeldete Helfer und kann nur abgesagt werden"

  Szenario: Eine verwendete Anlassart lässt sich nicht mehr löschen
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich die Anlassart "Heimspiel NLB" lösche
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Anlassart ist in Verwendung und kann nur deaktiviert werden"

  Szenario: Die Liste ist nach Datum geordnet
    Angenommen der Anlass ist erfasst:
      | label     | Zweites       |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-21    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Und der Anlass ist erfasst:
      | label     | Erstes        |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich die Anlässe abrufe
    Dann zeigt die Liste die Anlässe "Erstes, Zweites"

  Szenario: Szenario 19 – Keine Berechtigung für die Geschäftsstelle
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel     |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-14    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Und ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Anlässe abrufe
    Dann wird die Anfrage abgewiesen
    Wenn ich den Anlass "Heimspiel" abrufe
    Dann wird die Anfrage abgewiesen
    Wenn ich den Anlass erfasse:
      | label     | Neu           |
      | eventType | Heimspiel NLB |
      | date      | 2027-03-21    |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Dann wird die Anfrage abgewiesen
    Wenn ich den Anlass "Heimspiel" lösche
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 19 – Keine Berechtigung für den Coach
    Angenommen ich bin mit der Rolle Coach angemeldet
    Wenn ich die Anlässe abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 19 – Ohne Anmeldung gibt es keinen Zugriff
    Angenommen ich bin nicht angemeldet
    Wenn ich die Anlässe abrufe
    Dann wird die Anfrage abgewiesen
