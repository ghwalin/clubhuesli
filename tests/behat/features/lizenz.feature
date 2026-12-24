# language: de
Funktionalität: Geschäftsstelle über neue Personen informieren und Lizenz erfassen
  Als Mitarbeiterin der Geschäftsstelle möchte ich per E-Mail erfahren, wenn jemand anderes eine Person erfasst,
  samt der Lizenz, damit ich sie rechtzeitig beim Verband beantragen kann.
  (Story «Geschäftsstelle über neue Person informieren»)

  Grundlage:
    Angenommen die Testumgebung ist aufgesetzt
    Und ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U12" der Art TEAM ist erfasst

  Szenario: Szenario 1 und 4 – Ein Coach erfasst eine Spielerin, die Geschäftsstelle erhält eine Mail mit der Lizenz
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Und alle bisherigen Benachrichtigungen sind erledigt
    Und die Geschäftsstelle hat die Mitarbeiterin "Olga Office" mit der E-Mail-Adresse "olga@example.org"
    Und die Geschäftsstelle hat die Mitarbeiterin "Otto Office" mit der E-Mail-Adresse "otto@example.org"
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Lea            |
      | lastName   | Meier          |
      | birthDate  | vor 10 Jahren  |
      | email      | lea@meier.ch   |
      | team       | U12            |
      | licenseType     | transfer       |
    Dann wird die Person gespeichert
    Und hat "Lea Meier" die Lizenz "transfer"
    Wenn die Benachrichtigungen versendet werden
    Dann wurden 2 Mails verschickt
    Und enthält die Mail an "olga@example.org" den Text "Name: Lea Meier"
    Und enthält die Mail an "olga@example.org" den Text "Team: U12"
    Und enthält die Mail an "olga@example.org" den Text "Erfasst von: Carla Coach"
    Und enthält die Mail an "olga@example.org" den Text "Lizenz: Transfer"
    Und enthält die Mail an "olga@example.org" den Text "/#/persons/"
    Und enthält die Mail an "otto@example.org" den Text "Lizenz: Transfer"

  Szenario: Szenario 9 – Die Mail enthält keine sensiblen Daten
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Und alle bisherigen Benachrichtigungen sind erledigt
    Und die Geschäftsstelle hat die Mitarbeiterin "Olga Office" mit der E-Mail-Adresse "olga@example.org"
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Lea            |
      | lastName   | Meier          |
      | birthDate  | vor 10 Jahren  |
      | email      | lea@meier.ch   |
      | team       | U12            |
      | licenseType     | new_license    |
    Und die Benachrichtigungen versendet werden
    Dann enthält die Mail an "olga@example.org" den Text "Lizenz: Neue Lizenz"
    Und enthält die Mail an "olga@example.org" den Text "Geburt" nicht
    Und enthält die Mail an "olga@example.org" den Text "756" nicht
    Und enthält die Mail an "olga@example.org" den Text "einladung" nicht

  Szenario: Szenario 1 – Auch ein Admin löst die Mail aus
    Angenommen die Geschäftsstelle hat die Mitarbeiterin "Olga Office" mit der E-Mail-Adresse "olga@example.org"
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und die Benachrichtigungen versendet werden
    Dann wurden 1 Mail verschickt
    Und enthält die Mail an "olga@example.org" den Text "Name: Anna Muster"

  Szenario: Szenario 2 – Erfasst die Geschäftsstelle selbst, wird keine Mail verschickt
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Und die Geschäftsstelle hat die Mitarbeiterin "Olga Office" mit der E-Mail-Adresse "olga@example.org"
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und die Benachrichtigungen versendet werden
    Dann wurden 0 Mails verschickt

  Szenario: Szenario 3 – Eine Spielerin braucht eine Lizenz, ohne Vorauswahl
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Lea            |
      | lastName   | Meier          |
      | birthDate  | vor 10 Jahren  |
      | email      | lea@meier.ch   |
      | team       | U12            |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte eine Lizenz wählen"
    Und wird das Feld "licenseType" markiert
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Lea            |
      | lastName   | Meier          |
      | birthDate  | vor 10 Jahren  |
      | email      | lea@meier.ch   |
      | team       | U12            |
      | licenseType     | gibt-es-nicht  |
    Dann wird nicht gespeichert
    Und wird das Feld "licenseType" markiert

  Szenario: Szenario 3 – Die Geschäftsstelle erfasst eine Spielerin mit der Lizenz «Keine Lizenz»
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | teamMember | true           |
      | teamRole   | PLAYER         |
      | firstName  | Lea            |
      | lastName   | Meier          |
      | birthDate  | vor 10 Jahren  |
      | email      | lea@meier.ch   |
      | licenseType     | no_license   |
    Dann wird die Person gespeichert
    Und hat "Lea Meier" die Lizenz "no_license"

  Szenario: Szenario 3 – Auch Admin und Geschäftsstelle müssen bei einer Spielerin eine Lizenz wählen
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | teamMember | true           |
      | teamRole   | PLAYER         |
      | firstName  | Lea            |
      | lastName   | Meier          |
      | birthDate  | vor 10 Jahren  |
      | email      | lea@meier.ch   |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte eine Lizenz wählen"

  Szenario: Szenario 5 – Coaches und Personen ohne Teammitgliedschaft haben keine Lizenz
    Angenommen die Geschäftsstelle hat die Mitarbeiterin "Olga Office" mit der E-Mail-Adresse "olga@example.org"
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | teamMember | true           |
      | teamRole   | COACH          |
      | firstName  | Carlo          |
      | lastName   | Trainer        |
      | birthDate  | vor 30 Jahren  |
      | email      | carlo@trainer.ch |
      | licenseType     | transfer       |
    Dann wird die Person gespeichert
    Und hat "Carlo Trainer" die Lizenz ""
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Eva            |
      | lastName   | Eltern         |
      | email      | eva@eltern.ch  |
    Und die Benachrichtigungen versendet werden
    Dann wurden 2 Mails verschickt
    Und enthält die Mail an "olga@example.org" den Text "Lizenz" nicht

  Szenario: Szenario 6 – Ein gestörter Mailversand verhindert das Erfassen nicht und wird wiederholt
    Angenommen die Geschäftsstelle hat die Mitarbeiterin "Olga Office" mit der E-Mail-Adresse "olga@example.org"
    Und der Mailserver ist nicht erreichbar
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Dann wird die Person gespeichert
    Wenn die Benachrichtigungen versendet werden
    Dann wurden 0 Mails verschickt
    Angenommen der Mailserver ist erreichbar
    Wenn die Benachrichtigungen versendet werden
    Dann wurden 1 Mail verschickt

  Szenario: Szenario 6 – Ohne Empfängerin wird die Person trotzdem gespeichert und die Mail später verschickt
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Dann wird die Person gespeichert
    Wenn die Benachrichtigungen versendet werden
    Dann wurden 0 Mails verschickt
    Angenommen die Geschäftsstelle hat die Mitarbeiterin "Olga Office" mit der E-Mail-Adresse "olga@example.org"
    Wenn die Benachrichtigungen versendet werden
    Dann wurden 1 Mail verschickt

  Szenario: Szenario 7 – Dieselbe Mail wird nicht zweimal verschickt
    Angenommen die Geschäftsstelle hat die Mitarbeiterin "Olga Office" mit der E-Mail-Adresse "olga@example.org"
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und die Benachrichtigungen versendet werden
    Und ich bei "Anna Muster" folgende Daten speichere:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
      | phone      | 079 123 45 67  |
    Und die Benachrichtigungen versendet werden
    Dann wurden 1 Mail verschickt

  Szenario: Szenario 8 – Admin und Geschäftsstelle tragen die Lizenz nach, ohne dass eine Mail verschickt wird
    Angenommen die Geschäftsstelle hat die Mitarbeiterin "Olga Office" mit der E-Mail-Adresse "olga@example.org"
    Und ich bin mit der Rolle Geschäftsstelle angemeldet
    Und ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | teamMember | true           |
      | firstName  | Lea            |
      | lastName   | Meier          |
      | birthDate  | vor 10 Jahren  |
      | email      | lea@meier.ch   |
    Dann hat "Lea Meier" die Lizenz ""
    Wenn ich bei "Lea Meier" folgende Daten speichere:
      | personType | NATURAL                    |
      | teamMember | true                       |
      | firstName  | Lea                        |
      | lastName   | Meier                      |
      | birthDate  | vor 10 Jahren              |
      | email      | lea@meier.ch               |
      | licenseType     | double_eligibility |
    Dann wird die Person gespeichert
    Und hat "Lea Meier" die Lizenz "double_eligibility"
    Wenn die Benachrichtigungen versendet werden
    Dann wurden 0 Mails verschickt

  Szenario: Szenario 8 – Der Coach kann die Lizenz nach dem Speichern nicht mehr ändern
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Und ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Lea            |
      | lastName   | Meier          |
      | birthDate  | vor 10 Jahren  |
      | email      | lea@meier.ch   |
      | team       | U12            |
      | licenseType     | transfer       |
    Wenn ich bei "Lea Meier" folgende Daten speichere:
      | phone  | 079 123 45 67 |
      | licenseType | no_license  |
    Dann wird die Person gespeichert
    Und hat "Lea Meier" die Lizenz "transfer"

  Szenario: Szenario 10 – Offene Lizenzen anzeigen und als beantragt markieren
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Und ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Lea            |
      | lastName   | Meier          |
      | birthDate  | vor 10 Jahren  |
      | email      | lea@meier.ch   |
      | team       | U12            |
      | licenseType     | transfer       |
    Und ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Mia            |
      | lastName   | Keller         |
      | birthDate  | vor 11 Jahren  |
      | email      | mia@keller.ch  |
      | team       | U12            |
      | licenseType     | no_license   |
    Und ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Offenen Lizenzen abrufe
    Dann zeigen die Lizenzen genau: "Lea Meier"
    Und zeigt die Lizenzansicht bei "Lea Meier" das Feld "licenseTypeLabel" als "Transfer"
    Und zeigt die Lizenzansicht bei "Lea Meier" das Feld "teams" als "U12"
    Und zeigt die Lizenzansicht bei "Lea Meier" das Feld "statedBy" als "Carla Coach"
    Wenn ich die Lizenz von "Lea Meier" als beantragt markiere
    Dann wird gespeichert
    Wenn ich die Offenen Lizenzen abrufe
    Dann zeigen die Lizenzen genau: ""
    Wenn ich die Beantragten Lizenzen abrufe
    Dann zeigen die Lizenzen genau: "Lea Meier"

  Szenario: Szenario 10 – Coaches sehen die Ansicht nicht und können nichts markieren
    Angenommen ich bin als Coach des Teams "U12" angemeldet
    Wenn ich die Offenen Lizenzen abrufe
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich die Lizenz von "Carla Coach" als beantragt markiere
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 11 – Eine erteilte Lizenz wird aktiv und verschwindet aus der Ansicht
    Angenommen ich die Person mit folgenden Daten erfasse:
      | personType  | NATURAL       |
      | teamMember  | true          |
      | teamRole    | PLAYER        |
      | firstName   | Lea           |
      | lastName    | Meier         |
      | birthDate   | vor 10 Jahren |
      | email       | lea@meier.ch  |
      | licenseType | transfer      |
    Wenn ich die Lizenz von "Lea Meier" als erteilt markiere
    Dann wird nicht gespeichert und ich sehe die Meldung "Für diese Person ist keine Lizenz beantragt"
    Wenn ich die Lizenz von "Lea Meier" als beantragt markiere
    Und ich die Lizenz von "Lea Meier" als erteilt markiere
    Dann wird gespeichert
    Und hat "Lea Meier" die Lizenz "active"
    Wenn ich die Offenen Lizenzen abrufe
    Dann zeigen die Lizenzen genau: ""
    Wenn ich die Beantragten Lizenzen abrufe
    Dann zeigen die Lizenzen genau: ""
    Wenn ich bei "Lea Meier" folgende Daten speichere:
      | personType  | NATURAL       |
      | teamMember  | true          |
      | firstName   | Lea           |
      | lastName    | Meier         |
      | birthDate   | vor 10 Jahren |
      | email       | lea@meier.ch  |
      | licenseType | new_license   |
    Und ich die Offenen Lizenzen abrufe
    Dann zeigen die Lizenzen genau: "Lea Meier"
