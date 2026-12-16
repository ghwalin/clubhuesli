# language: de
Funktionalität: Selbst registrierte Helfer übernehmen Einsätze
  Als selbst registrierter Helfer ohne Mitgliedschaft möchte ich Helfereinsätze übernehmen, inklusive Gutschrift für eine Spielerin,
  damit ich dem Verein helfen kann, ohne Mitglied zu sein. «Meine Termine» zeigt mir nur meine Helfereinsätze.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U17B" der Art TEAM ist erfasst
    Und "Anna Muster" ist Spielerin im Team "U17B"
    Und "Lea Meier" ist Spielerin im Team "U17B"
    Und die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Spielsekretärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Spielsekretärin" ist Untergruppe von "Funktionärin"
    Und die Gruppe "Schiedsrichter" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Coaches" der Art FUNCTIONARY ist erfasst
    Und die Person "Peter Muster" ist erfasst und 40 Jahre alt
    Und die Person "Klara Jung" ist erfasst und 14 Jahre alt
    Und die Person "Otto Ohne" ist ohne Geburtsdatum erfasst
    Und ich "Klara Jung" der Gruppe "Spielsekretärin" für die Saison "Aktuell" zuordne
    Und ich "Otto Ohne" der Gruppe "Coaches" für die Saison "Aktuell" zuordne
    Und die Einsatzart ist erfasst:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | 0            |
      | durationHours      | 2            |
      | description        | Verkauf von Kuchen |
      | infoUrl            | https://example.org/kuchen |
    Und die Einsatzart ist erfasst:
      | label              | Aufräumen |
      | startOffsetMinutes | 120       |
      | durationHours      | 1         |
    Und die Einsatzart ist erfasst:
      | label              | Spielsekretär   |
      | startOffsetMinutes | -30             |
      | durationHours      | 3               |
      | groups             | Spielsekretärin |
    Und die Einsatzart ist erfasst:
      | label              | Kassier |
      | startOffsetMinutes | 0       |
      | durationHours      | 3       |
      | minimumAge         | 16      |
    Und die Einsatzart ist erfasst:
      | label              | Schiri       |
      | startOffsetMinutes | 0            |
      | durationHours      | 2            |
      | groups             | Funktionärin |
    Und die Einsatzart ist erfasst:
      | label              | Aufsicht                |
      | startOffsetMinutes | 0                       |
      | durationHours      | 2                       |
      | groups             | Schiedsrichter, Coaches |
    Und die Anlassart "Heimspiel" ist erfasst mit diesen Einsätzen:
      | Einsatzart    | Anzahl |
      | Kuchenbuffet  | 2      |
      | Aufräumen     | 1      |
      | Spielsekretär | 1      |
      | Kassier       | 1      |
      | Schiri        | 1      |
      | Aufsicht      | 1      |
    Und der Anlass ist erfasst:
      | label     | Heimspiel Chilis |
      | eventType | Heimspiel        |
      | date      | in 20 Tagen      |
      | startTime | 18:00            |
      | endTime   | 22:00            |
    Und der Anlass ist erfasst:
      | label     | Bald         |
      | eventType | Heimspiel    |
      | date      | in 5 Tagen   |
      | startTime | 18:00        |
      | endTime   | 22:00        |

  Szenario: Szenario 7 – Einsatz mit Gutschrift für eine Spielerin übernehmen
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | credit | Anna Muster |
    Dann wird gespeichert
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" für "Heidi Helfer" eingetragen
    Und hat der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" von "Heidi Helfer" diese Angaben:
      | credit | Anna Muster |
    Wenn ich meine Einsätze abrufe
    Dann zeigt die Liste meiner Einsätze "Kuchenbuffet"
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht beim Anlass "Heimspiel Chilis" 1 Einsatz "Kuchenbuffet" im Zustand "meiner"

  Szenario: Szenario 7 – Die Gutschrift geht an eine beliebige Spielerin, nicht nur an Spielerinnen eines Teams des Helfers
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Wenn ich die Voraussetzungen für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" prüfe
    Dann bietet die Prüfung als Gutschrift "Anna Muster, Lea Meier" an
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | credit | Lea Meier |
    Dann wird gespeichert

  Szenario: Szenario 7 – Ohne Gutschrift anmelden
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde
    Dann wird gespeichert
    Und hat der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" von "Heidi Helfer" diese Angaben:
      | credit | |

  Szenario: Szenario 7 – Die Gutschrift geht nur an Spielerinnen
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | credit | Klara Jung |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte eine Spielerin dieser Saison wählen"

  Szenario: Szenario 7 – Die Gruppenvoraussetzung blockiert auch selbst registrierte Helfer
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Wenn ich die Voraussetzungen für den Einsatz "Spielsekretär" im Anlass "Heimspiel Chilis" prüfe
    Dann zeigt die Prüfung:
      | canSignUp | nein |
      | reason    | Für diesen Einsatz bist du nicht berechtigt (erforderlich: Gruppe «Spielsekretärin») |
    Wenn ich mich für den Einsatz "Spielsekretär" im Anlass "Heimspiel Chilis" anmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Für diesen Einsatz bist du nicht berechtigt (erforderlich: Gruppe «Spielsekretärin»)"
    Und ist der Einsatz "Spielsekretär" im Anlass "Heimspiel Chilis" offen

  Szenario: Szenario 7 – Ohne Geburtsdatum gilt der Helfer als zu jung und nennt eine Vertretung
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Wenn ich die Voraussetzungen für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" prüfe
    Dann zeigt die Prüfung:
      | age.birthDateMissing | ja |
    Wenn ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Für diesen Einsatz musst du mindestens 16 Jahre alt sein. Akzeptiere nur, wenn ein Freund oder Familienmitglied den Einsatz für dich übernimmt (bei dir ist kein Geburtsdatum erfasst)"
    Wenn ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde:
      | ageConfirmed        | ja                |
      | substituteName      | Peter Muster sen. |
      | substituteConfirmed | ja                |
    Dann wird gespeichert

  Szenario: Szenario 7 – Zurückziehen bis 10 Tage vor Schichtbeginn
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde
    Wenn ich meine Einsätze abrufe
    Dann kann ich den ersten Einsatz selbst zurückziehen
    Wenn ich mich vom Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" abmelde
    Dann wird gespeichert
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" offen

  Szenario: Szenario 7 – Kurzfristig kann nur die Helferkoordinatorin austragen
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Bald" anmelde
    Wenn ich meine Einsätze abrufe
    Dann kann nicht ich den ersten Einsatz selbst zurückziehen
    Wenn ich mich vom Einsatz "Kuchenbuffet" im Anlass "Bald" abmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Anmeldung lässt sich nur bis 10 Tage vor Schichtbeginn selbst zurückziehen. Bitte die Helferkoordinatorin kontaktieren"
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Bald" für "Heidi Helfer" eingetragen

  Szenario: Szenario 7 – Fremde Einsätze sind nicht änderbar
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Bald" angemeldet
    Und ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Wenn ich mich vom Einsatz "Kuchenbuffet" im Anlass "Bald" abmelde
    Dann wird die Anfrage abgewiesen
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Bald" für "Peter Muster" eingetragen

  Szenario: Szenario 12 – Meine Termine zeigt ohne Team nur Helfereinsätze
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde
    Wenn ich meine Termine abrufe
    Dann wird gespeichert
    Und enthält die Terminliste 0 Termine
    Wenn ich meine Gruppenzugehörigkeiten abrufe
    Dann gehöre ich keinem Team an
    Wenn ich meine Einsätze abrufe
    Dann zeigt die Liste meiner Einsätze "Kuchenbuffet"
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht beim Anlass "Heimspiel Chilis" 1 Einsatz "Kuchenbuffet" im Zustand "meiner"
    Und zeigt die Übersicht beim Anlass "Heimspiel Chilis" 1 Einsatz "Kuchenbuffet" im Zustand "offen"

  Szenario: Szenario 11 – Aus dem Helfer wird ein Mitglied einer Gruppe: dieselbe Person, dasselbe Konto, dieselben Einsätze
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | credit | Anna Muster |
    Und ich bin mit der Rolle Admin angemeldet
    Wenn ich "Heidi Helfer" der Gruppe "Coaches" für die Saison "Aktuell" zuordne
    Dann wird gespeichert
    Und gibt es 1 Person namens "Heidi Helfer"
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" für "Heidi Helfer" eingetragen
    Und kann sich "Heidi Helfer" mit "heidi.helfer@helfer.example" und "geheimes-passwort-1" anmelden
    Angenommen ich bin als "Heidi Helfer" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Aufsicht" im Anlass "Heimspiel Chilis" anmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Du bist zu dieser Zeit bereits für einen anderen Einsatz angemeldet"
    Wenn ich mich für den Einsatz "Aufsicht" im Anlass "Heimspiel Chilis" anmelde:
      | confirmOverlap | ja |
    Dann wird gespeichert
