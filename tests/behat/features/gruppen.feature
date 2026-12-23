# language: de
Funktionalität: Gruppen verwalten
  Als Geschäftsführer möchte ich Gruppen erfassen, in Ober- und Untergruppen
  gliedern und deaktivieren.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst

  Szenario: Gruppe anlegen und Doppelte ablehnen
    Angenommen die Gruppe "NLB" der Art TEAM ist erfasst
    Dann ist die Gruppe "NLB" aktiv
    Wenn ich die Gruppe "NLB" löschen will
    Dann wird die Anfrage abgewiesen

  Szenario: Obergruppe zuordnen
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Wenn ich die Gruppe "Funktionärin" als Obergruppe von "Geschäftsführerin" zuordne
    Dann wird gespeichert

  Szenario: Zyklus verhindern
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Wenn ich die Gruppe "Geschäftsführerin" als Obergruppe von "Funktionärin" zuordne
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Zuordnung würde einen Zyklus in der Hierarchie erzeugen"

  Szenario: Deaktivieren mit aktiver Mitgliedschaft
    Angenommen die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL        |
      | firstName  | Peter          |
      | lastName   | Muster         |
      | email      | peter@muster.ch |
    Und "Peter Muster" ist in der Saison "Aktuell" der Gruppe "Funktionäre" zugeordnet
    Wenn ich die Gruppe "Funktionäre" auf inaktiv setze
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Gruppe hat noch aktive Mitgliedschaften"
    Und ist die Gruppe "Funktionäre" aktiv

  Szenario: Deaktivieren mit aktiver Untergruppe
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Webmaster" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Webmaster" ist Untergruppe von "Funktionärin"
    Wenn ich die Gruppe "Funktionärin" auf inaktiv setze
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Gruppe hat noch aktive Untergruppen"

  Szenario: Unbenutzte Gruppe deaktivieren
    Angenommen die Gruppe "Alt" der Art OTHER ist erfasst
    Wenn ich die Gruppe "Alt" auf inaktiv setze
    Dann wird gespeichert
    Und ist die Gruppe "Alt" inaktiv

  # --- Gruppe erfassen und bearbeiten -------------------------------------

  Szenario: Gruppe erfassen – Szenario 1: Gruppe anlegen
    Wenn ich die Gruppe mit folgenden Daten erfasse:
      | name      | NLB  |
      | groupType | TEAM |
    Dann wird gespeichert
    Und zeigt die Gruppenliste bei "NLB" die Art TEAM und den Status ACTIVE

  Szenario: Gruppe bearbeiten – Szenario 2: Bezeichnung ändern, Mitgliedschaften und Hierarchie bleiben
    Angenommen die Gruppe "NLB" der Art TEAM ist erfasst
    Und die Gruppe "Liga" der Art OTHER ist erfasst
    Und die Gruppe "NLB" ist Untergruppe von "Liga"
    Und die Person ist erfasst:
      | personType | NATURAL        |
      | teamMember | true           |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | birthDate  | vor 22 Jahren  |
      | email      | anna@muster.ch |
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "NLB" zugeordnet als PLAYER
    Wenn ich die Gruppe "NLB" in "NLB Frauen" umbenenne
    Dann wird gespeichert
    Und zeigt die Gruppenliste bei "NLB Frauen" die Obergruppen "Liga" und die Untergruppen "-"
    Und ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "NLB Frauen"
    Und ist "Anna Muster" in der Saison "Aktuell" Mitglied der Gruppe "Liga"

  Szenario: Gruppe bearbeiten – Szenario 2b: Gruppenart ändern
    Angenommen die Gruppe "Helfer" der Art OTHER ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | firstName  | Peter           |
      | lastName   | Muster          |
      | email      | peter@muster.ch |
    Und "Peter Muster" ist in der Saison "Aktuell" der Gruppe "Helfer" zugeordnet
    Wenn ich die Gruppenart der Gruppe "Helfer" auf FUNCTIONARY ändere
    Dann wird gespeichert
    Und zeigt die Gruppenliste bei "Helfer" die Art FUNCTIONARY und den Status ACTIVE
    Und ist "Peter Muster" in der Saison "Aktuell" Mitglied der Gruppe "Helfer"

  Szenario: Gruppe erfassen – Szenario 3: Doppelte Bezeichnung
    Angenommen die Gruppe "NLB" der Art TEAM ist erfasst
    Wenn ich die Gruppe mit folgenden Daten erfasse:
      | name      | NLB  |
      | groupType | TEAM |
    Dann wird nicht gespeichert und ich sehe die Meldung "Diese Gruppe existiert bereits"

  Szenario: Gruppe erfassen – Szenario 4: Pflichtfeld Bezeichnung
    Wenn ich die Gruppe mit folgenden Daten erfasse:
      | groupType | TEAM |
    Dann wird nicht gespeichert
    Und wird das Feld "name" markiert

  Szenario: Gruppe erfassen – Szenario 4: Pflichtfeld Gruppenart
    Wenn ich die Gruppe mit folgenden Daten erfasse:
      | name | NLB |
    Dann wird nicht gespeichert
    Und wird das Feld "groupType" markiert

  Szenario: Gruppe erfassen – Szenario 5: Fehlende Berechtigung ohne Anmeldung
    Angenommen ich bin nicht angemeldet
    Wenn ich die Gruppe mit folgenden Daten erfasse:
      | name      | NLB  |
      | groupType | TEAM |
    Dann wird die Anfrage abgewiesen

  Szenario: Gruppe erfassen – Szenario 5: Fehlende Berechtigung für Coach oder Spielerin
    Angenommen ich bin mit der Rolle Coach angemeldet
    Wenn ich die Gruppe mit folgenden Daten erfasse:
      | name      | NLB  |
      | groupType | TEAM |
    Dann sehe ich die Meldung "Keine Berechtigung"

  # --- Gruppe deaktivieren und reaktivieren -------------------------------

  Szenario: Gruppe deaktivieren – Szenario 1: Mitgliedschaften und Hierarchie bleiben erhalten
    Angenommen die Gruppe "Liga" der Art OTHER ist erfasst
    Und die Gruppe "U12" der Art TEAM ist erfasst
    Und die Gruppe "U12" ist Untergruppe von "Liga"
    Und die Person ist erfasst:
      | personType | NATURAL        |
      | teamMember | true           |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | birthDate  | vor 22 Jahren  |
      | email      | anna@muster.ch |
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U12" zugeordnet als PLAYER
    Und ich bei "Anna Muster" in der Gruppe "U12" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Wenn ich die Gruppe "U12" auf inaktiv setze
    Dann wird gespeichert
    Und ist die Gruppe "U12" inaktiv
    Und zeigt die Gruppenliste bei "U12" die Obergruppen "Liga" und die Untergruppen "-"
    Und besteht die Zuordnung von "Anna Muster" zur Gruppe "U12" in der Saison "Aktuell"

  Szenario: Gruppe deaktivieren – Szenario 4: Keine neuen Personen in inaktiver Gruppe
    Angenommen die Gruppe "U12" der Art OTHER ist erfasst
    Und ich die Gruppe "U12" auf inaktiv setze
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | firstName  | Peter           |
      | lastName   | Muster          |
      | email      | peter@muster.ch |
    Wenn ich "Peter Muster" der Gruppe "U12" für die Saison "Aktuell" zuordne
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Gruppe ist inaktiv"

  Szenario: Gruppe deaktivieren – Szenario 5: Gruppe reaktivieren
    Angenommen die Gruppe "U12" der Art OTHER ist erfasst
    Und ich die Gruppe "U12" auf inaktiv setze
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | firstName  | Peter           |
      | lastName   | Muster          |
      | email      | peter@muster.ch |
    Wenn ich die Gruppe "U12" auf aktiv setze
    Dann wird gespeichert
    Und ist die Gruppe "U12" aktiv
    Wenn ich "Peter Muster" der Gruppe "U12" für die Saison "Aktuell" zuordne
    Dann wird gespeichert

  Szenario: Gruppe löschen – Szenario 6: Die Geschäftsstelle löscht eine inaktive, unbenutzte Gruppe
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Und die Gruppe "Liga" der Art OTHER ist erfasst
    Und die Gruppe "Alt" der Art OTHER ist erfasst
    Und die Gruppe "Alt" ist Untergruppe von "Liga"
    Und ich die Gruppe "Alt" auf inaktiv setze
    Wenn ich die Gruppe "Alt" löschen will
    Dann wird gespeichert
    Und gibt es die Gruppe "Alt" nicht mehr

  Szenario: Gruppe löschen – Szenario 7: Aktive Gruppen werden nicht gelöscht
    Angenommen die Gruppe "U12" der Art OTHER ist erfasst
    Wenn ich die Gruppe "U12" löschen will
    Dann wird nicht gespeichert und ich sehe die Meldung "Nur inaktive Gruppen können gelöscht werden"
    Und ist die Gruppe "U12" aktiv

  Szenario: Gruppe löschen – Szenario 8: Gruppen mit früheren Mitgliedschaften werden nicht gelöscht
    Angenommen die Gruppe "U12" der Art OTHER ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "U12" zugeordnet
    Und ich bei "Anna Muster" in der Gruppe "U12" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Und ich die Gruppe "U12" auf inaktiv setze
    Wenn ich die Gruppe "U12" löschen will
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Gruppe hat Mitgliedschaften und kann nicht gelöscht werden"
    Und ist die Gruppe "U12" inaktiv

  # --- Ober- und Untergruppen zuordnen ------------------------------------

  Szenario: Hierarchie – Szenario 1: Obergruppe zuordnen
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Wenn ich die Gruppe "Funktionärin" als Obergruppe von "Geschäftsführerin" zuordne
    Dann wird gespeichert
    Und zeigt die Gruppenliste bei "Funktionärin" die Obergruppen "-" und die Untergruppen "Geschäftsführerin"
    Und zeigt die Gruppenliste bei "Geschäftsführerin" die Obergruppen "Funktionärin" und die Untergruppen "-"

  Szenario: Hierarchie – Szenario 2: Untergruppe zuordnen
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Webmaster" der Art FUNCTIONARY ist erfasst
    Wenn ich die Gruppe "Webmaster" als Untergruppe von "Funktionärin" zuordne
    Dann wird gespeichert
    Und zeigt die Gruppenliste bei "Funktionärin" die Obergruppen "-" und die Untergruppen "Webmaster"

  Szenario: Hierarchie – Szenario 3: Mehrere Obergruppen
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Vorstand" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Materialverantwortlicher" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Materialverantwortlicher" ist Untergruppe von "Funktionärin"
    Wenn ich der Gruppe "Materialverantwortlicher" die Gruppe "Vorstand" als Obergruppe zuordne
    Dann wird gespeichert
    Und zeigt die Gruppenliste bei "Materialverantwortlicher" die Obergruppen "Funktionärin, Vorstand" und die Untergruppen "-"

  Szenario: Hierarchie – Szenario 3b: Raute
    Angenommen die Gruppe "Gruppe A" der Art OTHER ist erfasst
    Und die Gruppe "Gruppe B" der Art OTHER ist erfasst
    Und die Gruppe "Gruppe C" der Art OTHER ist erfasst
    Und die Gruppe "Gruppe D" der Art OTHER ist erfasst
    Und die Gruppe "Gruppe B" ist Untergruppe von "Gruppe A"
    Und die Gruppe "Gruppe C" ist Untergruppe von "Gruppe A"
    Und die Gruppe "Gruppe D" ist Untergruppe von "Gruppe B"
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | firstName  | Peter           |
      | lastName   | Muster          |
      | email      | peter@muster.ch |
    Und "Peter Muster" ist in der Saison "Aktuell" der Gruppe "Gruppe D" zugeordnet
    Wenn ich die Gruppe "Gruppe D" als Untergruppe von "Gruppe C" zuordne
    Dann wird gespeichert
    Und zeigt die Gruppenliste bei "Gruppe D" die Obergruppen "Gruppe B, Gruppe C" und die Untergruppen "-"
    Und zeigt die Mitgliederliste der Gruppe "Gruppe A" für die Saison "Aktuell":
      | name         |
      | Peter Muster |
    Und ist "Peter Muster" in der Saison "Aktuell" Mitglied der Gruppe "Gruppe B"
    Und ist "Peter Muster" in der Saison "Aktuell" Mitglied der Gruppe "Gruppe C"

  Szenario: Hierarchie – Szenario 4: Zuordnung aufheben
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Webmaster" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Webmaster" ist Untergruppe von "Funktionärin"
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | firstName  | Peter           |
      | lastName   | Muster          |
      | email      | peter@muster.ch |
    Und "Peter Muster" ist in der Saison "Aktuell" der Gruppe "Webmaster" zugeordnet
    Wenn ich die Zuordnung von "Webmaster" als Untergruppe von "Funktionärin" entferne
    Dann wird gespeichert
    Und zeigt die Gruppenliste bei "Webmaster" die Obergruppen "-" und die Untergruppen "-"
    Und zeigt die Gruppenliste bei "Funktionärin" die Obergruppen "-" und die Untergruppen "-"
    Und ist "Peter Muster" in der Saison "Aktuell" nicht Mitglied der Gruppe "Funktionärin"
    Und ist "Peter Muster" in der Saison "Aktuell" Mitglied der Gruppe "Webmaster"

  Szenario: Hierarchie – Szenario 6: Selbstzuordnung verhindern
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Wenn ich die Gruppe "Funktionärin" sich selbst zuordnen will
    Dann wird nicht gespeichert und ich sehe die Meldung "Eine Gruppe kann nicht sich selbst zugeordnet werden"

  Szenario: Hierarchie – Szenario 7: Doppelte Zuordnung
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Webmaster" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Webmaster" ist Untergruppe von "Funktionärin"
    Wenn ich die Gruppe "Webmaster" als Untergruppe von "Funktionärin" zuordne
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Zuordnung existiert bereits"

  Szenario: Hierarchie – Szenario 8: Inaktive Gruppe
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Alt" der Art OTHER ist erfasst
    Und ich die Gruppe "Alt" auf inaktiv setze
    Wenn ich die Gruppe "Alt" als Untergruppe von "Funktionärin" zuordne
    Dann wird nicht gespeichert und ich sehe die Meldung "Inaktive Gruppen können nicht neu zugeordnet werden"

  Szenario: Hierarchie – Szenario 9: Transitive Mitgliedschaft
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Und die Person ist erfasst:
      | personType | NATURAL        |
      | firstName  | Anna           |
      | lastName   | Muster         |
      | email      | anna@muster.ch |
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "Geschäftsführerin" zugeordnet
    Dann zeigt die Mitgliederliste der Gruppe "Funktionärin" für die Saison "Aktuell":
      | name        | via               |
      | Anna Muster | Geschäftsführerin |

  # --- Gruppenhierarchie anzeigen -----------------------------------------

  Szenario: Gruppenhierarchie – Szenario 1: Gruppenliste mit Art, Status und direkten Beziehungen
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Webmaster" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Alt" der Art OTHER ist erfasst
    Und die Gruppe "Webmaster" ist Untergruppe von "Funktionärin"
    Und ich die Gruppe "Alt" auf inaktiv setze
    Dann zeigt die Gruppenliste bei "Funktionärin" die Art FUNCTIONARY und den Status ACTIVE
    Und zeigt die Gruppenliste bei "Funktionärin" die Obergruppen "-" und die Untergruppen "Webmaster"
    Und zeigt die Gruppenliste bei "Webmaster" die Obergruppen "Funktionärin" und die Untergruppen "-"
    Und zeigt die Gruppenliste bei "Alt" die Art OTHER und den Status INACTIVE

  Szenario: Gruppenhierarchie – Szenario 2: Baumansicht mit mehreren Obergruppen
    Angenommen die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Vorstand" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Webmaster" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Geschäftsführerin" ist Untergruppe von "Funktionärin"
    Und die Gruppe "Webmaster" ist Untergruppe von "Funktionärin"
    Und die Gruppe "Webmaster" ist Untergruppe von "Vorstand"
    Dann zeigt die Gruppenliste bei "Funktionärin" die Obergruppen "-" und die Untergruppen "Geschäftsführerin, Webmaster"
    Und zeigt die Gruppenliste bei "Vorstand" die Obergruppen "-" und die Untergruppen "Webmaster"
    Und zeigt die Gruppenliste bei "Webmaster" die Obergruppen "Funktionärin, Vorstand" und die Untergruppen "-"

  Szenario: Gruppenhierarchie – Szenario 3: Filter nach Gruppenart und Status
    Angenommen die Gruppe "U12" der Art TEAM ist erfasst
    Und die Gruppe "U18" der Art TEAM ist erfasst
    Und die Gruppe "U10" der Art TEAM ist erfasst
    Und die Gruppe "Funktionäre" der Art FUNCTIONARY ist erfasst
    Und ich die Gruppe "U10" auf inaktiv setze
    Dann zeigt die nach Art TEAM und Status ACTIVE gefilterte Gruppenliste genau "U12, U18"

  Szenario: Gruppenhierarchie – Szenario 4: Gruppen ohne Beziehung sind Wurzelgruppen
    Angenommen die Gruppe "Förderverein" der Art OTHER ist erfasst
    Dann ist die Gruppe "Förderverein" eine Wurzelgruppe
    Und zeigt die Gruppenliste bei "Förderverein" die Obergruppen "-" und die Untergruppen "-"
