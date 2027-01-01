# language: de
Funktionalität: Gruppen-Mails versenden
  Als Administrator, Geschäftsstelle, Helferkoordinatorin oder Coach sende ich eine E-Mail an die aktuellen Mitglieder
  einer Gruppe. (Story «Gruppen_Mails_versenden»)

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U17" der Art TEAM ist erfasst
    Und die Gruppe "Damen" der Art TEAM ist erfasst
    Und "Anna Muster" ist Spielerin im Team "U17"
    Und "Mia Klein" ist minderjährige Spielerin im Team "U17"
    Und "Carla Coach" ist Coach im Team "U17"
    Und die Person "Maria Klein" ist erfasst und 45 Jahre alt
    Und die Person "Paul Muster" ist erfasst und 60 Jahre alt
    Und ich "Maria Klein" als erziehungsberechtigt mit "Mia Klein" verknüpfe
    Und ich "Paul Muster" als erziehungsberechtigt mit "Anna Muster" verknüpfe

  Szenario: Szenario 1 und 4 – Aktuelle Mitglieder und die Eltern der Minderjährigen
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Training" und dem Text '<p>Hallo</p>' versende
    Dann wird gespeichert
    Und erhalten genau "anna.muster@example.org, carla.coach@example.org, maria.klein@example.org, mia.klein@example.org" die Gruppen-Mail

  Szenario: Szenario 2 – Die Kontakt-E-Mail geht vor, jede Adresse erhält die Mail einmal
    Angenommen "Anna Muster" hat die Kontakt-E-Mail "anna@privat.example"
    Und "Mia Klein" hat die Kontakt-E-Mail "maria.klein@example.org"
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Training" und dem Text '<p>Hallo</p>' versende
    Dann erhalten genau "anna@privat.example, carla.coach@example.org, maria.klein@example.org" die Gruppen-Mail

  Szenariogrundriss: Szenario 3 – Wer darf an welche Gruppe senden
    Angenommen ich bin mit der Rolle <Rolle> angemeldet
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann wird gespeichert

    Beispiele:
      | Rolle              |
      | Geschäftsstelle    |
      | Helferkoordinatorin |

  Szenario: Szenario 3 – Ein Coach schreibt nur den eigenen Teams
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich an die Gruppe "Damen" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann wird die Anfrage abgewiesen
    Wenn ich die Empfänger der Gruppe "Damen" ansehe
    Dann wird die Anfrage abgewiesen
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann wird gespeichert

  Szenario: Szenario 3 – Ohne Rolle kein Versand
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 5 – Formatierung und Anhang, anderes HTML wird entfernt
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<div><b>Wichtig</b></div><ul><li style="color:red">Ball</li></ul><p><a href="https://example.org/plan" onclick="x()">Plan</a></p><script>alert(1)</script><img src=x onerror=y>' versende mit dem Anhang "plan.pdf" von 10 KB
    Dann wird gespeichert
    Und hat die Gruppen-Mail das HTML '<p><strong>Wichtig</strong></p><ul><li>Ball</li></ul><p><a href="https://example.org/plan">Plan</a></p>', den Text "Wichtig\n- Ball\nPlan (https://example.org/plan)" und den Anhang "plan.pdf"

  Szenario: Szenario 5 – Zu grosse Anhänge und leerer Text werden abgelehnt
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende mit dem Anhang "gross.pdf" von 5121 KB
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Anhänge dürfen zusammen höchstens 5 MB gross sein"
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p><br></p>' versende
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 6 – Absendername und Antwortadresse
    Angenommen "Carla Coach" hat die Kontakt-E-Mail "carla@privat.example"
    Und ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann hat die Gruppen-Mail den Absendernamen "Carla Coach (Clubhüsli)" und die Antwortadresse "carla@privat.example"

  Szenario: Szenario 7 – Vorschau mit den Mitgliedern ohne Adresse
    Angenommen "Mia Klein" hat keine E-Mail-Adresse
    Wenn ich die Empfänger der Gruppe "U17" ansehe
    Dann zeigt die Vorschau die Empfänger "Anna Muster, Carla Coach, Maria Klein" und ohne Adresse "Mia Klein"

  Szenario: Szenario 7 – Ohne Empfänger wird nicht versendet
    Wenn ich an die Gruppe "Damen" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann wird nicht gespeichert und ich sehe die Meldung "Die gewählten Gruppen haben keine Empfänger mit E-Mail-Adresse"

  Szenario: Szenario 9 – Mehrere Gruppen, jede Person erhält die Mail einmal
    Angenommen "Anna Muster" ist Spielerin im Team "Damen"
    Wenn ich an die Gruppen "U17" und "Damen" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann wird gespeichert
    Und erhalten genau "anna.muster@example.org, carla.coach@example.org, maria.klein@example.org, mia.klein@example.org" die Gruppen-Mail
    Und zeigt das Mail-Protokoll "Admin Example, Damen, U17, Info: 4 gesendet, 0 wartend"

  Szenario: Szenario 9 – Ein Coach darf keine fremde Gruppe dazuwählen
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Wenn ich an die Gruppen "U17" und "Damen" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 10 – Versendete Mails werden gelöscht, das Protokoll bleibt richtig
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Und die versendeten Mails nach 30 Tagen gelöscht werden
    Dann zeigt das Mail-Protokoll "Admin Example, U17, Info: 4 gesendet, 0 wartend"
    Wenn die versendeten Mails nach 0 Tagen gelöscht werden
    Dann zeigt das Mail-Protokoll "Admin Example, U17, Info: 4 gesendet, 0 wartend"

  Szenario: Szenario 10 – Auch fehlgeschlagene Mails werden gelöscht und bleiben gezählt
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Und ich die Adresse "anna.muster@example.org" als ungültig markiere
    Und die fehlgeschlagenen Mails nach 90 Tagen gelöscht werden
    Dann zeigt das Mail-Protokoll 1 fehlgeschlagene Mail
    Wenn die fehlgeschlagenen Mails nach 0 Tagen gelöscht werden
    Dann zeigt das Mail-Protokoll 1 fehlgeschlagene Mail

  Szenario: Szenario 8 – Protokoll
    Angenommen ich bin als "Carla Coach" mit der Rolle Coach angemeldet
    Und ich an die Gruppe "U17" eine Mail mit dem Betreff "Vom Coach" und dem Text '<p>Hallo</p>' versende
    Dann zeigt das Mail-Protokoll "Carla Coach, U17, Vom Coach: 0 gesendet, 4 wartend"
    Angenommen ich bin mit der Rolle Helferkoordinatorin angemeldet
    Dann zeigt das Mail-Protokoll ""
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Dann zeigt das Mail-Protokoll "Carla Coach, U17, Vom Coach: 0 gesendet, 4 wartend"

  Szenario: Szenario 11 – Ehemalige nur auf Wunsch, mit Enddatum
    Angenommen "Anna Muster" hat im Team "U17" das Enddatum "-10 days"
    Und "Carla Coach" hat im Team "U17" das Enddatum "+10 days"
    Wenn ich an die Gruppe "U17" eine Mail mit dem Betreff "Info" und dem Text '<p>Hallo</p>' versende
    Dann erhalten genau "carla.coach@example.org, maria.klein@example.org, mia.klein@example.org" die Gruppen-Mail
    Wenn ich die Empfänger der Gruppe "U17" ansehe
    Dann zeigt die Vorschau bei "Carla Coach" das Enddatum "+10 days"
    Wenn ich die Empfänger der Gruppe "U17" mit den Ehemaligen ansehe
    Dann zeigt die Vorschau bei "Anna Muster" das Enddatum "-10 days"

  Szenario: Szenario 12 – Einzelne Empfänger abwählen
    Wenn ich an die Gruppe "U17" eine Mail ohne "Carla Coach, Maria Klein" versende
    Dann wird gespeichert
    Und erhalten genau "anna.muster@example.org, mia.klein@example.org" die Gruppen-Mail

  Szenario: Szenario 12 – Ohne ausgewählten Empfänger wird nicht versendet
    Wenn ich an die Gruppe "U17" eine Mail ohne "Anna Muster, Carla Coach, Maria Klein, Mia Klein" versende
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte mindestens einen Empfänger auswählen"
