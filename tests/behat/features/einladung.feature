# language: de
Funktionalität: Konto per Einladung aktivieren
  Als neu erfasste Person möchte ich über einen Einladungslink selbst mein Passwort anlegen,
  damit ich mich anmelden kann, ohne dass jemand anderes mein Passwort kennt.
  Beim Erfassen einer Person entsteht automatisch ein Einladungslink (48 Stunden gültig, einmalig verwendbar).

  Grundlage:
    Angenommen die Testumgebung ist aufgesetzt
    Und ich bin mit der Rolle Admin angemeldet

  Szenario: Szenario 1 – Beim Erfassen einer Person entsteht ein Einladungslink
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Dann wird die Person gespeichert
    Und wird ein Einladungslink erzeugt, der 48 Stunden gültig ist
    Und sehe ich den Einladungslink mit dem Ablaufzeitpunkt

  Szenario: Szenario 1 – Auch die Geschäftsstelle erhält den Einladungslink
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Dann wird ein Einladungslink erzeugt, der 48 Stunden gültig ist

  Szenario: Eine juristische Person wird nicht eingeladen
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Beat           |
      | contactLastName  | Keller         |
      | email            | info@jensen.ch |
    Dann wird die Person gespeichert
    Und enthält die Antwort keine Einladung

  Szenario: Szenario 2 – Passwort über den Link anlegen
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Wenn ich über den Einladungslink von "Anna Muster" das Passwort "geheim1234" anlege
    Dann bin ich als "Anna Muster" angemeldet
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheim1234" anmelden
    Wenn ich mein Profil öffne
    Dann zeigt das Profil als Name "Anna Muster"
    Und ist der Einladungslink von "Anna Muster" verwendet

  Szenario: Szenario 3 – Zu kurzes Passwort wird abgelehnt, der Link bleibt gültig
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Wenn ich über den Einladungslink von "Anna Muster" das Passwort "kurz" anlege
    Dann wird nicht gespeichert und ich sehe die Meldung "Passwort: mindestens 8 Zeichen"
    Und ist der Einladungslink von "Anna Muster" gültig
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "kurz" nicht anmelden

  Szenario: Szenario 3 – Abweichende Wiederholung wird abgelehnt, der Link bleibt gültig
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Wenn ich über den Einladungslink von "Anna Muster" das Passwort "geheim1234" mit der Wiederholung "geheim4321" anlege
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Passwörter stimmen nicht überein"
    Und ist der Einladungslink von "Anna Muster" gültig
    Wenn ich über den Einladungslink von "Anna Muster" das Passwort "geheim1234" anlege
    Dann bin ich als "Anna Muster" angemeldet

  Szenario: Szenario 4 – Abgelaufener Link
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und der Einladungslink von "Anna Muster" ist 49 Stunden alt
    Wenn ich den Einladungslink von "Anna Muster" öffne
    Dann meldet die Prüfung des Links, dass er abgelaufen ist
    Wenn ich über den Einladungslink von "Anna Muster" das Passwort "geheim1234" anlege
    Dann wird nicht gespeichert und ich sehe die Meldung "Dieser Einladungslink ist abgelaufen. Bitte fordern Sie einen neuen Link an."
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheim1234" nicht anmelden

  Szenario: Szenario 4 – Ein Link ist knapp vor Ablauf noch gültig
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und der Einladungslink von "Anna Muster" ist 47 Stunden alt
    Wenn ich über den Einladungslink von "Anna Muster" das Passwort "geheim1234" anlege
    Dann bin ich als "Anna Muster" angemeldet

  Szenario: Szenario 5 – Link bereits verwendet
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und ich über den Einladungslink von "Anna Muster" das Passwort "geheim1234" anlege
    Wenn ich den Einladungslink von "Anna Muster" öffne
    Dann meldet die Prüfung des Links, dass er verwendet ist
    Wenn ich über den Einladungslink von "Anna Muster" das Passwort "anderes5678" anlege
    Dann wird die Anfrage abgewiesen
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "anderes5678" nicht anmelden
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheim1234" anmelden

  Szenario: Ein unbekannter Link ist ungültig und verrät nichts
    Wenn ich den Einladungslink "gibt-es-nicht" öffne
    Dann meldet die Prüfung des Links, dass er ungültig ist

  Szenario: Szenario 6 – Neuen Einladungslink erzeugen, wenn der alte abgelaufen ist
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und der Einladungslink von "Anna Muster" ist 49 Stunden alt
    Wenn ich für "Anna Muster" einen neuen Einladungslink erzeuge
    Dann sehe ich den Einladungslink mit dem Ablaufzeitpunkt
    Und ist der Einladungslink von "Anna Muster" gültig
    Wenn ich über den Einladungslink von "Anna Muster" das Passwort "geheim1234" anlege
    Dann bin ich als "Anna Muster" angemeldet

  Szenario: Szenario 6 – Ein neuer Link macht die früheren ungültig
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Wenn ich für "Anna Muster" einen neuen Einladungslink erzeuge
    Und ich für "Anna Muster" einen neuen Einladungslink erzeuge
    Dann ist der Einladungslink von "Anna Muster" gültig
    Und ist der frühere Einladungslink von "Anna Muster" ungültig
    Und hat "Anna Muster" genau 1 offenen Einladungslink

  Szenario: Szenario 6 – Neuer Link, nachdem der alte verwendet wurde
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und ich über den Einladungslink von "Anna Muster" das Passwort "geheim1234" anlege
    Und ich bin mit der Rolle Admin angemeldet
    Wenn ich für "Anna Muster" einen neuen Einladungslink erzeuge
    Dann ist der Einladungslink von "Anna Muster" gültig

  Szenario: Szenario 7 – Trainer erfasst eine Person und sieht den Einladungslink
    Angenommen ich bin mit der Rolle Coach angemeldet
    Wenn ich "Lea Meier" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL       |
      | firstName  | Lea           |
      | lastName   | Meier         |
      | email      | lea@meier.ch  |
    Dann wird die Person gespeichert
    Und wird ein Einladungslink erzeugt, der 48 Stunden gültig ist
    Wenn ich für "Lea Meier" einen neuen Einladungslink erzeuge
    Dann sehe ich den Einladungslink mit dem Ablaufzeitpunkt
    Und ist der Einladungslink von "Lea Meier" gültig

  Szenario: Szenario 7 – Der Trainer sieht und ändert sonst keine Personendaten
    Angenommen ich bin mit der Rolle Coach angemeldet
    Und ich "Lea Meier" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL       |
      | firstName  | Lea           |
      | lastName   | Meier         |
      | email      | lea@meier.ch  |
    Wenn ich versuche, die Personenliste abzurufen
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich versuche, die Person "Lea Meier" zu öffnen
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 7 – Der Trainer erzeugt keinen Link für Personen, die er nicht erfasst hat
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und ich bin mit der Rolle Coach angemeldet
    Wenn ich für "Anna Muster" einen neuen Einladungslink erzeuge
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Und ist der Einladungslink von "Anna Muster" gültig

  Szenario: Szenario 8 – Ohne Anmeldung kein Einladungslink
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und ich bin nicht angemeldet
    Wenn ich für "Anna Muster" einen neuen Einladungslink erzeuge
    Dann erhalte ich keinen Zugriff (401 Unauthorized)
    Wenn ich den Status der Einladung von "Anna Muster" abrufe
    Dann erhalte ich keinen Zugriff (401 Unauthorized)

  Szenario: Szenario 8 – Ohne passende Rolle kein Einladungslink
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und ich bin als "Peter Basis" ohne Rolle angemeldet
    Wenn ich für "Anna Muster" einen neuen Einladungslink erzeuge
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich den Status der Einladung von "Anna Muster" abrufe
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL         |
      | firstName  | Max             |
      | lastName   | Muster          |
      | email      | max@muster.ch   |
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 8 – Der Link steht nach dem Erzeugen in keiner Liste und keinem Status
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Dann erscheint der Einladungslink von "Anna Muster" nicht in der Personenliste, nicht bei der Person und nicht im Status
    Wenn ich den Status der Einladung von "Anna Muster" abrufe
    Dann ist die Einladung gültig

  Szenario: Szenario 9 – Person ohne E-Mail-Adresse braucht für die Aktivierung eine Adresse
    Angenommen die Person ist erfasst:
      | personType | NATURAL         |
      | firstName  | Peter           |
      | lastName   | Keller          |
      | email      | peter@keller.ch |
    Wenn ich "Lena Keller" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | teamMember | true           |
      | firstName  | Lena           |
      | lastName   | Keller         |
      | birthDate  | vor 12 Jahren  |
      | guardians  | Peter Keller   |
    Dann wird ein Einladungslink erzeugt, der 48 Stunden gültig ist
    Wenn ich über den Einladungslink von "Lena Keller" das Passwort "geheim1234" anlege
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte E-Mail-Adresse eingeben"
    Und ist der Einladungslink von "Lena Keller" gültig
    Wenn ich über den Einladungslink von "Lena Keller" das Passwort "geheim1234" und der E-Mail-Adresse "lena@keller.ch" anlege
    Dann bin ich als "Lena Keller" angemeldet
    Und kann sich "Lena Keller" mit "lena@keller.ch" und "geheim1234" anmelden

  Szenario: Szenario 10 – Gesperrtes Konto
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und ich "Anna Muster" die Rolle Geschäftsstelle gebe
    Und ich das Konto von "Anna Muster" auf inaktiv setze
    Wenn ich über den Einladungslink von "Anna Muster" das Passwort "geheim1234" anlege
    Dann wird nicht gespeichert und ich sehe die Meldung "Das Konto ist gesperrt. Bitte wenden Sie sich an die Geschäftsstelle."
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheim1234" nicht anmelden

  Szenario: Szenario 11 – Gemeinsame E-Mail-Adresse: jede Person hat ihr eigenes Passwort
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL           |
      | firstName  | Anna              |
      | lastName   | Muster            |
      | email      | familie@muster.ch |
    Und ich "Lea Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL           |
      | firstName  | Lea               |
      | lastName   | Muster            |
      | email      | familie@muster.ch |
    Wenn ich über den Einladungslink von "Anna Muster" das Passwort "mutter1234" anlege
    Und ich über den Einladungslink von "Lea Muster" das Passwort "tochter123" anlege
    Dann kann sich "Anna Muster" mit "familie@muster.ch" und "mutter1234" anmelden
    Und kann sich "Lea Muster" mit "familie@muster.ch" und "tochter123" anmelden
    Und kann sich "Anna Muster" mit "familie@muster.ch" und "tochter123" nicht anmelden
    Und kann sich "Lea Muster" mit "familie@muster.ch" und "mutter1234" nicht anmelden

  Szenario: Szenario 11 – Der Link gehört zu genau einer Person
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL           |
      | firstName  | Anna              |
      | lastName   | Muster            |
      | email      | familie@muster.ch |
    Und ich "Lea Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL           |
      | firstName  | Lea               |
      | lastName   | Muster            |
      | email      | familie@muster.ch |
    Wenn ich über den Einladungslink von "Lea Muster" das Passwort "tochter123" anlege
    Dann bin ich als "Lea Muster" angemeldet
    Und kann sich "Anna Muster" mit "familie@muster.ch" und "tochter123" nicht anmelden

  Szenario: Szenario 12 – Basiszugang ohne Rolle nach der Aktivierung
    Angenommen ich "Anna Muster" mit folgenden Daten erfasse und den Einladungslink merke:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und ich über den Einladungslink von "Anna Muster" das Passwort "geheim1234" anlege
    Dann hat das Konto keine Rolle
    Wenn ich meine Personalien wie folgt ändere:
      | phone | 079 123 45 67 |
    Dann wird gespeichert
    Und zeigt das Profil bei den Personalien das Feld "phone" als "079 123 45 67"
    Wenn ich versuche, die Personenliste abzurufen
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich versuche, eine Gruppenzuordnung zu ändern
    Dann erhalte ich keinen Zugriff (403 Forbidden)
