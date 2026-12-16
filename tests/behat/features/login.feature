# language: de
Funktionalität: Minimaler Login für Admin und Geschäftsstelle
  Als Geschäftsführer möchte ich mich anmelden, damit nur berechtigte Personen
  die Stammdaten sehen und bearbeiten. Die vollständige Authentifizierung mit
  OAuth 2.0 und Passkey folgt in einem späteren Sprint.

  Szenario: Anmeldung mit korrekten Angaben
    Angenommen die Testumgebung ist aufgesetzt
    Wenn ich mich mit "admin@example.org" und "geheimes-pw-1234" anmelde
    Dann bin ich mit der Rolle Admin angemeldet

  Szenario: Anmeldung mit falschem Passwort
    Angenommen die Testumgebung ist aufgesetzt
    Wenn ich mich mit "admin@example.org" und "falsches-pw-1234" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"

  Szenario: Anmeldung mit unbekannter E-Mail-Adresse
    Angenommen die Testumgebung ist aufgesetzt
    Wenn ich mich mit "unbekannt@example.org" und "geheimes-pw-1234" anmelde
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

  Szenario: Szenario 4 – Auch eine eindeutige E-Mail-Adresse verlangt den Namen
    Angenommen die Testumgebung ist aufgesetzt
    Wenn ich im ersten Schritt die E-Mail-Adresse "admin@example.org" eingebe
    Dann werde ich nach dem Namen gefragt
    Wenn ich mich ohne Namen mit "admin@example.org" und "geheimes-pw-1234" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"

  Szenario: Szenario 5a – Unbekannte E-Mail-Adresse wird nach dem Namen gefragt und erst mit dem Passwort abgewiesen
    Angenommen die Testumgebung ist aufgesetzt
    Wenn ich im ersten Schritt die E-Mail-Adresse "unbekannt@example.org" eingebe
    Dann werde ich nach dem Namen gefragt
    Wenn ich mich mit "unbekannt@example.org", dem Namen "Max" "Muster" und "geheimes-pw-1234" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"

  Szenario: Gemeinsame E-Mail-Adresse einer Familie verlangt den Namen
    Angenommen die Testumgebung ist aufgesetzt
    Und die Personen teilen sich die E-Mail-Adresse "familie@muster.ch" und haben ein Konto:
      | firstName | lastName | password   |
      | Peter     | Muster   | vater-pw-12345 |
      | Anna      | Muster   | mutter-pw-1234 |
      | Lea       | Muster   | tochter-pw-123 |
    Wenn ich im ersten Schritt die E-Mail-Adresse "familie@muster.ch" eingebe
    Dann werde ich nach dem Namen gefragt

  Szenario: Anmeldung mit gemeinsamer E-Mail-Adresse, Name und Passwort
    Angenommen die Testumgebung ist aufgesetzt
    Und die Personen teilen sich die E-Mail-Adresse "familie@muster.ch" und haben ein Konto:
      | firstName | lastName | password   |
      | Peter     | Muster   | vater-pw-12345 |
      | Lea       | Muster   | tochter-pw-123 |
    Wenn ich mich mit "familie@muster.ch", dem Namen "lea" "MUSTER" und "tochter-pw-123" anmelde
    Dann bin ich als "Lea Muster" angemeldet

  Szenario: Gemeinsame E-Mail-Adresse mit dem Passwort einer anderen Person
    Angenommen die Testumgebung ist aufgesetzt
    Und die Personen teilen sich die E-Mail-Adresse "familie@muster.ch" und haben ein Konto:
      | firstName | lastName | password   |
      | Peter     | Muster   | vater-pw-12345 |
      | Lea       | Muster   | tochter-pw-123 |
    Wenn ich mich mit "familie@muster.ch", dem Namen "Lea" "Muster" und "vater-pw-12345" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"

  Szenario: Gemeinsame E-Mail-Adresse ohne Namen kann sich nicht anmelden
    Angenommen die Testumgebung ist aufgesetzt
    Und die Personen teilen sich die E-Mail-Adresse "familie@muster.ch" und haben ein Konto:
      | firstName | lastName | password   |
      | Peter     | Muster   | vater-pw-12345 |
      | Lea       | Muster   | tochter-pw-123 |
    Wenn ich mich mit "familie@muster.ch" und "vater-pw-12345" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"

  Szenario: Szenario 12 – Ein Konto ohne Rolle kann sich anmelden (Basiszugang)
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich mich mit "anna.muster@example.org" und "geheimes-pw-1234" anmelde
    Dann bin ich als "Anna Muster" angemeldet
    Und hat das Konto keine Rolle

  Szenario: Szenario 12 – Ohne Rolle gibt es keine Funktionen für andere Personen
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich versuche, die Personenliste abzurufen
    Dann erhalte ich keinen Zugriff (403 Forbidden)
    Wenn ich versuche, eine Gruppenzuordnung zu ändern
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 6 – Drei Fehlversuche sperren die Passwort-Anmeldung
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich mich 2-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"
    Wenn ich mich 1-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Dann wird die Anfrage abgewiesen
    Und sehe ich eine Meldung, die "gesperrt" enthält
    Und ist die Passwort-Anmeldung von "anna.muster@example.org" für 5 Minuten gesperrt
    Und kann sich "Anna Muster" mit "anna.muster@example.org" und "geheimes-pw-1234" nicht anmelden

  Szenario: Szenario 6 – Nach der Wartezeit steigt die nächste Sperre auf das Doppelte
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Dann ist die Passwort-Anmeldung von "anna.muster@example.org" für 5 Minuten gesperrt
    Angenommen die Wartezeit der Sperre von "anna.muster@example.org" ist abgelaufen
    Wenn ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Dann ist die Passwort-Anmeldung von "anna.muster@example.org" für 10 Minuten gesperrt
    Angenommen die Wartezeit der Sperre von "anna.muster@example.org" ist abgelaufen
    Wenn ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Dann ist die Passwort-Anmeldung von "anna.muster@example.org" für 20 Minuten gesperrt

  Szenario: Szenario 6 – Die Sperre ist nach 24 Stunden begrenzt
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Und die Wartezeit der Sperre von "anna.muster@example.org" ist abgelaufen
    Und ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Und die Wartezeit der Sperre von "anna.muster@example.org" ist abgelaufen
    Und ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Und die Wartezeit der Sperre von "anna.muster@example.org" ist abgelaufen
    Und ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Und die Wartezeit der Sperre von "anna.muster@example.org" ist abgelaufen
    Und ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Und die Wartezeit der Sperre von "anna.muster@example.org" ist abgelaufen
    Und ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Und die Wartezeit der Sperre von "anna.muster@example.org" ist abgelaufen
    Und ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Und die Wartezeit der Sperre von "anna.muster@example.org" ist abgelaufen
    Und ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Und die Wartezeit der Sperre von "anna.muster@example.org" ist abgelaufen
    Und ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Und die Wartezeit der Sperre von "anna.muster@example.org" ist abgelaufen
    Und ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Dann ist die Passwort-Anmeldung von "anna.muster@example.org" für 1440 Minuten gesperrt

  Szenario: Szenario 6 – Eine erfolgreiche Anmeldung setzt Zähler und Stufe zurück
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich mich 2-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Und ich mich 1-mal mit "anna.muster@example.org" und "geheimes-pw-1234" anmelde
    Und ich mich 2-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"
    Und kann sich "Anna Muster" mit "anna.muster@example.org" und "geheimes-pw-1234" anmelden

  Szenario: Szenario 6 – Die Sperre gilt nur für dieses Konto
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Und die Personen teilen sich die E-Mail-Adresse "familie@muster.ch" und haben ein Konto:
      | firstName | lastName | password       |
      | Peter     | Muster   | vater-pw-12345 |
      | Lea       | Muster   | tochter-pw-123 |
    Wenn ich mich mit "familie@muster.ch", dem Namen "Peter" "Muster" und "falsches-pw-1234" anmelde
    Und ich mich mit "familie@muster.ch", dem Namen "Peter" "Muster" und "falsches-pw-1234" anmelde
    Und ich mich mit "familie@muster.ch", dem Namen "Peter" "Muster" und "falsches-pw-1234" anmelde
    Dann sehe ich eine Meldung, die "gesperrt" enthält
    Und kann sich "Lea Muster" mit "familie@muster.ch" und "tochter-pw-123" anmelden

  Szenario: Szenario 13 – Admin mit Passkey kann sich nicht mehr mit dem Passwort anmelden
    Angenommen die Testumgebung ist aufgesetzt
    Und das Konto "admin@example.org" hat einen Passkey
    Wenn ich mich mit "admin@example.org" und "geheimes-pw-1234" anmelde
    Dann wird die Anfrage abgewiesen
    Und sehe ich eine Meldung, die "Passkey oder Chilis-Konto" enthält

  Szenario: Szenario 13 – Nach der Frist ist auch ohne Passkey nur noch Passkey oder Microsoft möglich
    Angenommen die Testumgebung ist aufgesetzt
    Und die Rolle des Kontos "admin@example.org" wurde vor 15 Tagen zugewiesen
    Wenn ich mich mit "admin@example.org" und "geheimes-pw-1234" anmelde
    Dann wird die Anfrage abgewiesen
    Und sehe ich eine Meldung, die "Passkey oder Chilis-Konto" enthält

  Szenario: Szenario 13a – Innerhalb der Frist genügt das Passwort, solange es keinen Passkey gibt
    Angenommen die Testumgebung ist aufgesetzt
    Und die Rolle des Kontos "admin@example.org" wurde vor 13 Tagen zugewiesen
    Wenn ich mich mit "admin@example.org" und "geheimes-pw-1234" anmelde
    Dann bin ich mit der Rolle Admin angemeldet

  Szenario: Szenario 13a – Das Profil fordert zur Passkey-Einrichtung bis zum Ende der Frist auf
    Angenommen die Testumgebung ist aufgesetzt
    Und die Rolle des Kontos "admin@example.org" wurde vor 13 Tagen zugewiesen
    Wenn ich mich mit "admin@example.org" und "geheimes-pw-1234" anmelde
    Und ich mein Profil öffne
    Dann verlangt das Profil einen Passkey bis in 1 Tagen

  Szenario: Szenario 13a – Mit Passkey verlangt das Profil nichts mehr
    Angenommen die Testumgebung ist aufgesetzt
    Und die Rolle des Kontos "admin@example.org" wurde vor 3 Tagen zugewiesen
    Wenn ich mich mit "admin@example.org" und "geheimes-pw-1234" anmelde
    Und ich mein Profil öffne
    Dann verlangt das Profil einen Passkey bis in 11 Tagen
    Und das Konto "admin@example.org" hat einen Passkey
    Und ich mein Profil öffne
    Dann verlangt das Profil keinen Passkey

  Szenario: Szenario 13 – Ein falsches Passwort verrät die Rolle nicht
    Angenommen die Testumgebung ist aufgesetzt
    Und das Konto "admin@example.org" hat einen Passkey
    Wenn ich mich mit "admin@example.org" und "falsches-pw-1234" anmelde
    Dann sehe ich die Meldung "E-Mail-Adresse oder Passwort ist falsch"
