# language: de
Funktionalität: Erinnerung an die Helferkoordinatorin
  Ein Anlass mit offenen Einsätzen löst einmalig eine Erinnerung an die Helferkoordinatorin aus; an Helfer wird nichts versendet.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Einsatzart ist erfasst:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | 0            |
      | durationHours      | 2            |
    Und die Anlassart "Heimspiel" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 3      |
    Und der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet

  Szenario: Szenario 12c – Zu früh gibt es keine Erinnerung
    Wenn der Erinnerungslauf in 12 Tagen ausgeführt wird
    Dann hat der Erinnerungslauf 0 Erinnerungen vorgemerkt

  Szenario: Szenario 12c – 7 Tage vorher erhält die Koordinatorin eine Mail mit Link
    Wenn der Erinnerungslauf in 13 Tagen ausgeführt wird
    Dann hat der Erinnerungslauf 1 Erinnerung vorgemerkt
    Und liegen 1 Erinnerungs-Mail an "user@example.org" mit dem Betreff «Heimspiel NLB» in der Warteschlange
    Und liegen 1 Erinnerungs-Mail an "user@example.org" mit dem Betreff «noch 3 offene Einsätze» in der Warteschlange

  Szenario: Szenario 12c – Die Erinnerung kommt nur einmal
    Wenn der Erinnerungslauf in 13 Tagen ausgeführt wird
    Und der Erinnerungslauf in 14 Tagen ausgeführt wird
    Dann hat der Erinnerungslauf 0 Erinnerungen vorgemerkt
    Und liegen 1 Erinnerungs-Mail an "user@example.org" mit dem Betreff «Heimspiel NLB» in der Warteschlange

  Szenario: Szenario 12c – Ein vollständig besetzter Anlass braucht keine Erinnerung
    Angenommen die Person "Anna Muster" ist erfasst und 30 Jahre alt
    Und die Person "Lea Meier" ist erfasst und 30 Jahre alt
    Und die Person "Nina Frei" ist erfasst und 30 Jahre alt
    Und "Anna Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Und "Lea Meier" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Und "Nina Frei" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Wenn der Erinnerungslauf in 13 Tagen ausgeführt wird
    Dann hat der Erinnerungslauf 0 Erinnerungen vorgemerkt

  Szenario: Szenario 12c – Die Tage lassen sich pro Anlass überschreiben
    Wenn ich beim Anlass "Heimspiel NLB" die Erinnerung auf "14" Tage setze
    Dann wird gespeichert
    Wenn der Erinnerungslauf in 5 Tagen ausgeführt wird
    Dann hat der Erinnerungslauf 0 Erinnerungen vorgemerkt
    Wenn der Erinnerungslauf in 6 Tagen ausgeführt wird
    Dann hat der Erinnerungslauf 1 Erinnerung vorgemerkt

  Szenario: Szenario 12c – Ungültige Tage werden abgewiesen
    Wenn ich beim Anlass "Heimspiel NLB" die Erinnerung auf "99" Tage setze
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Erinnerung muss zwischen 0 und 60 Tage vor dem Anlass liegen"

  Szenario: Szenario 12c – Ein abgesagter Anlass löst keine Erinnerung aus
    Angenommen ich den Anlass "Heimspiel NLB" absage
    Wenn der Erinnerungslauf in 13 Tagen ausgeführt wird
    Dann hat der Erinnerungslauf 0 Erinnerungen vorgemerkt
