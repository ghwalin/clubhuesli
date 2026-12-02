# language: de
Funktionalität: Rollen zuweisen
  Als Admin möchte ich einer Person eine Rolle zuweisen, damit sie sich anmelden kann.
  Nur Admins sehen und ändern Rollen; jede natürliche Person kann ein Konto bekommen.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die Person ist erfasst:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |

  Szenario: Person ohne Konto hat keine Rolle
    Wenn ich die Rolle von "Anna Muster" abrufe
    Dann hat "Anna Muster" die Rolle keine

  Szenario: Admin weist die Rolle Geschäftsstelle mit Passwort zu
    Wenn ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheim1234"
    Dann wird gespeichert
    Und hat "Anna Muster" die Rolle Geschäftsstelle
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheim1234" anmelden

  Szenario: Jede natürliche Person kann Admin werden, auch ein Teammitglied
    Angenommen die Person ist erfasst:
      | personType | NATURAL         |
      | teamMember | true            |
      | firstName  | Lea             |
      | lastName   | Meier           |
      | birthDate  | vor 30 Jahren   |
      | email      | lea@meier.ch    |
    Wenn ich "Lea Meier" die Rolle Admin gebe mit dem Passwort "geheim1234"
    Dann hat "Lea Meier" die Rolle Admin

  Szenario: Ein zu kurzes Passwort wird abgelehnt
    Wenn ich "Anna Muster" die Rolle Admin gebe mit dem Passwort "kurz"
    Dann wird nicht gespeichert und ich sehe die Meldung "Passwort: mindestens 8 Zeichen"
    Und hat "Anna Muster" die Rolle keine

  Szenario: Ohne E-Mail-Adresse kann kein Konto angelegt werden
    Angenommen die Person ist erfasst:
      | personType | NATURAL         |
      | firstName  | Peter           |
      | lastName   | Keller          |
      | email      | peter@keller.ch |
    Und die Person ist erfasst:
      | personType | NATURAL        |
      | teamMember | true           |
      | firstName  | Lena           |
      | lastName   | Keller         |
      | birthDate  | vor 12 Jahren  |
      | guardians  | Peter Keller   |
    Wenn ich "Lena Keller" die Rolle Admin gebe
    Dann wird nicht gespeichert und ich sehe die Meldung "Für ein Konto ist eine E-Mail-Adresse bei der Person nötig"

  Szenario: Eine juristische Person kann kein Konto haben
    Angenommen die Person ist erfasst:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Beat           |
      | contactLastName  | Keller         |
      | email            | info@jensen.ch |
    Wenn ich "Jensen AG" die Rolle Admin gebe
    Dann wird nicht gespeichert und ich sehe die Meldung "Nur natürliche Personen können ein Konto haben"

  Szenario: Eine Person kann mehrere Rollen haben
    Wenn ich "Anna Muster" die Rollen Admin und Geschäftsstelle gebe mit dem Passwort "geheim1234"
    Dann wird gespeichert
    Und hat "Anna Muster" die Rollen Admin und Geschäftsstelle
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheim1234" anmelden

  Szenario: Eine Rolle entziehen lässt die anderen Rollen und das Passwort bestehen
    Angenommen ich "Anna Muster" die Rollen Admin und Geschäftsstelle gebe mit dem Passwort "geheim1234"
    Wenn ich "Anna Muster" die Rolle Admin entziehe
    Dann wird gespeichert
    Und hat "Anna Muster" die Rolle Geschäftsstelle
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheim1234" anmelden

  Szenario: Mit der letzten entzogenen Rolle ist das Konto weg
    Angenommen ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheim1234"
    Wenn ich "Anna Muster" die Rolle Geschäftsstelle entziehe
    Dann hat "Anna Muster" die Rolle keine
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheim1234" nicht anmelden

  Szenario: Konto sperren verhindert die Anmeldung
    Angenommen ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheim1234"
    Wenn ich das Konto von "Anna Muster" auf inaktiv setze
    Dann wird gespeichert
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheim1234" nicht anmelden
    Wenn ich das Konto von "Anna Muster" auf aktiv setze
    Dann kann sich "Anna Muster" mit "anna@muster.ch" und "geheim1234" anmelden

  Szenario: Konto entfernen
    Angenommen ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheim1234"
    Wenn ich das Konto von "Anna Muster" entferne
    Dann wird gespeichert
    Und hat "Anna Muster" die Rolle keine
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheim1234" nicht anmelden
    Und erscheint "Anna Muster" in der Personenliste

  Szenario: Die Geschäftsstelle sieht und ändert keine Rollen
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Rolle von "Anna Muster" abrufe
    Dann wird die Anfrage abgewiesen
    Wenn ich "Anna Muster" die Rolle Admin gebe
    Dann wird die Anfrage abgewiesen

  Szenario: Ohne Anmeldung gibt es keinen Zugriff auf Rollen
    Angenommen ich bin nicht angemeldet
    Wenn ich die Rolle von "Anna Muster" abrufe
    Dann wird die Anfrage abgewiesen
