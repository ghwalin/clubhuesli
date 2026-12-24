# language: de
Funktionalität: Pflichteinsätze festlegen
  Als Helferkoordinatorin lege ich pro Saison und Team die Pflichteinsätze fest, überschreibe sie für einzelne
  Spielerinnen und sehe den Stand pro Spielerin.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "NLB" der Art TEAM ist erfasst
    Und die Gruppe "Jun D" der Art TEAM ist erfasst
    Und die Gruppe "U21B" der Art TEAM ist erfasst
    Und die Gruppe "Materialverantwortliche" der Art FUNCTIONARY ist erfasst
    Und "Anna Muster" ist Spielerin im Team "NLB"
    Und "Lea Meier" ist Spielerin im Team "NLB"
    Und "Lea Meier" ist Spielerin im Team "U21B"
    Und "Lia Muster" ist minderjährige Spielerin im Team "Jun D"
    Und "Carla Coach" ist Coach im Team "NLB"
    Und die Person "Peter Muster" ist erfasst und 45 Jahre alt
    Und ich "Peter Muster" als erziehungsberechtigt mit "Lia Muster" verknüpfe
    Und die Einsatzart ist erfasst:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | 0            |
      | durationHours      | 2            |
    Und die Anlassart "Heimspiel" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 6      |
    Und der Anlass ist erfasst:
      | label     | Vergangen    |
      | eventType | Heimspiel    |
      | date      | vor 20 Tagen |
      | startTime | 18:00        |
      | endTime   | 22:00        |
    Und der Anlass ist erfasst:
      | label     | Kürzlich    |
      | eventType | Heimspiel   |
      | date      | vor 2 Tagen |
      | startTime | 18:00       |
      | endTime   | 22:00       |
    Und der Anlass ist erfasst:
      | label     | Künftig     |
      | eventType | Heimspiel   |
      | date      | in 10 Tagen |
      | startTime | 18:00       |
      | endTime   | 22:00       |
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet

  Szenario: Szenario 1 und 2 – Pflichteinsätze pro Team
    Wenn ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Und ich für das Team "Jun D" in der Saison "Aktuell" "1" Pflichteinsätze erfasse
    Dann wird gespeichert
    Und gilt für das Team "NLB" die Anzahl "3"
    Und gilt für das Team "Jun D" die Anzahl "1"
    Und gilt für das Team "U21B" die Anzahl ""

  Szenario: Szenario 3 – Ohne Vorgabe keine Pflichteinsätze
    Wenn ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand bei "Anna Muster" "Pflicht 0 / geleistet 0 / geplant 0 / offen 0"

  Szenario: Szenario 4 – Ungültige Anzahl
    Wenn ich für das Team "NLB" in der Saison "Aktuell" "-1" Pflichteinsätze erfasse
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Anzahl muss eine ganze Zahl ≥ 0 sein"
    Wenn ich für das Team "NLB" in der Saison "Aktuell" "2,5" Pflichteinsätze erfasse
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Anzahl muss eine ganze Zahl ≥ 0 sein"

  Szenario: Szenario 5 und 6 – Ein Wert pro Team, nachträglich änderbar
    Angenommen ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Und "Anna Muster" hat den Einsatz "Kuchenbuffet" im Anlass "Vergangen" mit Gutschrift "Anna Muster" geleistet
    Wenn ich für das Team "NLB" in der Saison "Aktuell" "2" Pflichteinsätze erfasse
    Dann gilt für das Team "NLB" die Anzahl "2"
    Wenn ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand bei "Anna Muster" "Pflicht 2 / geleistet 1 / geplant 0 / offen 1"

  Szenario: Szenario 7 – Nur aktive Teams
    Wenn ich die Pflichteinsätze der Saison "Aktuell" abrufe
    Dann bietet die Liste das Team "Materialverantwortliche" nicht an
    Wenn ich für das Team "Materialverantwortliche" in der Saison "Aktuell" "1" Pflichteinsätze erfasse
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte ein aktives Team wählen"

  Szenario: Szenario 7a bis 7d – Überschreibung pro Spielerin
    Angenommen ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Wenn ich für "Anna Muster" in der Saison "Aktuell" 1 Pflichteinsatz mit dem Grund "Verletzung bis Saisonende" überschreibe
    Und ich für "Lea Meier" in der Saison "Aktuell" 0 Pflichteinsätze überschreibe
    Und ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand bei "Anna Muster" "Pflicht 1 / geleistet 0 / geplant 0 / offen 1"
    Und zeigt der Stand bei "Anna Muster" den Grund "Verletzung bis Saisonende"
    Und zeigt der Stand bei "Lea Meier" "Pflicht 0 / geleistet 0 / geplant 0 / offen 0"
    Wenn ich die Überschreibung für "Anna Muster" in der Saison "Aktuell" entferne
    Und ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand bei "Anna Muster" "Pflicht 3 / geleistet 0 / geplant 0 / offen 3"

  Szenario: Die Überschreibung betrifft nur Spielerinnen
    Wenn ich für "Peter Muster" in der Saison "Aktuell" 1 Pflichteinsatz überschreibe
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte eine Spielerin oder einen Spieler dieser Saison wählen"

  Szenario: Szenario 7e und 17 – Keine Berechtigung
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Dann wird die Anfrage abgewiesen
    Wenn ich für "Anna Muster" in der Saison "Aktuell" 1 Pflichteinsatz überschreibe
    Dann wird die Anfrage abgewiesen
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 8, 8a, 8b – Geleistet, geplant, nicht erschienen
    Angenommen ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Und "Peter Muster" hat den Einsatz "Kuchenbuffet" im Anlass "Vergangen" mit Gutschrift "Anna Muster" geleistet
    Und "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Künftig" mit Gutschrift "Anna Muster" angemeldet
    Und "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Kürzlich" mit Gutschrift "Anna Muster" angemeldet
    Wenn ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand bei "Anna Muster" "Pflicht 3 / geleistet 1 / geplant 2 / offen 2"
    Wenn ich den Einsatz "Kuchenbuffet" im Anlass "Kürzlich" auf "nicht erschienen" setze
    Und ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand bei "Anna Muster" "Pflicht 3 / geleistet 1 / geplant 1 / offen 2"

  Szenario: Szenario 8a – Nach 7 Tagen gilt ein angemeldeter Einsatz als geleistet
    Angenommen ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Und "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Vergangen" mit Gutschrift "Anna Muster" angemeldet
    Wenn ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand bei "Anna Muster" "Pflicht 3 / geleistet 1 / geplant 0 / offen 2"

  Szenario: Ein Einsatz lässt sich erst nach dem Anlass auf geleistet setzen
    Angenommen "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Künftig" angemeldet
    Wenn ich den Einsatz "Kuchenbuffet" im Anlass "Künftig" auf "completed" setze
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Einsatz hat noch nicht stattgefunden"

  Szenario: Szenario 9 und 10 – Einsätze ohne Gutschrift
    Angenommen ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Und "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Künftig" angemeldet
    Wenn ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand 1 Einsatz ohne Gutschrift
    Und zeigt der Stand bei "Anna Muster" "Pflicht 3 / geleistet 0 / geplant 0 / offen 3"

  Szenario: Szenario 10a – Coaches haben keine Pflicht
    Angenommen ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Wenn ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand "Carla Coach" nicht

  Szenario: Szenario 11 und 11a – Spielerin in mehreren Teams
    Angenommen ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Und ich für das Team "U21B" in der Saison "Aktuell" "2" Pflichteinsätze erfasse
    Wenn ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand bei "Lea Meier" "Pflicht 3 / geleistet 0 / geplant 0 / offen 3"
    Wenn ich für "Lea Meier" in der Saison "Aktuell" 1 Pflichteinsatz überschreibe
    Und ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand bei "Lea Meier" "Pflicht 1 / geleistet 0 / geplant 0 / offen 1"

  Szenario: Szenario 14 – Spielerin sieht nur den eigenen Stand
    Angenommen ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Und "Peter Muster" hat den Einsatz "Kuchenbuffet" im Anlass "Vergangen" mit Gutschrift "Anna Muster" geleistet
    Und ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich meinen Stand öffne
    Dann zeigt der Stand bei "Anna Muster" "Pflicht 3 / geleistet 1 / geplant 0 / offen 2"
    Und zeigt der Stand "Lea Meier" nicht

  Szenario: Szenario 15 – Eltern sehen den Stand ihres Kindes
    Angenommen ich für das Team "Jun D" in der Saison "Aktuell" "1" Pflichteinsätze erfasse
    Und ich bin als "Peter Muster" ohne Rolle angemeldet
    Wenn ich meinen Stand öffne
    Dann zeigt der Stand bei "Lia Muster" "Pflicht 1 / geleistet 0 / geplant 0 / offen 1"
    Und zeigt der Stand "Anna Muster" nicht

  Szenario: Szenario 16 – Coach sieht das eigene Team
    Angenommen ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich den Stand der Saison "Aktuell" öffne
    Dann zeigt der Stand bei "Anna Muster" "Pflicht 3 / geleistet 0 / geplant 0 / offen 3"
    Und zeigt der Stand "Lia Muster" nicht

  Szenario: Der Stand der Saison ist nicht für alle
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich den Stand der Saison "Aktuell" öffne
    Dann wird die Anfrage abgewiesen

  Szenario: Mitgliederliste – Standard: nur Teammitglieder mit Pflichteinsätzen
    Angenommen ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Und ich für "Anna Muster" in der Saison "Aktuell" 0 Pflichteinsätze überschreibe
    Wenn ich die Mitglieder der Helferkoordination abrufe
    Dann enthält die Mitgliederliste 1 Eintrag

  Szenario: Mitgliederliste – Zusätzlich alle Aktivmitglieder
    Angenommen ich für das Team "NLB" in der Saison "Aktuell" "3" Pflichteinsätze erfasse
    Und ich bin mit der Rolle Admin angemeldet
    Und die Gruppe "Aktivmitglied" der Art OTHER ist erfasst
    Und "Carla Coach" ist in der Saison "Aktuell" der Gruppe "Aktivmitglied" zugeordnet
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Mitglieder der Helferkoordination abrufe
    Dann enthält die Mitgliederliste 2 Einträge
    Wenn ich die Mitglieder der Helferkoordination mit allen Aktivmitgliedern abrufe
    Dann enthält die Mitgliederliste 3 Einträge
