# language: de
Funktionalität: Anlass absagen
  Ein abgesagter Anlass bleibt mit seinen Anmeldungen sichtbar; die angemeldeten Helfer und die Personen mit Gutschrift
  erfahren es per Mail, ausser die Koordinatorin wählt die Mail ab.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U17B" der Art TEAM ist erfasst
    Und "Anna Muster" ist Spielerin im Team "U17B"
    Und die Person "Peter Muster" ist erfasst und 40 Jahre alt
    Und die Person "Hans Helfer" ist erfasst und 50 Jahre alt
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
    Und "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" mit Gutschrift "Anna Muster" angemeldet
    Und "Hans Helfer" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet

  Szenario: Szenario 17 – Helfer und Personen mit Gutschrift werden informiert
    Wenn ich den Anlass "Heimspiel NLB" absage
    Dann wird gespeichert
    Und hat der Anlass "Heimspiel NLB" den Status "cancelled"
    Und liegen 1 Absage-Mail an "peter.muster@example.org" mit dem Text «Dein Einsatz entfällt» in der Warteschlange
    Und liegen 1 Absage-Mail an "hans.helfer@example.org" mit dem Text «Heimspiel NLB» in der Warteschlange
    Und liegen 1 Absage-Mail an "anna.muster@example.org" mit dem Text «die Gutschrift erhältst» in der Warteschlange

  Szenario: Grundregel 10 – Eltern minderjähriger Spielerinnen werden mitinformiert
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und "Mia Muster" ist minderjährige Spielerin im Team "U17B"
    Und die Person "Maria Muster" ist erfasst und 45 Jahre alt
    Und die Person "Paul Muster" ist erfasst und 45 Jahre alt
    Und ich "Maria Muster" als erziehungsberechtigt mit "Mia Muster" verknüpfe
    Und ich "Paul Muster" als erziehungsberechtigt mit "Anna Muster" verknüpfe
    Und "Mia Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich den Anlass "Heimspiel NLB" absage
    Dann liegen 1 Absage-Mail an "maria.muster@example.org" mit dem Text «Der Einsatz von Mia Muster entfällt» in der Warteschlange
    Und liegen 0 Absage-Mails an "paul.muster@example.org" mit dem Text «entfällt» in der Warteschlange

  Szenario: Szenario 17 – Die Mail lässt sich abwählen
    Wenn ich den Anlass "Heimspiel NLB" ohne Mail absage
    Dann wird gespeichert
    Und hat der Anlass "Heimspiel NLB" den Status "cancelled"
    Und liegt keine Absage-Mail in der Warteschlange

  Szenario: Szenario 17 – Eine zweite Absage verschickt nichts mehr
    Wenn ich den Anlass "Heimspiel NLB" ohne Mail absage
    Und ich den Anlass "Heimspiel NLB" absage
    Dann liegt keine Absage-Mail in der Warteschlange

  Szenario: Szenario 17 – Ohne angemeldete Helfer wird nichts versendet
    Angenommen der Anlass ist erfasst:
      | label     | Leerer Anlass |
      | eventType | Heimspiel     |
      | date      | in 30 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Wenn ich den Anlass "Leerer Anlass" absage
    Dann wird gespeichert
    Und liegt keine Absage-Mail in der Warteschlange

  Szenario: Szenario 17 – Der Anlass bleibt mit Anmeldungen sichtbar, aber gesperrt
    Wenn ich den Anlass "Heimspiel NLB" absage
    Dann hat der Anlass "Heimspiel NLB" 3 Einsätze
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" für "Hans Helfer" eingetragen
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" anmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Anlass wurde abgesagt; Anmeldungen sind nicht mehr möglich"

  Szenario: Szenario 17 – Nur die Koordinatorin sagt ab
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich den Anlass "Heimspiel NLB" absage
    Dann wird die Anfrage abgewiesen
