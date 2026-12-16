# language: de
Funktionalität: Spiel mit einem Helferanlass verknüpfen
  Beim Erfassen eines Anlasses lassen sich ein oder mehrere Spiele aus dem Teamplan verknüpfen; ein Spiel gehört
  höchstens zu einem Helferanlass.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "Damen 1" der Art TEAM ist erfasst
    Und im Team "Damen 1" gibt es ein Match "Spiel 1" in 20 Tagen
    Und im Team "Damen 1" gibt es ein Match "Spiel 2" in 20 Tagen
    Und im Team "Damen 1" gibt es ein Match "Spiel 3" in 30 Tagen
    Und im Team "Damen 1" gibt es ein Training "Training 1" in 20 Tagen
    Und die Einsatzart ist erfasst:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | 0            |
      | durationHours      | 2            |
    Und die Anlassart "Heimspiel" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 1      |
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet

  Szenario: Szenario 17a – Ein Spiel verknüpfen
    Wenn ich den Anlass erfasse:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel 1       |
    Dann wird gespeichert
    Und sind beim Anlass "Heimspiel NLB" die Spiele "Spiel 1" verknüpft
    Und zeigt das verknüpfte Spiel team "Damen 1"
    Und zeigt das verknüpfte Spiel location "Sportplatz Nord"
    Und zeigt das verknüpfte Spiel startTime "18:00"

  Szenario: Szenario 17a – Mehrere Spiele verknüpfen, zum Beispiel ein Turnier
    Wenn ich den Anlass erfasse:
      | label     | Turnier             |
      | eventType | Heimspiel           |
      | date      | in 20 Tagen         |
      | startTime | 10:00               |
      | endTime   | 22:00               |
      | games     | Spiel 1, Spiel 2    |
    Dann wird gespeichert
    Und sind beim Anlass "Turnier" die Spiele "Spiel 1, Spiel 2" verknüpft

  Szenario: Szenario 17a – Ein Spiel gehört nicht zu zwei Helferanlässen
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel 1       |
    Wenn ich den Anlass erfasse:
      | label     | Noch ein Anlass |
      | eventType | Heimspiel       |
      | date      | in 20 Tagen     |
      | startTime | 18:00           |
      | endTime   | 22:00           |
      | games     | Spiel 1         |
    Dann wird nicht gespeichert und ich sehe die Meldung "Ein Spiel kann nicht zu zwei Helferanlässen gehören"

  Szenario: Szenario 17a – Nur Spiele lassen sich verknüpfen, keine Trainings
    Wenn ich den Anlass erfasse:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Training 1    |
    Dann wird nicht gespeichert und ich sehe die Meldung "Es lassen sich nur bestehende Spiele verknüpfen"

  Szenario: Szenario 17a – Die Auswahlliste zeigt die Spiele und ihre Verknüpfung
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel 1       |
    Wenn ich die verknüpfbaren Spiele abrufe
    Dann nennt die Liste die Spiele "Spiel 1, Spiel 2, Spiel 3"
    Und gehört das Spiel "Spiel 1" in der Liste zum Anlass "Heimspiel NLB"
    Und gehört das Spiel "Spiel 2" in der Liste zum Anlass ""

  Szenario: Szenario 17a – Beim Ändern bleiben die Spiele, ausser sie werden ausdrücklich geändert
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel 1       |
    Wenn ich den Anlass "Heimspiel NLB" ändere:
      | location | Sporthalle Nord |
    Dann wird gespeichert
    Und sind beim Anlass "Heimspiel NLB" die Spiele "Spiel 1" verknüpft
    Wenn ich den Anlass "Heimspiel NLB" ändere:
      | games | Spiel 2, Spiel 3 |
    Dann wird gespeichert
    Und sind beim Anlass "Heimspiel NLB" die Spiele "Spiel 2, Spiel 3" verknüpft
    Wenn ich den Anlass "Heimspiel NLB" ändere:
      | games | |
    Dann wird gespeichert
    Und sind beim Anlass "Heimspiel NLB" die Spiele "" verknüpft

  Szenario: Szenario 17a – Datum, Zeit und Ort lassen sich trotz Verknüpfung anpassen
    Wenn ich den Anlass erfasse:
      | label     | Heimspiel NLB   |
      | eventType | Heimspiel       |
      | date      | in 21 Tagen     |
      | startTime | 17:00           |
      | endTime   | 21:00           |
      | location  | Sporthalle Süd  |
      | games     | Spiel 1         |
    Dann wird gespeichert
    Und hat Schicht 1 des Anlasses "Heimspiel NLB" die Zeiten "17:00-21:00"
    Und zeigt das verknüpfte Spiel startTime "18:00"

  Szenario: Szenario 17a – Wird der Anlass gelöscht, ist das Spiel wieder frei
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel 1       |
    Wenn ich den Anlass "Heimspiel NLB" lösche
    Und ich die verknüpfbaren Spiele abrufe
    Dann gehört das Spiel "Spiel 1" in der Liste zum Anlass ""

  Szenario: Szenario 17a – Nur die Koordinatorin verknüpft
    Angenommen ich bin mit der Rolle Coach angemeldet
    Wenn ich die verknüpfbaren Spiele abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 17b – Ein verschobenes Spiel erscheint als Hinweis, ohne dass etwas angepasst wird
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel 1       |
    Und das Spiel "Spiel 1" auf in 21 Tagen um 19:30 verschoben wird
    Wenn ich den Anlass "Heimspiel NLB" abrufe
    Dann zeigt der Anlass den Hinweis "Das Spiel «Spiel 1» wurde verschoben"
    Und zeigt der Anlass den Hinweis "19:30"
    Und hat Schicht 1 des Anlasses "Heimspiel NLB" die Zeiten "18:00-22:00"
    Und hat der Anlass "Heimspiel NLB" 1 Einsätze

  Szenario: Szenario 17b – Ein abgesagtes Spiel erscheint als Hinweis
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel 1       |
    Und das Spiel "Spiel 1" abgesagt wird
    Wenn ich den Anlass "Heimspiel NLB" abrufe
    Dann zeigt der Anlass den Hinweis "Das Spiel «Spiel 1» wurde abgesagt"

  Szenario: Szenario 17b – Ohne Änderung am Spiel gibt es keinen Hinweis
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel 1       |
    Wenn ich den Anlass "Heimspiel NLB" abrufe
    Dann zeigt der Anlass den Hinweis ""

  Szenario: Szenario 17b – Der Hinweis bleibt beim Speichern des Anlasses und verschwindet mit der Bestätigung
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel 1       |
    Und das Spiel "Spiel 1" auf in 21 Tagen um 19:30 verschoben wird
    Wenn ich den Anlass "Heimspiel NLB" ändere:
      | location | Sporthalle Nord |
    Dann zeigt der Anlass den Hinweis "wurde verschoben"
    Wenn ich beim Anlass "Heimspiel NLB" die Hinweise zu den Spielen bestätige
    Dann zeigt der Anlass den Hinweis ""
    Wenn ich den Anlass "Heimspiel NLB" abrufe
    Dann zeigt der Anlass den Hinweis ""

  Szenario: Szenario 17b – Eine erneute Verschiebung nach der Bestätigung gibt wieder einen Hinweis
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel 1       |
    Und das Spiel "Spiel 1" auf in 21 Tagen um 19:30 verschoben wird
    Und ich beim Anlass "Heimspiel NLB" die Hinweise zu den Spielen bestätige
    Und das Spiel "Spiel 1" auf in 22 Tagen um 20:00 verschoben wird
    Wenn ich den Anlass "Heimspiel NLB" abrufe
    Dann zeigt der Anlass den Hinweis "20:00"

  Szenario: Szenario 17b – Nur die Koordinatorin bestätigt
    Angenommen der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Und ich bin mit der Rolle Coach angemeldet
    Wenn ich beim Anlass "Heimspiel NLB" die Hinweise zu den Spielen bestätige
    Dann wird die Anfrage abgewiesen
