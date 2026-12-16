# language: de
Funktionalität: Helfereinsätze ausschreiben
  Als Helferkoordinatorin sehe ich vor der Ausschreibung, wer angeschrieben wird, und protokolliere die Ausschreibung.
  Beim Versenden werden die E-Mails vorgemerkt und protokolliert; ein Cron-Job versendet sie in Paketen.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U17" der Art TEAM ist erfasst
    Und die Gruppe "Damen 1" der Art TEAM ist erfasst
    Und "Anna Muster" ist Spielerin im Team "U17"
    Und "Lea Meier" ist Spielerin im Team "U17"
    Und "Lea Meier" ist Spielerin im Team "Damen 1"
    Und "Nina Frei" ist Spielerin im Team "Damen 1"
    Und "Lia Muster" ist minderjährige Spielerin im Team "U17"
    Und "Carla Coach" ist Coach im Team "U17"
    Und die Person "Peter Muster" ist erfasst und 45 Jahre alt
    Und ich "Peter Muster" als erziehungsberechtigt mit "Lia Muster" verknüpfe
    Und die Person "Hans Helfer" ist erfasst und 50 Jahre alt
    Und die Einsatzart ist erfasst:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | 0            |
      | durationHours      | 2            |
      | minimumAge         | 16           |
    Und die Anlassart "Heimspiel" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Und der Anlass ist erfasst:
      | label     | Heimspiel NLB |
      | eventType | Heimspiel     |
      | date      | in 20 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet

  Szenario: Szenario 1 – Standard: nur Spielerinnen mit offenen Pflichteinsätzen
    Angenommen ich für das Team "U17" in der Saison "Aktuell" "1" Pflichteinsätze erfasse
    Und ich für "Lea Meier" in der Saison "Aktuell" 0 Pflichteinsätze überschreibe
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne
    Dann nennt die Vorschau die Empfänger "Anna Muster, Lia Muster, Peter Muster"
    Und gehört "Anna Muster" in der Vorschau zur Gruppe "player"
    Und gehört "Peter Muster" in der Vorschau zur Gruppe "player"

  Szenario: Szenario 1 – Standard: ohne offene Pflichteinsätze gibt es keine Empfänger
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne
    Dann nennt die Vorschau 0 Empfänger

  Szenario: Szenario 2 – Auch Spielerinnen mit genügend Einsätzen
    Angenommen ich für das Team "U17" in der Saison "Aktuell" "1" Pflichteinsätze erfasse
    Und ich für "Lea Meier" in der Saison "Aktuell" 0 Pflichteinsätze überschreibe
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
    Dann nennt die Vorschau die Empfänger "Anna Muster, Lea Meier, Nina Frei, Lia Muster, Peter Muster"

  Szenario: Szenario 3 – Auch Coaches, mit eigenem Mailtext
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeCoaches | ja |
    Dann nennt die Vorschau die Empfänger "Carla Coach"
    Und gehört "Carla Coach" in der Vorschau zur Gruppe "coach"
    Und enthält die E-Mail für die Gruppe "coach" den Text "deine Spielerinnen aufzufordern"
    Und enthält die E-Mail für die Gruppe "coach" den Text "Kuchenbuffet"

  Szenario: Szenario 3 – Ein Coach mit Terminkonflikt wird wie eine Spielerin ausgeschlossen
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 20 Tagen
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeCoaches | ja |
    Dann nennt die Vorschau 0 Empfänger
    Und nennt die Vorschau den Ausschluss "Carla Coach" mit dem Grund "Training Training U17"
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeCoaches   | ja |
      | includeConflicts | ja |
    Dann nennt die Vorschau die Empfänger "Carla Coach"

  Szenario: Szenario 3 – Ein Coach, der abgesagt hat, hat keinen Konflikt
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 20 Tagen
    Und "Carla Coach" hat für den Termin "Training U17" abgesagt
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeCoaches | ja |
    Dann nennt die Vorschau die Empfänger "Carla Coach"

  Szenario: Szenario 3a – Auch Personen mit Helfereinsätzen in dieser Saison, als Bitte
    Angenommen der Anlass ist erfasst:
      | label     | Turnier       |
      | eventType | Heimspiel     |
      | date      | in 10 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Und "Hans Helfer" ist für den Einsatz "Kuchenbuffet" im Anlass "Turnier" angemeldet
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeOtherHelpers | ja |
    Dann nennt die Vorschau die Empfänger "Hans Helfer"
    Und gehört "Hans Helfer" in der Vorschau zur Gruppe "helper"
    Und enthält die E-Mail für die Gruppe "helper" den Text "nochmals um Mithilfe bitten"

  Szenario: Szenario 3a – Wer im selben Anlass schon in einer Schicht mit offenen Einsätzen arbeitet, wird nicht angeschrieben
    Angenommen "Hans Helfer" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeOtherHelpers | ja |
    Dann nennt die Vorschau 0 Empfänger
    Und nennt die Vorschau den Ausschluss "Hans Helfer" mit dem Grund "Einsatz in Schicht 1 dieses Anlasses"

  Szenario: Szenario 3a – Personen ohne Einsatz in dieser Saison werden nicht angeschrieben
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeOtherHelpers | ja |
    Dann nennt die Vorschau 0 Empfänger

  Szenario: Szenario 3b – Wer zu mehreren Gruppen gehört, erhält nur eine Mail, als Spielerin zuerst
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und "Carla Coach" ist Spielerin im Team "Damen 1"
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
      | includeCoaches          | ja |
    Dann nennt die Vorschau 6 Empfänger
    Und gehört "Carla Coach" in der Vorschau zur Gruppe "player"
    Und enthält die E-Mail für die Gruppe "player" den Text "melde dich (oder dein Kind)"

  Szenario: Szenario 4 und 6 – Konflikt mit einem Training schliesst aus
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 20 Tagen
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
    Dann nennt die Vorschau die Empfänger "Nina Frei"
    Und nennt die Vorschau den Ausschluss "Anna Muster" mit dem Grund "Training Training U17"
    Und nennt die Vorschau den Ausschluss "Anna Muster" mit dem Grund "keine Antwort"
    Und nennt die Vorschau den Ausschluss "Lea Meier" mit dem Grund "Training"
    Und nennt die Vorschau den Ausschluss "Peter Muster" mit dem Grund "Training"

  Szenario: Szenario 4a – Eine Absage ist kein Konflikt
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 20 Tagen
    Und "Anna Muster" hat für den Termin "Training U17" abgesagt
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
    Dann nennt die Vorschau die Empfänger "Anna Muster, Nina Frei"

  Szenario: Szenario 4b – Spiele aller Teams zählen
    Angenommen im Team "Damen 1" gibt es ein Match "Spiel Damen" in 20 Tagen
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
    Dann nennt die Vorschau die Empfänger "Anna Muster, Lia Muster, Peter Muster"
    Und nennt die Vorschau den Ausschluss "Lea Meier" mit dem Grund "Match"

  Szenario: Szenario 4c – Verknüpftes Spiel zählt als Konflikt, auch an einem anderen Datum
    Angenommen im Team "Damen 1" gibt es ein Match "Spiel Damen" in 20 Tagen
    Und der Anlass ist erfasst:
      | label     | Turnier Damen |
      | eventType | Heimspiel     |
      | date      | in 21 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel Damen   |
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Turnier Damen" öffne:
      | includeSatisfiedPlayers | ja |
    Dann nennt die Vorschau die Empfänger "Anna Muster, Lia Muster, Peter Muster"
    Und nennt die Vorschau den Ausschluss "Nina Frei" mit dem Grund "Verknüpftes Spiel Spiel Damen"
    Und nennt die Vorschau den Ausschluss "Lea Meier" mit dem Grund "keine Antwort"

  Szenario: Szenario 4c – Mit Absage zum verknüpften Spiel gibt es keinen Konflikt
    Angenommen im Team "Damen 1" gibt es ein Match "Spiel Damen" in 20 Tagen
    Und "Nina Frei" hat für den Termin "Spiel Damen" abgesagt
    Und der Anlass ist erfasst:
      | label     | Turnier Damen |
      | eventType | Heimspiel     |
      | date      | in 21 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
      | games     | Spiel Damen   |
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Turnier Damen" öffne:
      | includeSatisfiedPlayers | ja |
    Dann nennt die Vorschau die Empfänger "Anna Muster, Nina Frei, Lia Muster, Peter Muster"
    Und nennt die Vorschau den Ausschluss "Lea Meier" mit dem Grund "Verknüpftes Spiel"

  Szenario: Szenario 5 – Kein Konflikt an einem anderen Datum
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 21 Tagen
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
    Dann nennt die Vorschau 5 Empfänger

  Szenario: Szenario 7 – Ausgeschlossene trotzdem anschreiben
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 20 Tagen
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
      | includeConflicts | ja |
    Dann nennt die Vorschau 5 Empfänger

  Szenario: Szenario 8 – Einzelne Empfänger abwählen
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
      | exclude | Anna Muster |
    Dann nennt die Vorschau die Empfänger "Lea Meier, Nina Frei, Lia Muster, Peter Muster"
    Und nennt die Vorschau den Ausschluss "Anna Muster" mit dem Grund "abgewählt"

  Szenario: Szenario 9, 10 und 11 – Inhalt der E-Mail
    Angenommen "Hans Helfer" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
      | message | Bitte helft mit |
    Dann enthält die E-Mail "Heimspiel NLB"
    Und enthält die E-Mail "Bitte helft mit"
    Und enthält die E-Mail "Schicht 1"
    Und enthält die E-Mail "Kuchenbuffet (ab 16 Jahren)"
    Und nennt die Vorschau 1 offenen Einsatz

  Szenario: Szenario 12 und 13 – Mehrfacher Versand und Verlauf
    Angenommen für den Anlass "Heimspiel NLB" wurde mit allen Spielerinnen vor 30 Stunden ausgeschrieben
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeSatisfiedPlayers | ja |
    Dann wird gespeichert
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 2 Ausschreibungen

  Szenario: Szenario 12a – Mindestabstand von 24 Stunden
    Angenommen für den Anlass "Heimspiel NLB" wurde mit allen Spielerinnen vor 3 Stunden ausgeschrieben
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
    Dann nennt die Vorschau 0 Empfänger
    Und nennt die Vorschau den Ausschluss "Anna Muster" mit dem Grund "gesperrt (letzter Versand vor 3 Stunden)"
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeSatisfiedPlayers | ja |
    Dann wird nicht gespeichert und ich sehe die Meldung "Keine Empfänger; bitte weitere Empfängergruppen zuschalten"
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
      | overrideInterval | ja |
    Dann nennt die Vorschau 5 Empfänger

  Szenario: Versand – die Mails werden vorgemerkt und erst vom Cron-Job versendet
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 20 Tagen
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeSatisfiedPlayers | ja |
    Dann wird gespeichert
    Und wurden 0 Mails verschickt
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 1 wartende Mail
    Wenn die E-Mail-Warteschlange abgearbeitet wird
    Dann hat der Lauf 1 Mail versendet und 0 fehlgeschlagen
    Und wurden 1 Mails verschickt
    Und enthält die Mail an "nina.frei@example.org" den Text "Helfer gesucht: Heimspiel NLB"
    Und enthält die Mail an "nina.frei@example.org" den Text "Kuchenbuffet (ab 16 Jahren)"
    Und enthält die Mail an "nina.frei@example.org" den Text "Schicht 1"
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 1 versendete Mail

  Szenario: Versand – Begleittext und Erziehungsberechtigte
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeSatisfiedPlayers | ja |
      | message | Bitte helft mit |
    Und die E-Mail-Warteschlange abgearbeitet wird
    Dann wurden 5 Mails verschickt
    Und enthält die Mail an "peter.muster@example.org" den Text "Bitte helft mit"

  Szenario: Versand – jede Gruppe erhält ihren eigenen Text
    Angenommen "Hans Helfer" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Und "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Und der Anlass ist erfasst:
      | label     | Turnier       |
      | eventType | Heimspiel     |
      | date      | in 10 Tagen   |
      | startTime | 18:00         |
      | endTime   | 22:00         |
    Und "Hans Helfer" ist für den Einsatz "Kuchenbuffet" im Anlass "Turnier" angemeldet
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeCoaches      | ja |
      | includeOtherHelpers | ja |
      | confirmNoOpen       | ja |
    Und die E-Mail-Warteschlange abgearbeitet wird
    Dann enthält die Mail an "carla.coach@example.org" den Text "deine Spielerinnen aufzufordern"
    Und enthält die Mail an "carla.coach@example.org" den Text "(Aufruf an Coaches)"
    Und enthält die Mail an "hans.helfer@example.org" den Text "nochmals um Mithilfe bitten"

  Szenario: Pakete – pro Lauf werden höchstens so viele Mails versendet, wie die Paketgrösse erlaubt
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeSatisfiedPlayers | ja |
    Und die E-Mail-Warteschlange abgearbeitet wird mit Paketgrösse 2
    Dann hat der Lauf 2 Mails versendet und 0 fehlgeschlagen
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 3 wartende Mails
    Wenn die E-Mail-Warteschlange abgearbeitet wird mit Paketgrösse 2
    Und die E-Mail-Warteschlange abgearbeitet wird mit Paketgrösse 2
    Dann wurden 5 Mails verschickt
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 0 wartende Mails
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 5 versendete Mails

  Szenario: Mailserver nicht erreichbar – die Mails bleiben in der Warteschlange und werden wieder versucht
    Angenommen der Mailserver ist nicht erreichbar
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeSatisfiedPlayers | ja |
    Und die E-Mail-Warteschlange abgearbeitet wird
    Dann hat der Lauf 0 Mails versendet und 5 fehlgeschlagen
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 5 wartende Mails
    Angenommen der Mailserver ist erreichbar
    Wenn die E-Mail-Warteschlange abgearbeitet wird
    Dann hat der Lauf 5 Mails versendet und 0 fehlgeschlagen
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 5 versendete Mails

  Szenario: Mailserver dauerhaft nicht erreichbar – nach 5 Versuchen wird aufgegeben
    Angenommen der Mailserver ist nicht erreichbar
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeSatisfiedPlayers | ja |
    Und die E-Mail-Warteschlange 5 Mal abgearbeitet wird
    Dann zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 0 wartende Mails
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 5 fehlgeschlagene Mails

  Szenario: Szenario 14 – Alle Einsätze besetzt
    Angenommen "Hans Helfer" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Und "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeSatisfiedPlayers | ja |
    Dann wird nicht gespeichert und ich sehe die Meldung "Für diesen Anlass sind alle Einsätze besetzt"
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeSatisfiedPlayers | ja |
      | confirmNoOpen | ja |
    Dann wird gespeichert

  Szenario: Szenario 15 – Keine Empfänger
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende
    Dann wird nicht gespeichert und ich sehe die Meldung "Keine Empfänger; bitte weitere Empfängergruppen zuschalten"

  Szenario: Szenario 16 – Gemeinsame E-Mail-Adresse
    Angenommen "Peter Muster" hat die E-Mail-Adresse "lia.muster@example.org"
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
    Dann nennt die Vorschau 4 Empfänger
    Und nennt die Vorschau unter den Empfängern "Lia Muster, Peter Muster"

  Szenario: Szenario 17 – Person ohne E-Mail-Adresse
    Angenommen "Nina Frei" hat keine E-Mail-Adresse
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
    Dann nennt die Vorschau "Nina Frei" als nicht erreichbar

  Szenario: Szenario 18 – Ausgetretene Personen gehören nicht zum Empfängerkreis
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und ich bei "Nina Frei" in der Gruppe "Damen 1" und der Saison "Aktuell" das Austrittsdatum heute erfasse
    Und ich bei "Carla Coach" in der Gruppe "U17" und der Saison "Aktuell" das Austrittsdatum heute erfasse
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
      | includeCoaches          | ja |
    Dann nennt die Vorschau die Empfänger "Anna Muster, Lea Meier, Lia Muster, Peter Muster"
    Und nennt die Vorschau keine Ausschlüsse

  Szenario: Szenario 19 – Abgesagter Anlass
    Angenommen ich den Anlass "Heimspiel NLB" absage
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeSatisfiedPlayers | ja |
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Anlass wurde abgesagt; Ausschreibungen sind nicht möglich"

  Szenario: Szenario 20 – Keine Berechtigung
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
    Dann wird die Anfrage abgewiesen
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" versende:
      | includeSatisfiedPlayers | ja |
    Dann wird die Anfrage abgewiesen
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" öffne:
      | includeSatisfiedPlayers | ja |
    Dann wird die Anfrage abgewiesen
