# language: de
Funktionalität: Coach erfasst Erziehungsberechtigte und AHV-Nummer
  Als Coach möchte ich mit einer minderjährigen Spielerin gleich die Eltern erfassen,
  damit sie die E-Mails zum Team erhalten.
  (Story «Natürliche Personen verwalten», Szenarien 15 bis 17)

  Grundlage:
    Angenommen die Testumgebung ist aufgesetzt
    Und ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U12" der Art TEAM ist erfasst
    Und ich bin als Coach des Teams "U12" angemeldet

  Szenario: Spielerin ohne eigene E-Mail-Adresse mit neuem Elternteil
    Wenn ich die minderjährige Spielerin "Lea Meier" für das Team "U12" mit "Petra Meier" ("petra@meier.ch") als erziehungsberechtigter Person erfasse
    Dann wird die Person gespeichert
    Wenn ich bin mit der Rolle Admin angemeldet
    Dann ist bei "Lea Meier" die erziehungsberechtigte Person "Petra Meier" sichtbar

  Szenario: Der Elternteil eines Geschwisters wird nicht doppelt erfasst
    Wenn ich die minderjährige Spielerin "Lea Meier" für das Team "U12" mit "Petra Meier" ("petra@meier.ch") als erziehungsberechtigter Person erfasse
    Und ich die minderjährige Spielerin "Mia Meier" für das Team "U12" mit "petra meier" ("Petra@Meier.ch") als erziehungsberechtigter Person erfasse
    Dann wird die Person gespeichert
    Und ist "Petra Meier" 1-mal erfasst

  Szenario: Ohne E-Mail-Adresse des Elternteils wird nichts gespeichert
    Wenn ich die minderjährige Spielerin "Lea Meier" für das Team "U12" mit "Petra Meier" ("") als erziehungsberechtigter Person erfasse
    Dann wird nicht gespeichert und ich sehe die Meldung "Erziehungsberechtigte: Bitte E-Mail-Adresse erfassen"
    Und ist "Lea Meier" 0-mal erfasst
    Und ist "Petra Meier" 0-mal erfasst

  Szenario: Erziehungsberechtigte bei einer bestehenden Spielerin ergänzen
    Wenn ich die minderjährige Spielerin "Lea Meier" für das Team "U12" mit "Petra Meier" ("petra@meier.ch") als erziehungsberechtigter Person erfasse
    Und ich "Paul Meier" ("paul@meier.ch") bei "Lea Meier" als erziehungsberechtigte Person ergänze
    Dann wird die Person gespeichert
    Wenn ich bin mit der Rolle Admin angemeldet
    Dann ist bei "Lea Meier" die erziehungsberechtigte Person "Petra Meier" sichtbar
    Und ist bei "Lea Meier" die erziehungsberechtigte Person "Paul Meier" sichtbar

  Szenario: Die AHV-Nummer ist für den Coach nur beim Erfassen eingebbar
    Wenn ich die Spielerin "Nina Neu" für das Team "U12" mit der AHV-Nummer "756.1234.5678.97" erfasse
    Dann wird die Person gespeichert
    Und sehe ich die AHV-Nummer von "Nina Neu" nicht
    Und ist bei "Nina Neu" die AHV-Nummer "756.1234.5678.97" gespeichert
    Wenn ich bei "Nina Neu" folgende Daten speichere:
      | ahvNumber | 756.9999.9999.99 |
      | phone     | 079 123 45 67    |
    Dann wird die Person gespeichert
    Und ist bei "Nina Neu" die AHV-Nummer "756.1234.5678.97" gespeichert

  Szenario: Eine Verknüpfung des Coachs wartet auf die Bestätigung
    Wenn ich die minderjährige Spielerin "Lea Meier" für das Team "U12" mit "Petra Meier" ("petra@meier.ch") als erziehungsberechtigter Person erfasse
    Dann wartet die Verknüpfung von "Petra Meier" mit "Lea Meier" auf eine Bestätigung
    Wenn ich die Verknüpfung von "Petra Meier" mit "Lea Meier" bestätige
    Dann wird die Bestätigung mit dem Status 403 abgelehnt
    Wenn ich bin mit der Rolle Admin angemeldet
    Und ich die Verknüpfung von "Petra Meier" mit "Lea Meier" bestätige
    Dann ist die Verknüpfung von "Petra Meier" mit "Lea Meier" bestätigt

  Szenario: Was der Admin verknüpft, ist sofort bestätigt
    Wenn ich die minderjährige Spielerin "Lea Meier" für das Team "U12" mit "Petra Meier" ("petra@meier.ch") als erziehungsberechtigter Person erfasse
    Und ich bin mit der Rolle Admin angemeldet
    Und die Person ist erfasst:
      | personType | NATURAL       |
      | firstName  | Paul          |
      | lastName   | Meier         |
      | email      | paul@meier.ch |
    Und ich "Paul Meier" als erziehungsberechtigt mit "Lea Meier" verknüpfe
    Dann ist die Verknüpfung von "Paul Meier" mit "Lea Meier" bestätigt
