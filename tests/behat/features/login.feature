# language: de
Funktionalität: Minimaler Login für Admin und Geschäftsstelle
  Als Geschäftsführer möchte ich mich anmelden, damit nur berechtigte Personen
  die Stammdaten sehen und bearbeiten. Die vollständige Authentifizierung mit
  OAuth 2.0 und Passkey folgt in einem späteren Sprint.

  Szenario: Anmeldung mit korrekten Angaben
    Angenommen die Testumgebung ist aufgesetzt
    Wenn ich mich mit "admin@example.org" und "geheim1234" anmelde
    Dann bin ich mit der Rolle Admin angemeldet

  Szenario: Anmeldung mit falschem Passwort
    Angenommen die Testumgebung ist aufgesetzt
    Wenn ich mich mit "admin@example.org" und "falsch1234" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"

  Szenario: Anmeldung mit unbekannter E-Mail-Adresse
    Angenommen die Testumgebung ist aufgesetzt
    Wenn ich mich mit "unbekannt@example.org" und "geheim1234" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"

  Szenario: Ohne Anmeldung ist die Personenliste gesperrt
    Angenommen ich bin nicht angemeldet
    Wenn ich die Personenliste abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Ohne Anmeldung kann keine Person erfasst werden
    Angenommen ich bin nicht angemeldet
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL         |
      | firstName  | Peter           |
      | lastName   | Muster          |
      | email      | peter@muster.ch |
    Dann wird die Anfrage abgewiesen

  Szenario: Anmeldung in drei Schritten – eindeutige E-Mail-Adresse braucht keinen Namen
    Angenommen die Testumgebung ist aufgesetzt
    Wenn ich im ersten Schritt die E-Mail-Adresse "admin@example.org" eingebe
    Dann werde ich nach dem Passwort gefragt

  Szenario: Szenario 5a – Unbekannte E-Mail-Adresse wird nach dem Namen gefragt und erst mit dem Passwort abgewiesen
    Angenommen die Testumgebung ist aufgesetzt
    Wenn ich im ersten Schritt die E-Mail-Adresse "unbekannt@example.org" eingebe
    Dann werde ich nach dem Namen gefragt
    Wenn ich mich mit "unbekannt@example.org", dem Namen "Max" "Muster" und "geheim1234" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"

  Szenario: Gemeinsame E-Mail-Adresse einer Familie verlangt den Namen
    Angenommen die Testumgebung ist aufgesetzt
    Und die Personen teilen sich die E-Mail-Adresse "familie@muster.ch" und haben ein Konto:
      | firstName | lastName | password   |
      | Peter     | Muster   | vater12345 |
      | Anna      | Muster   | mutter1234 |
      | Lea       | Muster   | tochter123 |
    Wenn ich im ersten Schritt die E-Mail-Adresse "familie@muster.ch" eingebe
    Dann werde ich nach dem Namen gefragt

  Szenario: Anmeldung mit gemeinsamer E-Mail-Adresse, Name und Passwort
    Angenommen die Testumgebung ist aufgesetzt
    Und die Personen teilen sich die E-Mail-Adresse "familie@muster.ch" und haben ein Konto:
      | firstName | lastName | password   |
      | Peter     | Muster   | vater12345 |
      | Lea       | Muster   | tochter123 |
    Wenn ich mich mit "familie@muster.ch", dem Namen "lea" "MUSTER" und "tochter123" anmelde
    Dann bin ich als "Lea Muster" angemeldet

  Szenario: Gemeinsame E-Mail-Adresse mit dem Passwort einer anderen Person
    Angenommen die Testumgebung ist aufgesetzt
    Und die Personen teilen sich die E-Mail-Adresse "familie@muster.ch" und haben ein Konto:
      | firstName | lastName | password   |
      | Peter     | Muster   | vater12345 |
      | Lea       | Muster   | tochter123 |
    Wenn ich mich mit "familie@muster.ch", dem Namen "Lea" "Muster" und "vater12345" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"

  Szenario: Gemeinsame E-Mail-Adresse ohne Namen kann sich nicht anmelden
    Angenommen die Testumgebung ist aufgesetzt
    Und die Personen teilen sich die E-Mail-Adresse "familie@muster.ch" und haben ein Konto:
      | firstName | lastName | password   |
      | Peter     | Muster   | vater12345 |
      | Lea       | Muster   | tochter123 |
    Wenn ich mich mit "familie@muster.ch" und "vater12345" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"

  Szenario: Szenario 12 – Ein Konto ohne Rolle kann sich anmelden (Basiszugang)
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich mich mit "anna.muster@example.org" und "geheim1234" anmelde
    Dann bin ich als "Anna Muster" angemeldet
    Und hat das Konto keine Rolle

  Szenario: Szenario 12 – Ohne Rolle gibt es keine Funktionen für andere Personen
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich versuche, die Personenliste abzurufen
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich versuche, eine Gruppenzuordnung zu ändern
    Dann erhalte ich keinen Zugriff (403 Forbidden)
