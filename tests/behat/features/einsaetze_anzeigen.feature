# language: de
Funktionalität: Einsätze pro Anlass anzeigen
  Als angemeldeter Benutzer sehe ich pro Anlass, welche Einsätze offen und welche abgedeckt sind; die
  Helferkoordinatorin sieht zusätzlich die Namen, die Statistik und die Druckansicht.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U17B" der Art TEAM ist erfasst
    Und "Anna Muster" ist Spielerin im Team "U17B"
    Und "Lia Muster" ist minderjährige Spielerin im Team "U17B"
    Und die Gruppe "Spielsekretärin" der Art FUNCTIONARY ist erfasst
    Und die Person "Peter Muster" ist erfasst und 40 Jahre alt
    Und die Person "Klara Jung" ist erfasst und 30 Jahre alt
    Und ich "Klara Jung" der Gruppe "Spielsekretärin" für die Saison "Aktuell" zuordne
    Und die Einsatzart ist erfasst:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | 0            |
      | durationHours      | 2            |
    Und die Einsatzart ist erfasst:
      | label              | Aufräumen |
      | startOffsetMinutes | 120       |
      | durationHours      | 1         |
    Und die Einsatzart ist erfasst:
      | label              | Spielsekretär   |
      | startOffsetMinutes | 0               |
      | durationHours      | 3               |
      | groups             | Spielsekretärin |
    Und die Einsatzart ist erfasst:
      | label              | Kassier |
      | startOffsetMinutes | 0       |
      | durationHours      | 3       |
      | minimumAge         | 16      |
    Und die Anlassart "Heimspiel" ist erfasst mit diesen Einsätzen:
      | Einsatzart    | Anzahl |
      | Kuchenbuffet  | 2      |
      | Aufräumen     | 1      |
      | Spielsekretär | 1      |
      | Kassier       | 1      |
    Und der Anlass ist erfasst:
      | label     | Heimspiel Chilis |
      | eventType | Heimspiel        |
      | date      | in 20 Tagen      |
      | startTime | 18:00            |
      | endTime   | 22:00            |
    Und der Anlass ist erfasst:
      | label     | Turnier     |
      | eventType | Heimspiel   |
      | date      | in 30 Tagen |
      | startTime | 09:00       |
      | endTime   | 17:00       |

  Szenario: Szenario 1 – Anlassliste mit Stand der Einsätze
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" angemeldet
    Und ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht den Anlass "Heimspiel Chilis"
    Und zeigt die Übersicht beim Anlass "Heimspiel Chilis" den Stand 1 von 5
    Und zeigt die Übersicht beim Anlass "Turnier" den Stand 0 von 5

  Szenario: Szenario 1a – Kollidierender Anlass ausgeblendet
    Angenommen im Team "U17B" gibt es ein Training "Training Chilis" in 20 Tagen
    Und ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht den Anlass "Heimspiel Chilis" nicht
    Und zeigt die Übersicht den Anlass "Turnier"

  Szenario: Szenario 1a – Eine Absage ist keine Kollision
    Angenommen im Team "U17B" gibt es ein Training "Training Chilis" in 20 Tagen
    Und "Anna Muster" hat für den Termin "Training Chilis" abgesagt
    Und ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht den Anlass "Heimspiel Chilis"

  Szenario: Szenario 1a – Auch das Spiel des Kindes kollidiert
    Angenommen ich "Peter Muster" als erziehungsberechtigt mit "Lia Muster" verknüpfe
    Und wird gespeichert
    Und im Team "U17B" gibt es ein Match "Spiel Chilis" in 30 Tagen
    Und ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht den Anlass "Turnier" nicht
    Und zeigt die Übersicht den Anlass "Heimspiel Chilis"

  Szenario: Szenario 1b – Kollidierende Anlässe einblenden
    Angenommen im Team "U17B" gibt es ein Training "Training Chilis" in 20 Tagen
    Und ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich die Anlässe mit dem Filter "includeConflicts=1" abrufe
    Dann zeigt die Übersicht den Anlass "Heimspiel Chilis"
    Und ist der Anlass "Heimspiel Chilis" als kollidierend gekennzeichnet

  Szenario: Szenario 1c – Koordinatorin sieht alle Anlässe
    Angenommen im Team "U17B" gibt es ein Training "Training Chilis" in 20 Tagen
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht den Anlass "Heimspiel Chilis"

  Szenario: Szenario 2 – Einsätze nach Schicht gruppiert
    Angenommen ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht beim Anlass "Heimspiel Chilis" 2 Einsätze "Kuchenbuffet" im Zustand "open"
    Und zeigt die Übersicht beim Anlass "Heimspiel Chilis" 1 Einsatz "Aufräumen" im Zustand "open"

  Szenario: Szenario 3 – Koordinatorin sieht die Namen
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" angemeldet
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann nennt die Antwort "Peter Muster"

  Szenario: Szenario 3a und 15 – Andere Benutzer sehen keine Namen
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" angemeldet
    Und ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann nennt die Antwort "Peter Muster" nicht
    Und zeigt die Übersicht beim Anlass "Heimspiel Chilis" 1 Einsatz "Kuchenbuffet" im Zustand "taken"

  Szenario: Szenario 3a – Den eigenen Namen sehe ich
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" angemeldet
    Und ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann nennt die Antwort "Peter Muster"
    Und zeigt die Übersicht beim Anlass "Heimspiel Chilis" 1 Einsatz "Kuchenbuffet" im Zustand "mine"

  Szenario: Szenario 4 – Nur offene Einsätze
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" angemeldet
    Und ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich die Anlässe mit dem Filter "onlyOpen=1" abrufe
    Dann zeigt die Übersicht beim Anlass "Heimspiel Chilis" 1 Einsatz "Kuchenbuffet" im Zustand "open"
    Und zeigt die Übersicht beim Anlass "Heimspiel Chilis" 0 Einsätze "Aufräumen" im Zustand "taken"
    Und zeigt die Übersicht beim Anlass "Heimspiel Chilis" 0 Einsätze "Kuchenbuffet" im Zustand "taken"

  Szenario: Szenario 5 – Einsatz mit Gruppenvoraussetzung
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann nennt die Antwort "Für diesen Einsatz bist du nicht berechtigt (erforderlich: Gruppe «Spielsekretärin»)"

  Szenario: Szenario 6 – Hinweis auf das Mindestalter
    Angenommen die Person "Tim Klein" ist erfasst und 14 Jahre alt
    Und ich bin als "Tim Klein" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann nennt die Antwort "Mindestalter 16 Jahre – nur mit Vertretung"

  Szenario: Szenario 6a – Mindestalter erreicht
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann nennt die Antwort "Mindestalter 16 Jahre"
    Und nennt die Antwort "nur mit Vertretung" nicht

  Szenario: Szenario 8 – Meine Einsätze chronologisch, mit Überlappungswarnung
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Und ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde:
      | ageConfirmed | nein |
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Turnier" anmelde
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | confirmOverlap | ja |
    Wenn ich meine Einsätze abrufe
    Dann zeigt die Liste meiner Einsätze "Kassier, Kuchenbuffet, Kuchenbuffet"
    Und ist der erste Einsatz meiner Liste als überlappend gekennzeichnet

  Szenario: Szenario 9 und 10 – Statistik des Anlasses
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" angemeldet
    Und "Klara Jung" ist für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" angemeldet
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Statistik des Anlasses "Heimspiel Chilis" abrufe
    Dann zeigt die Statistik:
      | statistics.planned           | 5          |
      | statistics.registered        | 2          |
      | statistics.open              | 3          |
      | statistics.coverage          | 40         |
      | statistics.byType.0.label    | Aufräumen  |
      | statistics.byType.0.open     | 1          |
      | statistics.byType.1.label    | Kassier    |
      | statistics.byType.1.registered | 1        |
      | statistics.byType.2.label    | Kuchenbuffet |
      | statistics.byType.2.planned  | 2          |
      | statistics.byType.2.open     | 1          |
      | statistics.byShift.0.planned | 5          |

  Szenario: Szenario 11 – Statistikübersicht nur mit offenen Einsätzen
    Angenommen ich bin mit der Rolle Helferkoordinatorin angemeldet
    Und der Anlass ist erfasst:
      | label     | Klein       |
      | eventType | Heimspiel   |
      | date      | in 40 Tagen |
      | startTime | 18:00       |
      | endTime   | 22:00       |
    Wenn ich die Statistik aller Anlässe abrufe
    Dann zeigt die Statistikübersicht die Anlässe "Heimspiel Chilis, Turnier, Klein"
    Wenn ich die Statistik aller Anlässe mit dem Filter "onlyOpen=1" abrufe
    Dann zeigt die Statistikübersicht die Anlässe "Heimspiel Chilis, Turnier, Klein"

  Szenario: Szenario 12 und 12a – Vertretung und fehlende Gutschrift
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Und ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde:
      | ageConfirmed        | ja             |
      | substituteName      | Hans Muster    |
      | substituteConfirmed | ja             |
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | credit         | Anna Muster |
      | confirmOverlap | ja          |
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Statistik des Anlasses "Heimspiel Chilis" abrufe
    Dann zeigt die Statistik:
      | statistics.registered     | 2 |
      | statistics.withSubstitute | 1 |
      | statistics.withoutCredit  | 1 |

  Szenario: Szenario 13 – Abgesagte Anlässe
    Angenommen ich bin mit der Rolle Helferkoordinatorin angemeldet
    Und ich den Anlass "Turnier" absage
    Und ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht den Anlass "Turnier" nicht
    Wenn ich die Anlässe mit dem Filter "includeCancelled=1" abrufe
    Dann zeigt die Übersicht den Anlass "Turnier"

  Szenario: Szenario 14 – Vergangene Anlässe nur auf Wunsch
    Angenommen ich bin mit der Rolle Helferkoordinatorin angemeldet
    Und der Anlass ist erfasst:
      | label     | Vergangen   |
      | eventType | Heimspiel   |
      | date      | vor 10 Tagen |
      | startTime | 18:00       |
      | endTime   | 22:00       |
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht den Anlass "Vergangen" nicht
    Wenn ich die Anlässe mit dem Filter "from=2000-01-01" abrufe
    Dann zeigt die Übersicht den Anlass "Vergangen"

  Szenario: Szenario 15a – Druckansicht für die Koordinatorin
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" angemeldet
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Druckansicht des Anlasses "Heimspiel Chilis" abrufe
    Dann nennt die Antwort "Peter Muster"
    Und nennt die Antwort "Heimspiel Chilis"

  Szenario: Szenario 15b – Druckansicht nicht für andere
    Angenommen ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich die Druckansicht des Anlasses "Heimspiel Chilis" abrufe
    Dann wird die Anfrage abgewiesen
    Wenn ich die Statistik des Anlasses "Heimspiel Chilis" abrufe
    Dann wird die Anfrage abgewiesen
    Wenn ich die Statistik aller Anlässe abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 16 – Nicht angemeldete Person
    Angenommen ich bin nicht angemeldet
    Wenn ich die Anlässe mit dem Filter "onlyOpen=1" abrufe
    Dann wird die Anfrage abgewiesen
