# language: de
Funktionalität: Juristische Personen verwalten
  Als Geschäftsführer möchte ich Sponsoren, Gönner, Partner und Gemeinden als
  juristische Personen mit ihrer Kontaktperson erfassen und verwalten.

  Grundlage:
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet

  Szenario: Szenario 1 – Juristische Person mit Kontaktperson anlegen
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Anna           |
      | contactLastName  | Muster         |
      | email            | info@jensen.ch |
    Dann wird die Person gespeichert
    Und erscheint "Jensen AG" in der Personenliste
    Und ist das Feld "personTypeLabel" auf "Juristische Person" gesetzt

  Szenario: Szenario 2 – Ohne Kontaktperson nicht speicherbar
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | LEGAL          |
      | name       | Jensen AG      |
      | email      | info@jensen.ch |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte Vor- und Nachname der Kontaktperson erfassen"

  Szenario: Szenario 3 – Kontaktperson ändern
    Angenommen die Person ist erfasst:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Anna           |
      | contactLastName  | Muster         |
      | email            | info@jensen.ch |
    Wenn ich bei "Jensen AG" folgende Daten speichere:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Beat           |
      | contactLastName  | Keller         |
      | email            | info@jensen.ch |
    Dann wird die Person gespeichert
    Und ist das Feld "contactName" auf "Beat Keller" gesetzt

  Szenario: Szenario 4 – Juristische Person bearbeiten
    Angenommen die Person ist erfasst:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Anna           |
      | contactLastName  | Muster         |
      | email            | info@jensen.ch |
    Wenn ich bei "Jensen AG" folgende Daten speichere:
      | personType       | LEGAL          |
      | name             | Jensen Sport AG |
      | contactFirstName | Anna           |
      | contactLastName  | Muster         |
      | email            | info@jensen.ch |
      | street           | Dorfstrasse    |
      | zip              | 8000           |
      | city             | Zürich         |
    Dann wird die Person gespeichert
    Und erscheint "Jensen Sport AG" in der Personenliste

  Szenario: Szenario 7 – Juristische Person löschen
    Angenommen die Person ist erfasst:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Anna           |
      | contactLastName  | Muster         |
      | email            | info@jensen.ch |
    Wenn ich "Jensen AG" lösche und die Sicherheitsabfrage bestätige
    Dann erscheint "Jensen AG" nicht in der Personenliste

  Szenario: Szenario 8 – Unterstützung und Notiz erfassen
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType       | LEGAL                      |
      | name             | Jensen AG                  |
      | contactFirstName | Anna                       |
      | contactLastName  | Muster                     |
      | email            | info@jensen.ch             |
      | support          | Trikotsponsoring 2026–2028 |
      | note             | Kontakt über die GL        |
    Dann wird die Person gespeichert
    Und ist das Feld "support" auf "Trikotsponsoring 2026–2028" gesetzt
    Und ist das Feld "note" auf "Kontakt über die GL" gesetzt


  Szenario: Szenario 5 – Unterstützung endet
    Angenommen die vergangene Saison "Vorjahr" ist erfasst
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "Sponsoren" der Art OTHER ist erfasst
    Und die Person ist erfasst:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Anna           |
      | contactLastName  | Muster         |
      | email            | info@jensen.ch |
    Und "Jensen AG" ist in der Saison "Vorjahr" der Gruppe "Sponsoren" zugeordnet
    Dann ist "Jensen AG" in der Saison "Vorjahr" Mitglied der Gruppe "Sponsoren"
    Und ist "Jensen AG" in der Saison "Aktuell" nicht Mitglied der Gruppe "Sponsoren"
    Und erscheint "Jensen AG" in der Personenliste

  Szenario: Szenario 6 – Unterstützung endet während der Saison
    Angenommen die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "Sponsoren" der Art OTHER ist erfasst
    Und die Person ist erfasst:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Anna           |
      | contactLastName  | Muster         |
      | email            | info@jensen.ch |
    Und "Jensen AG" ist in der Saison "Aktuell" der Gruppe "Sponsoren" zugeordnet
    Wenn ich bei "Jensen AG" in der Gruppe "Sponsoren" und der Saison "Aktuell" das Austrittsdatum gestern erfasse
    Dann wird gespeichert
    Und besteht die Zuordnung von "Jensen AG" zur Gruppe "Sponsoren" in der Saison "Aktuell"
    Und zeigt die Mitgliederliste der Gruppe "Sponsoren" für die Saison "Aktuell" keine Einträge
    Und zeigt die Mitgliederliste der Gruppe "Sponsoren" für die Saison "Aktuell" mit Ehemaligen:
      | name      | former |
      | Jensen AG | ja     |

  Szenario: Szenario 6a – Austritt aus dem Verein
    Angenommen die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "Sponsoren" der Art OTHER ist erfasst
    Und die Person ist erfasst:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Anna           |
      | contactLastName  | Muster         |
      | email            | info@jensen.ch |
    Und "Jensen AG" ist in der Saison "Aktuell" der Gruppe "Sponsoren" zugeordnet
    Wenn ich bei "Jensen AG" den Austritt aus dem Verein wähle und die Sicherheitsabfrage bestätige
    Dann hat die Zuordnung von "Jensen AG" zur Gruppe "Sponsoren" in der Saison "Aktuell" das Austrittsdatum Saisonende

  Szenario: Szenario 7 – Löschen entfernt auch die Gruppenzuordnungen
    Angenommen die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "Sponsoren" der Art OTHER ist erfasst
    Und die Person ist erfasst:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Anna           |
      | contactLastName  | Muster         |
      | email            | info@jensen.ch |
    Und "Jensen AG" ist in der Saison "Aktuell" der Gruppe "Sponsoren" zugeordnet
    Wenn ich "Jensen AG" lösche und die Sicherheitsabfrage bestätige
    Dann erscheint "Jensen AG" nicht in der Personenliste
    Und ist "Jensen AG" in der Saison "Aktuell" nicht Mitglied der Gruppe "Sponsoren"

  Szenario: Szenario 7a – Personennummer erfassen
    Angenommen die Person ist erfasst:
      | personType       | LEGAL          |
      | name             | Jensen AG      |
      | contactFirstName | Anna           |
      | contactLastName  | Muster         |
      | email            | info@jensen.ch |
      | personNumber     | 20001          |
    Dann zeigt die Personenliste bei "Jensen AG" die Personennummer "20001"
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType       | LEGAL          |
      | name             | Keller AG      |
      | contactFirstName | Beat           |
      | contactLastName  | Keller         |
      | email            | info@keller.ch |
      | personNumber     | 20001          |
    Dann wird nicht gespeichert und ich sehe die Meldung "Diese Personennummer ist bereits vergeben"
