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

  Szenario: Szenario 2 – Modus 2 schreibt alle Spielerinnen und ihre Erziehungsberechtigten an
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne
    Dann nennt die Vorschau die Empfänger "Anna Muster, Lea Meier, Nina Frei, Lia Muster, Peter Muster"

  Szenario: Szenario 1 – Modus 1 nur mit offenen Pflichteinsätzen
    Angenommen ich für das Team "U17" in der Saison "Aktuell" "1" Pflichteinsätze erfasse
    Und ich für "Lea Meier" in der Saison "Aktuell" 0 Pflichteinsätze überschreibe
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 1 öffne
    Dann nennt die Vorschau die Empfänger "Anna Muster, Lia Muster, Peter Muster"

  Szenario: Szenario 3 – Modus 3 ignoriert Konflikte und nimmt weitere Personen dazu
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 20 Tagen
    Und "Hans Helfer" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 3 öffne
    Dann nennt die Vorschau unter den Empfängern "Anna Muster, Lea Meier, Nina Frei, Lia Muster, Peter Muster, Hans Helfer"

  Szenario: Szenario 4 und 6 – Konflikt mit einem Training schliesst aus
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 20 Tagen
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne
    Dann nennt die Vorschau die Empfänger "Nina Frei"
    Und nennt die Vorschau den Ausschluss "Anna Muster" mit dem Grund "Training Training U17"
    Und nennt die Vorschau den Ausschluss "Anna Muster" mit dem Grund "keine Antwort"
    Und nennt die Vorschau den Ausschluss "Lea Meier" mit dem Grund "Training"
    Und nennt die Vorschau den Ausschluss "Peter Muster" mit dem Grund "Training"

  Szenario: Szenario 4a – Eine Absage ist kein Konflikt
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 20 Tagen
    Und "Anna Muster" hat für den Termin "Training U17" abgesagt
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne
    Dann nennt die Vorschau die Empfänger "Anna Muster, Nina Frei"

  Szenario: Szenario 4b – Spiele aller Teams zählen
    Angenommen im Team "Damen 1" gibt es ein Match "Spiel Damen" in 20 Tagen
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne
    Dann nennt die Vorschau die Empfänger "Anna Muster, Lia Muster, Peter Muster"
    Und nennt die Vorschau den Ausschluss "Lea Meier" mit dem Grund "Match"

  Szenario: Szenario 5 – Kein Konflikt an einem anderen Datum
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 21 Tagen
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne
    Dann nennt die Vorschau 5 Empfänger

  Szenario: Szenario 7 – Ausgeschlossene trotzdem anschreiben
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 20 Tagen
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne:
      | includeConflicts | ja |
    Dann nennt die Vorschau 5 Empfänger

  Szenario: Szenario 8 – Einzelne Empfänger abwählen
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne:
      | exclude | Anna Muster |
    Dann nennt die Vorschau die Empfänger "Lea Meier, Nina Frei, Lia Muster, Peter Muster"
    Und nennt die Vorschau den Ausschluss "Anna Muster" mit dem Grund "abgewählt"

  Szenario: Szenario 9, 10 und 11 – Inhalt der E-Mail
    Angenommen "Hans Helfer" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne:
      | message | Bitte helft mit |
    Dann enthält die E-Mail "Heimspiel NLB"
    Und enthält die E-Mail "Bitte helft mit"
    Und enthält die E-Mail "Schicht 1"
    Und enthält die E-Mail "Kuchenbuffet (ab 16 Jahren)"
    Und nennt die Vorschau 1 offenen Einsatz

  Szenario: Szenario 12 und 13 – Mehrfacher Versand und Verlauf
    Angenommen für den Anlass "Heimspiel NLB" wurde mit Modus 2 vor 30 Stunden ausgeschrieben
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende
    Dann wird gespeichert
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 2 Ausschreibungen

  Szenario: Szenario 12a – Mindestabstand von 24 Stunden
    Angenommen für den Anlass "Heimspiel NLB" wurde mit Modus 2 vor 3 Stunden ausgeschrieben
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne
    Dann nennt die Vorschau 0 Empfänger
    Und nennt die Vorschau den Ausschluss "Anna Muster" mit dem Grund "gesperrt (letzter Versand vor 3 Stunden)"
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende
    Dann wird nicht gespeichert und ich sehe die Meldung "Keine Empfänger für diesen Modus; bitte einen anderen Modus wählen"
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne:
      | overrideInterval | ja |
    Dann nennt die Vorschau 5 Empfänger

  Szenario: Szenario 12b – Kopie an die Coaches nur auf Wunsch
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne
    Dann nennt die Vorschau die Coaches ""
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne:
      | copyCoaches | ja |
    Dann nennt die Vorschau die Coaches "Carla Coach"

  Szenario: Versand – die Mails werden vorgemerkt und erst vom Cron-Job versendet
    Angenommen im Team "U17" gibt es ein Training "Training U17" in 20 Tagen
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende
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
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende:
      | message | Bitte helft mit |
    Und die E-Mail-Warteschlange abgearbeitet wird
    Dann wurden 5 Mails verschickt
    Und enthält die Mail an "peter.muster@example.org" den Text "Bitte helft mit"

  Szenario: Versand – Kopie an die Coaches nur auf Wunsch
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende
    Und die E-Mail-Warteschlange abgearbeitet wird
    Dann wurden 5 Mails verschickt
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende:
      | copyCoaches      | ja |
      | overrideInterval | ja |
    Und die E-Mail-Warteschlange abgearbeitet wird
    Dann wurden 11 Mails verschickt
    Und enthält die Mail an "carla.coach@example.org" den Text "Kopie: Helfer gesucht: Heimspiel NLB"

  Szenario: Pakete – pro Lauf werden höchstens so viele Mails versendet, wie die Paketgrösse erlaubt
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende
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
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende
    Und die E-Mail-Warteschlange abgearbeitet wird
    Dann hat der Lauf 0 Mails versendet und 5 fehlgeschlagen
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 5 wartende Mails
    Angenommen der Mailserver ist erreichbar
    Wenn die E-Mail-Warteschlange abgearbeitet wird
    Dann hat der Lauf 5 Mails versendet und 0 fehlgeschlagen
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 5 versendete Mails

  Szenario: Mailserver dauerhaft nicht erreichbar – nach 5 Versuchen wird aufgegeben
    Angenommen der Mailserver ist nicht erreichbar
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende
    Und die E-Mail-Warteschlange 5 Mal abgearbeitet wird
    Dann zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 0 wartende Mails
    Und zeigt der Versandverlauf des Anlasses "Heimspiel NLB" 5 fehlgeschlagene Mails

  Szenario: Szenario 14 – Alle Einsätze besetzt
    Angenommen "Hans Helfer" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Und "Peter Muster" ist für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel NLB" angemeldet
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende
    Dann wird nicht gespeichert und ich sehe die Meldung "Für diesen Anlass sind alle Einsätze besetzt"
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende:
      | confirmNoOpen | ja |
    Dann wird gespeichert

  Szenario: Szenario 15 – Keine Empfänger
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 1 versende
    Dann wird nicht gespeichert und ich sehe die Meldung "Keine Empfänger für diesen Modus; bitte einen anderen Modus wählen"

  Szenario: Szenario 16 – Gemeinsame E-Mail-Adresse
    Angenommen "Peter Muster" hat die E-Mail-Adresse "lia.muster@example.org"
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne
    Dann nennt die Vorschau 4 Empfänger
    Und nennt die Vorschau unter den Empfängern "Lia Muster, Peter Muster"

  Szenario: Szenario 17 – Person ohne E-Mail-Adresse
    Angenommen "Nina Frei" hat keine E-Mail-Adresse
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne
    Dann nennt die Vorschau "Nina Frei" als nicht erreichbar

  Szenario: Szenario 19 – Abgesagter Anlass
    Angenommen ich den Anlass "Heimspiel NLB" absage
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Anlass wurde abgesagt; Ausschreibungen sind nicht möglich"

  Szenario: Szenario 20 – Keine Berechtigung
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne
    Dann wird die Anfrage abgewiesen
    Wenn ich die Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 versende
    Dann wird die Anfrage abgewiesen
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich die Vorschau der Ausschreibung für den Anlass "Heimspiel NLB" mit Modus 2 öffne
    Dann wird die Anfrage abgewiesen
