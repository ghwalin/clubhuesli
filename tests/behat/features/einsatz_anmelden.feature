# language: de
Funktionalität: Für einen Einsatz anmelden
  Als angemeldeter Benutzer möchte ich mich für einen offenen Helfereinsatz anmelden, damit ich weiss, wofür ich
  eingeteilt bin, und der Einsatz einer Spielerin als Pflichteinsatz angerechnet wird.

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

  Szenario: Szenario 1 – Für einen offenen Einsatz anmelden
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde
    Dann wird gespeichert
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" für "Peter Muster" eingetragen
    Wenn ich meine Einsätze abrufe
    Dann zeigt die Liste meiner Einsätze "Kuchenbuffet"
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht beim Anlass "Heimspiel Chilis" 1 Einsatz "Kuchenbuffet" im Zustand "mine"
    Und zeigt die Übersicht beim Anlass "Heimspiel Chilis" 1 Einsatz "Kuchenbuffet" im Zustand "open"

  Szenario: Szenario 2 – Einsatz ist bereits besetzt
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Aufsicht" im Anlass "Heimspiel Chilis" anmelde, während "Klara Jung" ihn übernimmt
    Dann wird nicht gespeichert und ich sehe die Meldung "Dieser Einsatz ist bereits besetzt"

  Szenario: Szenario 3 – Gutschrift zu Gunsten einer Spielerin
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | credit | Anna Muster |
    Dann wird gespeichert
    Und hat der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" von "Peter Muster" diese Angaben:
      | credit | Anna Muster |

  Szenario: Szenario 3a – Minderjährige Spielerinnen in der Auswahl
    Angenommen "Mia Keller" ist minderjährige Spielerin im Team "U17B"
    Und ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich die Voraussetzungen für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" prüfe
    Dann bietet die Prüfung als Gutschrift "Anna Muster, Lea Meier, Mia K." an
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | credit | Mia Keller |
    Und ich meine Einsätze abrufe
    Dann zeigt die Liste meiner Einsätze die Gutschrift "Mia K."

  Szenario: Szenario 4 – Die Spielerin sieht sich selbst für die Gutschrift
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich die Voraussetzungen für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" prüfe
    Dann zeigt die Prüfung:
      | canSignUp   | ja |
    Und bietet die Prüfung als Gutschrift "Anna Muster, Lea Meier" an
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | credit | Anna Muster |
    Dann wird gespeichert

  Szenario: Szenario 4a – Gutschrift an eine beliebige Spielerin
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | credit | Lea Meier |
    Dann wird gespeichert
    Und hat der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" von "Peter Muster" diese Angaben:
      | credit | Lea Meier |

  Szenario: Die Gutschrift geht nur an Spielerinnen
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | credit | Klara Jung |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte eine Spielerin dieser Saison wählen"

  Szenario: Szenario 5 – Anmeldung ohne Gutschrift
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde
    Dann wird gespeichert
    Und hat der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" von "Peter Muster" diese Angaben:
      | credit | |

  Szenario: Szenario 6 – Gruppenvoraussetzung nicht erfüllt
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich die Voraussetzungen für den Einsatz "Spielsekretär" im Anlass "Heimspiel Chilis" prüfe
    Dann zeigt die Prüfung:
      | canSignUp | nein |
      | reason    | Für diesen Einsatz bist du nicht berechtigt (erforderlich: Gruppe «Spielsekretärin») |
    Wenn ich mich für den Einsatz "Spielsekretär" im Anlass "Heimspiel Chilis" anmelde:
      | ageConfirmed | ja |
      | confirmOverlap | ja |
    Dann wird nicht gespeichert und ich sehe die Meldung "Für diesen Einsatz bist du nicht berechtigt (erforderlich: Gruppe «Spielsekretärin»)"
    Und ist der Einsatz "Spielsekretär" im Anlass "Heimspiel Chilis" offen

  Szenario: Szenario 6a – Mehrere Gruppen als Voraussetzung
    Angenommen ich bin als "Otto Ohne" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Aufsicht" im Anlass "Heimspiel Chilis" anmelde
    Dann wird gespeichert

  Szenario: Szenario 7 – Gruppenvoraussetzung transitiv erfüllt
    Angenommen ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Schiri" im Anlass "Heimspiel Chilis" anmelde
    Dann wird gespeichert

  Szenario: Szenario 8 – Mindestalter nicht erfüllt
    Angenommen ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich die Voraussetzungen für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" prüfe
    Dann zeigt die Prüfung:
      | canSignUp             | ja   |
      | age.minimumAge        | 16   |
      | age.birthDateMissing  | nein |
      | age.text              | Für diesen Einsatz musst du mindestens 16 Jahre alt sein. Akzeptiere nur, wenn ein Freund oder Familienmitglied den Einsatz für dich übernimmt |
    Wenn ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Für diesen Einsatz musst du mindestens 16 Jahre alt sein. Akzeptiere nur, wenn ein Freund oder Familienmitglied den Einsatz für dich übernimmt"

  Szenario: Szenario 9 – Vertretung ist Pflicht
    Angenommen ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde:
      | ageConfirmed | ja |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte den Namen der Person erfassen, die den Einsatz übernimmt"

  Szenario: Szenario 10 – Anmeldung mit Vertretung gespeichert
    Angenommen ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde:
      | ageConfirmed        | ja                |
      | substituteName      | Peter Muster sen. |
      | substitutePhone     | +41 79 123 45 67  |
      | substituteConfirmed | ja                |
    Dann wird gespeichert
    Und hat der Einsatz "Kassier" im Anlass "Heimspiel Chilis" von "Klara Jung" diese Angaben:
      | substituteName      | Peter Muster sen. |
      | ageConfirmed        | ja                |
      | substituteConfirmed | ja                |

  Szenario: Szenario 11 – Kein Geburtsdatum gilt als zu jung
    Angenommen ich bin als "Otto Ohne" ohne Rolle und mit unvollständigem Profil angemeldet
    Wenn ich die Voraussetzungen für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" prüfe
    Dann zeigt die Prüfung:
      | age.birthDateMissing | ja |
    Wenn ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Für diesen Einsatz musst du mindestens 16 Jahre alt sein. Akzeptiere nur, wenn ein Freund oder Familienmitglied den Einsatz für dich übernimmt (bei dir ist kein Geburtsdatum erfasst)"

  Szenario: Szenario 12 – Kein Mindestalter gefordert
    Angenommen ich bin als "Otto Ohne" ohne Rolle angemeldet
    Wenn ich die Voraussetzungen für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" prüfe
    Dann zeigt die Prüfung:
      | age            |    |
      | hasRequirement | nein |
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde
    Dann wird gespeichert

  Szenario: Szenario 12a – Die Vertretung bestätigt die Voraussetzungen
    Angenommen ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde:
      | ageConfirmed   | ja         |
      | substituteName | Anna Muster (Mutter) |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte bestätigen: Meine Vertretung erfüllt diese Voraussetzungen"

  Szenario: Szenario 12b – Warnung bei überlappender Schicht
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde
    Wenn ich die Voraussetzungen für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" prüfe
    Dann zeigt die Prüfung:
      | overlap | ja |
    Wenn ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Du bist zu dieser Zeit bereits für einen anderen Einsatz angemeldet"
    Wenn ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde:
      | confirmOverlap | ja |
    Dann wird gespeichert

  Szenario: Aufeinanderfolgende Einsätze überlappen nicht
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde
    Wenn ich die Voraussetzungen für den Einsatz "Aufräumen" im Anlass "Heimspiel Chilis" prüfe
    Dann zeigt die Prüfung:
      | overlap | nein |

  Szenario: Szenario 13 – Nur in eigenem Namen anmelden
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | helper | Anna Muster |
    Dann wird gespeichert
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" für "Peter Muster" eingetragen

  Szenario: Szenario 14 – Bemerkung erfassen
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | remark | komme 10 Minuten später |
    Dann wird gespeichert
    Und hat der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" von "Peter Muster" diese Angaben:
      | remark | komme 10 Minuten später |

  Szenario: Szenario 16 – Anmeldung bis 10 Tage vor Schichtbeginn zurückziehen
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde
    Wenn ich meine Einsätze abrufe
    Dann kann ich den ersten Einsatz selbst zurückziehen
    Wenn ich mich vom Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" abmelde
    Dann wird gespeichert
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" offen
    Wenn ich meine Einsätze abrufe
    Dann zeigt die Liste meiner Einsätze ""

  Szenario: Szenario 16a – Zurückziehen weniger als 10 Tage vor Schichtbeginn
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Bald" anmelde
    Wenn ich meine Einsätze abrufe
    Dann kann nicht ich den ersten Einsatz selbst zurückziehen
    Wenn ich mich vom Einsatz "Kuchenbuffet" im Anlass "Bald" abmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Anmeldung lässt sich nur bis 10 Tage vor Schichtbeginn selbst zurückziehen. Bitte die Helferkoordinatorin kontaktieren"
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Bald" für "Peter Muster" eingetragen

  Szenario: Szenario 16a – Die Koordinatorin kann auch kurzfristig austragen
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Bald" angemeldet
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich mich vom Einsatz "Kuchenbuffet" im Anlass "Bald" abmelde
    Dann wird gespeichert
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Bald" offen

  Szenario: Szenario 16b – Gutschrift vor dem Anlass ändern
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Bald" anmelde:
      | credit | Anna Muster |
    Wenn ich beim Einsatz "Kuchenbuffet" im Anlass "Bald" die Anmeldung ändere:
      | credit | Lea Meier |
    Dann wird gespeichert
    Und hat der Einsatz "Kuchenbuffet" im Anlass "Bald" von "Peter Muster" diese Angaben:
      | credit | Lea Meier |
    Und sind 0 Änderungen der Gutschrift protokolliert

  Szenario: Szenario 16b – Nach dem Anlass ändert nur die Koordinatorin die Gutschrift
    Angenommen der Anlass ist erfasst:
      | label     | Vorbei     |
      | eventType | Heimspiel  |
      | date      | vor 3 Tagen |
      | startTime | 18:00      |
      | endTime   | 22:00      |
    Und "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Vorbei" angemeldet
    Und ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich beim Einsatz "Kuchenbuffet" im Anlass "Vorbei" die Anmeldung ändere:
      | credit | Lea Meier |
    Dann wird die Anfrage abgewiesen
    Wenn ich bin mit der Rolle Helferkoordinatorin angemeldet
    Und ich beim Einsatz "Kuchenbuffet" im Anlass "Vorbei" die Anmeldung ändere:
      | credit | Lea Meier |
    Dann wird gespeichert
    Und sind 1 Änderungen der Gutschrift protokolliert

  Szenario: Szenario 17 – Fremde Anmeldung nicht änderbar
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" angemeldet
    Und ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich mich vom Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" abmelde
    Dann wird die Anfrage abgewiesen
    Wenn ich beim Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" die Anmeldung ändere:
      | remark | gehört mir |
    Dann wird die Anfrage abgewiesen
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" für "Peter Muster" eingetragen

  Szenario: Szenario 18 – Abgesagter Anlass
    Angenommen ich bin mit der Rolle Helferkoordinatorin angemeldet
    Und ich den Anlass "Heimspiel Chilis" absage
    Und ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Anlass wurde abgesagt; Anmeldungen sind nicht mehr möglich"
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht den Anlass "Heimspiel Chilis" nicht

  Szenario: Szenario 18 – Schicht ist vorbei
    Angenommen der Anlass ist erfasst:
      | label     | Vorbei     |
      | eventType | Heimspiel  |
      | date      | vor 3 Tagen |
      | startTime | 18:00      |
      | endTime   | 22:00      |
    Und ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Vorbei" anmelde
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Schicht ist bereits zu Ende; Anmeldungen trägt nur noch die Helferkoordinatorin nach"
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht den Anlass "Vorbei" nicht

  Szenario: Szenario 19 – Nicht angemeldete Person
    Angenommen ich bin nicht angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 20 – Anmeldung durch die Helferkoordinatorin
    Angenommen ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde:
      | helper | Peter Muster |
      | credit | Anna Muster  |
    Dann wird gespeichert
    Und ist der Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" für "Peter Muster" eingetragen

  Szenario: Szenario 20 – Dieselben Prüfungen gelten für die Koordinatorin
    Angenommen ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich mich für den Einsatz "Spielsekretär" im Anlass "Heimspiel Chilis" anmelde:
      | helper | Peter Muster |
    Dann wird nicht gespeichert und ich sehe die Meldung "Für diesen Einsatz bist du nicht berechtigt (erforderlich: Gruppe «Spielsekretärin»)"
    Wenn ich mich für den Einsatz "Kassier" im Anlass "Heimspiel Chilis" anmelde:
      | helper | Klara Jung |
    Dann wird nicht gespeichert und ich sehe die Meldung "Für diesen Einsatz musst du mindestens 16 Jahre alt sein. Akzeptiere nur, wenn ein Freund oder Familienmitglied den Einsatz für dich übernimmt"

  Szenario: Szenario 20 – Die Koordinatorin trägt nach Schichtende nach
    Angenommen der Anlass ist erfasst:
      | label     | Vorbei     |
      | eventType | Heimspiel  |
      | date      | vor 3 Tagen |
      | startTime | 18:00      |
      | endTime   | 22:00      |
    Wenn ich mich für den Einsatz "Kuchenbuffet" im Anlass "Vorbei" anmelde:
      | helper | Peter Muster |
    Dann wird gespeichert

  Szenario: Die Übersicht nennt keine Namen anderer Helfer
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" angemeldet
    Und ich bin als "Klara Jung" ohne Rolle angemeldet
    Wenn ich die verfügbaren Einsätze abrufe
    Dann zeigt die Übersicht beim Anlass "Heimspiel Chilis" 1 Einsatz "Kuchenbuffet" im Zustand "taken"
    Und nennt die Antwort keine anderen Helfer
