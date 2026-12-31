# language: de
Funktionalität: Rolle Kommunikation
  Die Kommunikation schreibt an alle Gruppen und markiert E-Mail-Adressen als ungültig. (Story «Rolle_Kommunikation»)

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U17" der Art TEAM ist erfasst
    Und "Anna Muster" ist Spielerin im Team "U17"
    Und "Carla Coach" ist Coach im Team "U17"

  Szenario: Szenario 1 – Die Kommunikation schreibt an jede Gruppe
    Angenommen ich bin mit der Rolle Kommunikation angemeldet
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann wird gespeichert
    Und erhalten genau "anna.muster@example.org, carla.coach@example.org" die Gruppen-Mail

  Szenario: Szenario 2 – Eine ungültige Adresse erhält keine Gruppen-Mail
    Angenommen ich bin mit der Rolle Kommunikation angemeldet
    Wenn ich die Adresse "anna.muster@example.org" als ungültig markiere
    Dann wird gespeichert
    Wenn ich die Empfänger der Gruppe "U17" ansehe
    Dann zeigt die Vorschau die Empfänger "Carla Coach" und ohne Adresse "Anna Muster"
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann erhalten genau "carla.coach@example.org" die Gruppen-Mail

  Szenario: Szenario 2 – Auch eine schon vorgemerkte Mail wird nicht zugestellt
    Angenommen ich bin mit der Rolle Kommunikation angemeldet
    Und ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Wenn ich die Adresse "anna.muster@example.org" als ungültig markiere
    Dann erhalten genau "carla.coach@example.org" die Gruppen-Mail

  Szenario: Szenario 2 – Ist nur die Kontakt-E-Mail ungültig, geht die Mail an die normale Adresse
    Angenommen "Anna Muster" hat die Kontakt-E-Mail "anna@privat.example"
    Und ich bin mit der Rolle Kommunikation angemeldet
    Wenn ich die Adresse "anna@privat.example" als ungültig markiere
    Und ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann erhalten genau "anna.muster@example.org, carla.coach@example.org" die Gruppen-Mail

  Szenario: Szenario 3 – Eine korrigierte Adresse ist wieder gültig
    Angenommen ich die Adresse "anna.muster@example.org" als ungültig markiere
    Wenn "Anna Muster" bekommt die E-Mail-Adresse "anna.neu@example.org"
    Dann ist keine Adresse als ungültig markiert
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann erhalten genau "anna.neu@example.org, carla.coach@example.org" die Gruppen-Mail

  Szenario: Szenario 4 – Ohne Rolle kein Zugriff auf die Adressen
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich die Adresse "anna.muster@example.org" als ungültig markiere
    Dann wird die Anfrage abgewiesen
