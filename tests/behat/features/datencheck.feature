# language: de
Funktionalität: Jährlicher Datencheck
  Personen ohne aktive Gruppenzuordnung bestätigen ihre Kontaktdaten oder verlangen die Löschung.
  (Story «Jaehrlicher_Datencheck»)

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U17" der Art TEAM ist erfasst
    Und "Anna Muster" ist Spielerin im Team "U17"
    Und "Mia Klein" ist minderjährige Spielerin im Team "U17"
    Und die Person "Maria Klein" ist erfasst und 45 Jahre alt
    Und die Person "Otto Alt" ist erfasst und 50 Jahre alt
    Und ich "Maria Klein" als erziehungsberechtigt mit "Mia Klein" verknüpfe

  Szenario: Szenario 1 und 2 – Nur Betroffene werden angeschrieben, einmal pro Jahr
    Dann zeigt der Datencheck "Otto Alt: open"
    Wenn ich den Datencheck starte
    Und ich den Datencheck starte
    Dann warten 1 Mail mit dem Betreff "Stimmen deine Kontaktdaten noch?" an "otto.alt@example.org"
    Und warten 0 Mails mit dem Betreff "Stimmen deine Kontaktdaten noch?" an "maria.klein@example.org"
    Und zeigt der Datencheck "Otto Alt: sent"

  Szenario: Szenario 3 – Bestätigen, der Link gilt einmal
    Wenn ich den Datencheck starte
    Und "otto.alt@example.org" den Link öffnet
    Dann wird gespeichert
    Wenn "otto.alt@example.org" bestätigt die Daten
    Dann zeigt der Datencheck "Otto Alt: confirmed"
    Wenn "otto.alt@example.org" den Link öffnet
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 3 – Änderungen kommen per E-Mail
    Wenn ich den Datencheck starte
    Und "otto.alt@example.org" meldet Änderungen
    Dann zeigt der Datencheck "Otto Alt: corrected"

  Szenario: Szenario 4 und 5 – Löschwunsch, erst die Bestätigung löscht
    Wenn ich den Datencheck starte
    Und "otto.alt@example.org" wünscht die Löschung
    Dann zeigt der Datencheck "Otto Alt: delete"
    Und bleiben die Daten von "Otto Alt" erhalten
    Wenn ich für "Otto Alt" die Anonymisierung bestätige
    Dann wird gespeichert
    Und sind die Daten von "Otto Alt" anonymisiert
    Und warten 1 Mail mit dem Betreff "Deine Daten sind gelöscht" an "otto.alt@example.org"
    Und zeigt der Datencheck ""

  Szenario: Szenario 5 – Ablehnen lässt die Daten unverändert
    Wenn ich den Datencheck starte
    Und "otto.alt@example.org" wünscht die Löschung
    Und ich für "Otto Alt" die Anonymisierung ablehne
    Dann bleiben die Daten von "Otto Alt" erhalten
    Und zeigt der Datencheck "Otto Alt: rejected"

  Szenario: Szenario 6 – Eine Erinnerung nach 30 Tagen, weitere 30 Tage später unbeantwortet
    Angenommen der Datencheck wurde am 1.3. im Vorjahr gestartet
    Wenn der Cron-Job am 1.4. im Vorjahr läuft
    Und der Cron-Job am 1.4. im Vorjahr läuft
    Dann warten 1 Mail mit dem Betreff "Erinnerung – stimmen deine Kontaktdaten noch?" an "otto.alt@example.org"
    Wenn der Cron-Job am 2.5. im Vorjahr läuft
    Dann zeigte der Datencheck am 2.5. im Vorjahr "Otto Alt: noAnswer"

  Szenario: Szenario 7 – Zwei unbeantwortete Jahre, Ankündigung, dann Bestätigung
    Angenommen der Datencheck wurde am 1.3. im vorletzten Jahr gestartet
    Und der Cron-Job am 1.4. im vorletzten Jahr läuft
    Und der Cron-Job am 2.5. im vorletzten Jahr läuft
    Und der Datencheck wurde am 1.3. im Vorjahr gestartet
    Und der Cron-Job am 1.4. im Vorjahr läuft
    Wenn der Cron-Job am 2.5. im Vorjahr läuft
    Dann warten 1 Mail mit dem Betreff "Deine Daten sollen gelöscht werden" an "otto.alt@example.org"
    Und bleiben die Daten von "Otto Alt" erhalten
    Und zeigt der Datencheck "Otto Alt: toAnonymize"
    Wenn ich für "Otto Alt" die Anonymisierung bestätige
    Dann sind die Daten von "Otto Alt" anonymisiert

  Szenario: Szenario 8 – Eine Antwort auf die Ankündigung beginnt die Zählung neu
    Angenommen der Datencheck wurde am 1.3. im vorletzten Jahr gestartet
    Und der Cron-Job am 1.4. im vorletzten Jahr läuft
    Und der Cron-Job am 2.5. im vorletzten Jahr läuft
    Und der Datencheck wurde am 1.3. im Vorjahr gestartet
    Und der Cron-Job am 1.4. im Vorjahr läuft
    Und der Cron-Job am 2.5. im Vorjahr läuft
    Wenn "otto.alt@example.org" bestätigt die Daten
    Und ich für "Otto Alt" die Anonymisierung bestätige
    Dann wird die Anfrage abgewiesen
    Und bleiben die Daten von "Otto Alt" erhalten

  Szenario: Szenario 9 – Nicht erreichbar, nie zur Anonymisierung, nach Korrektur erneut anschreiben
    Angenommen "Otto Alt" hat keine E-Mail-Adresse
    Wenn ich den Datencheck starte
    Dann zeigt der Datencheck "Otto Alt: unreachable"
    Wenn "Otto Alt" bekommt die E-Mail-Adresse "otto.neu@example.org"
    Und ich für "Otto Alt" erneut anschreibe
    Dann wird gespeichert
    Und warten 1 Mail mit dem Betreff "Stimmen deine Kontaktdaten noch?" an "otto.neu@example.org"

  Szenario: Szenario 9 – Nicht zustellbar bleibt auch nach dem Löschen der Mails nicht erreichbar
    Angenommen der Datencheck wurde am 1.3. im Vorjahr gestartet
    Wenn alle Mails scheitern, der Cron-Job läuft und sie gelöscht werden
    Und der Cron-Job läuft
    Dann zeigte der Datencheck am 1.4. im Vorjahr "Otto Alt: unreachable"

  Szenario: Ohne Rolle kein Zugriff
    Angenommen ich bin als "Otto Alt" ohne Rolle angemeldet
    Wenn ich den Datencheck starte
    Dann wird die Anfrage abgewiesen
