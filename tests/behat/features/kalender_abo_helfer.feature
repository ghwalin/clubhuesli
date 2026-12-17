# language: de
Funktionalität: Kalender-Abo mit Helfereinsätzen
  Als Helferin sehe ich meine Helfereinsätze im Kalender, aber nur, wenn ich zugesagt habe, und ohne Statusangabe.
  (Story «Kalender_Abo»)

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Person "Peter Muster" ist erfasst und 40 Jahre alt
    Und die Person "Klara Jung" ist erfasst und 30 Jahre alt
    Und die Einsatzart ist erfasst:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | 0            |
      | durationHours      | 2            |
    Und die Anlassart "Heimspiel" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Und der Anlass ist erfasst:
      | label     | Heimspiel Chilis |
      | eventType | Heimspiel        |
      | date      | in 20 Tagen      |
      | startTime | 18:00            |
      | endTime   | 22:00            |

  Szenario: Szenario 5 – Mein übernommener Einsatz erscheint ohne Statusangabe
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" angemeldet
    Und ich bin als "Peter Muster" ohne Rolle angemeldet
    Und ich einen Kalender-Link erzeuge
    Wenn ich den Kalender abrufe
    Dann enthält der Kalender 1 Termin
    Und enthält der Kalender "SUMMARY:Helfereinsatz Kuchenbuffet (Heimspiel Chilis)"

  Szenario: Szenario 5 – Einsätze anderer und offene Einsätze erscheinen nicht
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" angemeldet
    Und ich bin als "Klara Jung" ohne Rolle angemeldet
    Und ich einen Kalender-Link erzeuge
    Wenn ich den Kalender abrufe
    Dann enthält der Kalender 0 Termine
    Und enthält der Kalender "Kuchenbuffet" nicht
