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
    Wenn ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheimes-pw-1234"
    Dann wird gespeichert
    Und hat "Anna Muster" die Rolle Geschäftsstelle
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheimes-pw-1234" anmelden

  Szenario: Jede natürliche Person kann Admin werden, auch ein Teammitglied
    Angenommen die Person ist erfasst:
      | personType | NATURAL         |
      | teamMember | true            |
      | firstName  | Lea             |
      | lastName   | Meier           |
      | birthDate  | vor 30 Jahren   |
      | email      | lea@meier.ch    |
    Wenn ich "Lea Meier" die Rolle Admin gebe mit dem Passwort "geheimes-pw-1234"
    Dann hat "Lea Meier" die Rolle Admin

  Szenario: Ein zu kurzes Passwort wird abgelehnt
    Wenn ich "Anna Muster" die Rolle Admin gebe mit dem Passwort "kurz"
    Dann wird nicht gespeichert und ich sehe die Meldung "Passwort: mindestens 12 Zeichen"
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
    Wenn ich "Anna Muster" die Rollen Admin und Geschäftsstelle gebe mit dem Passwort "geheimes-pw-1234"
    Dann wird gespeichert
    Und hat "Anna Muster" die Rollen Admin und Geschäftsstelle
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheimes-pw-1234" anmelden

  Szenario: Eine Rolle entziehen lässt die anderen Rollen und das Passwort bestehen
    Angenommen ich "Anna Muster" die Rollen Admin und Geschäftsstelle gebe mit dem Passwort "geheimes-pw-1234"
    Wenn ich "Anna Muster" die Rolle Admin entziehe
    Dann wird gespeichert
    Und hat "Anna Muster" die Rolle Geschäftsstelle
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheimes-pw-1234" anmelden

  Szenario: Szenario 5 – Mit der letzten entzogenen Rolle bleibt der Basiszugang
    Angenommen ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheimes-pw-1234"
    Wenn ich "Anna Muster" die Rolle Geschäftsstelle entziehe
    Dann wird gespeichert
    Und hat "Anna Muster" die Rolle keine
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheimes-pw-1234" anmelden

  Szenario: Konto sperren verhindert die Anmeldung
    Angenommen ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheimes-pw-1234"
    Wenn ich das Konto von "Anna Muster" auf inaktiv setze
    Dann wird gespeichert
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheimes-pw-1234" nicht anmelden
    Wenn ich das Konto von "Anna Muster" auf aktiv setze
    Dann kann sich "Anna Muster" mit "anna@muster.ch" und "geheimes-pw-1234" anmelden

  Szenario: Szenario 5 – Wer sich gar nicht mehr anmelden soll, wird auf inaktiv gesetzt
    Angenommen ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheimes-pw-1234"
    Und ich "Anna Muster" die Rolle Geschäftsstelle entziehe
    Wenn ich das Konto von "Anna Muster" auf inaktiv setze
    Dann wird gespeichert
    Und kann sich "Anna Muster" mit "anna@muster.ch" und "geheimes-pw-1234" nicht anmelden
    Und erscheint "Anna Muster" in der Personenliste

  Szenario: Szenario 3 – Die Rolle Coach steht zur Auswahl
    Wenn ich die Rolle von "Anna Muster" abrufe
    Dann kann die Rolle "Coach" vergeben werden

  Szenario: Szenario 3 – Admin weist die Rolle Coach einer Person mit Teamzuordnung als Coach zu
    Angenommen die aktuelle Saison "Aktuell" ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | teamMember | true            |
      | firstName  | Carla           |
      | lastName   | Keller          |
      | birthDate  | vor 30 Jahren   |
      | email      | carla@keller.ch |
    Und die Gruppe "U18" der Art TEAM ist erfasst
    Und "Carla Keller" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als COACH
    Wenn ich "Carla Keller" die Rolle Coach gebe mit dem Passwort "geheimes-pw-1234"
    Dann wird gespeichert
    Und hat "Carla Keller" die Rolle Coach
    Und kann sich "Carla Keller" mit "carla@keller.ch" und "geheimes-pw-1234" anmelden

  Szenario: Szenario 3 – Die Rollen Coach und Geschäftsstelle gelten zusammen
    Angenommen die aktuelle Saison "Aktuell" ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | teamMember | true            |
      | firstName  | Carla           |
      | lastName   | Keller          |
      | birthDate  | vor 30 Jahren   |
      | email      | carla@keller.ch |
    Und die Gruppe "U18" der Art TEAM ist erfasst
    Und "Carla Keller" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als COACH
    Wenn ich "Carla Keller" die Rollen Geschäftsstelle und Coach gebe mit dem Passwort "geheimes-pw-1234"
    Dann hat "Carla Keller" die Rollen Geschäftsstelle und Coach

  Szenario: Szenario 3a – Coach ohne Teamzuordnung wird abgelehnt
    Angenommen die aktuelle Saison "Aktuell" ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | teamMember | true            |
      | firstName  | Carla           |
      | lastName   | Keller          |
      | birthDate  | vor 30 Jahren   |
      | email      | carla@keller.ch |
    Wenn ich "Carla Keller" die Rolle Coach gebe mit dem Passwort "geheimes-pw-1234"
    Dann wird nicht gespeichert und ich sehe die Meldung "Für die Rolle Coach braucht die Person mindestens eine Teamzuordnung als Coach"
    Und hat "Carla Keller" die Rolle keine

  Szenario: Szenario 3a – Als Spielerin zugeordnet genügt für die Rolle Coach nicht
    Angenommen die aktuelle Saison "Aktuell" ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | teamMember | true            |
      | firstName  | Carla           |
      | lastName   | Keller          |
      | birthDate  | vor 30 Jahren   |
      | email      | carla@keller.ch |
    Und die Gruppe "U18" der Art TEAM ist erfasst
    Und "Carla Keller" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als PLAYER
    Wenn ich "Carla Keller" die Rolle Coach gebe mit dem Passwort "geheimes-pw-1234"
    Dann wird nicht gespeichert und ich sehe die Meldung "Für die Rolle Coach braucht die Person mindestens eine Teamzuordnung als Coach"

  Szenario: Szenario 3a – Eine Coach-Zuordnung in einer anderen Saison genügt nicht
    Angenommen die aktuelle Saison "Aktuell" ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | teamMember | true            |
      | firstName  | Carla           |
      | lastName   | Keller          |
      | birthDate  | vor 30 Jahren   |
      | email      | carla@keller.ch |
    Und die vergangene Saison "Vorjahr" ist erfasst
    Und die Gruppe "U18" der Art TEAM ist erfasst
    Und "Carla Keller" ist in der Saison "Vorjahr" der Gruppe "U18" zugeordnet als COACH
    Wenn ich "Carla Keller" die Rolle Coach gebe mit dem Passwort "geheimes-pw-1234"
    Dann wird nicht gespeichert und ich sehe die Meldung "Für die Rolle Coach braucht die Person mindestens eine Teamzuordnung als Coach"

  Szenario: Szenario 4a – Die Rolle Helferkoordinatorin steht zur Auswahl
    Wenn ich die Rolle von "Anna Muster" abrufe
    Dann kann die Rolle "Helferkoordinatorin" vergeben werden

  Szenario: Szenario 4a – Admin weist die Rolle Helferkoordinatorin ohne Team oder Spielerin zu
    Wenn ich "Anna Muster" die Rolle Helferkoordinatorin gebe mit dem Passwort "geheimes-pw-1234"
    Dann wird gespeichert
    Und hat "Anna Muster" die Rolle Helferkoordinatorin

  Szenario: Szenario 4a – Mehrere Personen können gleichzeitig Helferkoordinatorin sein
    Angenommen die Person ist erfasst:
      | personType | NATURAL         |
      | firstName  | Berta           |
      | lastName   | Beispiel        |
      | birthDate  | vor 40 Jahren   |
      | email      | berta@beispiel.ch |
    Wenn ich "Anna Muster" die Rolle Helferkoordinatorin gebe mit dem Passwort "geheimes-pw-1234"
    Und ich "Berta Beispiel" die Rolle Helferkoordinatorin gebe mit dem Passwort "geheimes-pw-5678"
    Dann hat "Anna Muster" die Rolle Helferkoordinatorin
    Und hat "Berta Beispiel" die Rolle Helferkoordinatorin

  Szenario: Szenario 4a – Die Rolle Helferkoordinatorin gilt zusammen mit anderen Rollen
    Wenn ich "Anna Muster" die Rollen Geschäftsstelle und Helferkoordinatorin gebe mit dem Passwort "geheimes-pw-1234"
    Dann hat "Anna Muster" die Rollen Geschäftsstelle und Helferkoordinatorin

  Szenario: Szenario 4a – Die Helferkoordinatorin sieht und ändert keine Rollen
    Angenommen ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Rolle von "Anna Muster" abrufe
    Dann wird die Anfrage abgewiesen
    Wenn ich "Anna Muster" die Rolle Admin gebe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 4a – Die Helferkoordinatorin verwaltet keine Personen
    Angenommen ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Personenliste abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 4a – Die Helferkoordinatorin sieht Name, E-Mail, Telefon und Alter aller Mitglieder
    Angenommen das Mitglied "Lia Muster" ist 15 Jahre alt und hat Telefon, Adresse und Notiz erfasst
    Und das Mitglied "Peter Muster" ist 45 Jahre alt und hat Telefon, Adresse und Notiz erfasst
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "Aktivmitglied" der Art OTHER ist erfasst
    Und "Lia Muster" ist in der Saison "Aktuell" der Gruppe "Aktivmitglied" zugeordnet
    Und "Peter Muster" ist in der Saison "Aktuell" der Gruppe "Aktivmitglied" zugeordnet
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Mitglieder der Helferkoordination mit allen Aktivmitgliedern abrufe
    Dann zeigt die Mitgliederliste "Lia Muster" mit der E-Mail-Adresse "lia.muster@example.org", dem Telefon "079 123 45 67" und dem Alter 15
    Und zeigt die Mitgliederliste "Peter Muster" mit der E-Mail-Adresse "peter.muster@example.org", dem Telefon "079 123 45 67" und dem Alter 45
    Und enthält die Mitgliederliste nur Name, E-Mail, Telefon und Alter

  Szenario: Szenario 4a – Die Mitgliederliste lässt sich durchsuchen
    Angenommen das Mitglied "Lia Muster" ist 15 Jahre alt und hat Telefon, Adresse und Notiz erfasst
    Und das Mitglied "Peter Meier" ist 45 Jahre alt und hat Telefon, Adresse und Notiz erfasst
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "Aktivmitglied" der Art OTHER ist erfasst
    Und "Lia Muster" ist in der Saison "Aktuell" der Gruppe "Aktivmitglied" zugeordnet
    Und "Peter Meier" ist in der Saison "Aktuell" der Gruppe "Aktivmitglied" zugeordnet
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Mitglieder der Helferkoordination mit allen Aktivmitgliedern abrufe mit der Suche "Meier"
    Dann enthält die Mitgliederliste 1 Eintrag

  Szenario: Szenario 4a – Die Geschäftsstelle und Coaches sehen die Mitgliederliste der Helferkoordination nicht
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Mitglieder der Helferkoordination abrufe
    Dann wird die Anfrage abgewiesen
    Angenommen ich bin mit der Rolle Coach angemeldet
    Wenn ich die Mitglieder der Helferkoordination abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 4a – Ohne Anmeldung gibt es keine Mitgliederliste
    Angenommen ich bin nicht angemeldet
    Wenn ich die Mitglieder der Helferkoordination abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 9 – Die Personenliste zeigt die Rollen
    Angenommen die Person ist erfasst:
      | personType | NATURAL        |
      | firstName  | Berta          |
      | lastName   | Beispiel       |
      | email      | berta@beispiel.ch |
    Und ich "Anna Muster" die Rollen Geschäftsstelle und Helferkoordinatorin gebe mit dem Passwort "geheimes-pw-1234"
    Wenn ich die Personenliste abrufe
    Dann zeigt die Personenliste bei "Anna Muster" die Rollen "office,helper_coordinator"
    Und zeigt die Personenliste bei "Berta Beispiel" die Rollen ""

  Szenario: Szenario 9 – Die Personenliste lässt sich nach Rolle filtern
    Angenommen die Person ist erfasst:
      | personType | NATURAL        |
      | firstName  | Berta          |
      | lastName   | Beispiel       |
      | email      | berta@beispiel.ch |
    Und ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheimes-pw-1234"
    Wenn ich die Personenliste mit der Rolle "office" abrufe
    Dann zeigt die Personenliste die Person "Anna Muster"
    Und zeigt die Personenliste die Person "Berta Beispiel" nicht
    Wenn ich die Personenliste mit der Rolle "none" abrufe
    Dann zeigt die Personenliste die Person "Berta Beispiel"
    Und zeigt die Personenliste die Person "Anna Muster" nicht
    Wenn ich die Personenliste mit der Rolle "coach" abrufe
    Dann zeigt die Personenliste die Person "Anna Muster" nicht

  Szenario: Szenario 9 – Eine unbekannte Rolle wird abgelehnt
    Wenn ich die Personenliste mit der Rolle "chef" abrufe
    Dann wird nicht gespeichert und ich sehe die Meldung "Ungültiger Filter für die Rolle"

  Szenario: Szenario 9 – Die Geschäftsstelle sieht und filtert keine Rollen
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Personenliste abrufe
    Dann enthält die Personenliste keine Rollen
    Wenn ich die Personenliste mit der Rolle "admin" abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 13a – Ein Admin setzt den Zugang eines Admins ohne Passkey zurück
    Angenommen ich "Anna Muster" die Rolle Admin gebe mit dem Passwort "geheimes-pw-1234"
    Und das Konto "anna@muster.ch" hat einen Passkey
    Wenn ich den Zugang von "Anna Muster" zurücksetze
    Dann wird gespeichert
    Und hat "Anna Muster" 0 Passkeys
    Und liegt eine Mail «Zugang zurückgesetzt» an "anna@muster.ch" in der Warteschlange
    Wenn ich mich mit "anna@muster.ch" und "geheimes-pw-1234" anmelde
    Dann wird die Anfrage abgewiesen
    Wenn ich über den Einladungslink von "Anna Muster" das Passwort "neues-pw-123456" anlege
    Dann bin ich als "Anna Muster" angemeldet
    Wenn ich mein Profil öffne
    Dann verlangt das Profil einen Passkey bis in 14 Tagen

  Szenario: Szenario 13a – Nach dem Zurücksetzen gilt das alte Passwort nicht mehr und alte Sitzungen enden
    Angenommen ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheimes-pw-1234"
    Wenn ich den Zugang von "Anna Muster" zurücksetze
    Dann wird gespeichert
    Wenn ich mich mit "anna@muster.ch" und "geheimes-pw-1234" anmelde
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 13a – Den eigenen Zugang setzt niemand zurück
    Angenommen ich "Anna Muster" die Rolle Admin gebe mit dem Passwort "geheimes-pw-1234"
    Und ich mich mit "anna@muster.ch" und "geheimes-pw-1234" anmelde
    Wenn ich den Zugang von "Anna Muster" zurücksetze
    Dann wird nicht gespeichert und ich sehe die Meldung "Den eigenen Zugang kann man nicht zurücksetzen"

  Szenario: Szenario 13a – Nur Admins setzen Zugänge zurück
    Angenommen ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheimes-pw-1234"
    Und ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich den Zugang von "Anna Muster" zurücksetze
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 13a – Eine Person ohne Konto lässt sich nicht zurücksetzen
    Wenn ich den Zugang von "Anna Muster" zurücksetze
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Person hat kein Konto"

  Szenario: Szenario 7 – Die Geschäftsstelle vergibt die Rolle Helferkoordinatorin
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Rolle von "Anna Muster" abrufe
    Dann kann die Rolle "Coach" vergeben werden
    Und kann die Rolle "Helferkoordinatorin" vergeben werden
    Wenn ich "Anna Muster" die Rolle Helferkoordinatorin gebe
    Dann hat "Anna Muster" die Rolle Helferkoordinatorin

  Szenario: Szenario 7 – Die Geschäftsstelle vergibt keine anderen Rollen und ändert kein Konto
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich "Anna Muster" die Rolle Admin gebe
    Dann wird die Anfrage abgewiesen
    Wenn ich "Anna Muster" die Rolle Geschäftsstelle gebe
    Dann wird die Anfrage abgewiesen
    Wenn ich "Anna Muster" die Rolle Helferkoordinatorin gebe mit dem Passwort "geheimes-pw-1234"
    Dann wird die Anfrage abgewiesen

  Szenario: Ohne Anmeldung gibt es keinen Zugriff auf Rollen
    Angenommen ich bin nicht angemeldet
    Wenn ich die Rolle von "Anna Muster" abrufe
    Dann wird die Anfrage abgewiesen
