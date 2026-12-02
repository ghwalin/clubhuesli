# language: de
Funktionalität: Eigenes Profil bearbeiten
  Als angemeldete Person möchte ich meine E-Mail-Adresse und mein Passwort ändern und
  einen Passkey anlegen, damit ich meine Zugangsdaten selbst aktuell halten kann.

  Grundlage:
    Angenommen die Testumgebung ist aufgesetzt
    Und ich bin mit der Rolle Admin angemeldet

  Szenario: Szenario 1 – Profil öffnen zeigt nur die eigenen Daten
    Wenn ich mein Profil öffne
    Dann zeigt das Profil als Name "Admin Example"
    Und zeigt das Profil als E-Mail-Adresse "user@example.org"
    Und zeigt das Profil als Rollen "Admin"

  Szenario: Szenario 2 – E-Mail-Adresse ändern
    Wenn ich meine E-Mail-Adresse auf "neu@example.org" ändere und mit dem Passwort "geheim1234" bestätige
    Dann wird gespeichert
    Und zeigt das Profil als E-Mail-Adresse "neu@example.org"
    Und kann ich mich mit "neu@example.org" und "geheim1234" anmelden
    Und kann ich mich mit "user@example.org" und "geheim1234" nicht anmelden

  Szenario: Szenario 3 – Ungültige E-Mail-Adresse
    Wenn ich meine E-Mail-Adresse auf "keine-adresse" ändere und mit dem Passwort "geheim1234" bestätige
    Dann wird nicht gespeichert
    Und wird das Feld "email" markiert

  Szenario: Szenario 3 – Ohne E-Mail-Adresse
    Wenn ich meine E-Mail-Adresse auf "" ändere und mit dem Passwort "geheim1234" bestätige
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte E-Mail-Adresse eingeben"

  Szenario: Szenario 4 – Adresse mit demselben Namen ist bereits vergeben
    Angenommen die Personen teilen sich die E-Mail-Adresse "familie@example.org" und haben ein Konto:
      | firstName | lastName | password   |
      | Admin     | Example  | vater12345 |
    Wenn ich meine E-Mail-Adresse auf "familie@example.org" ändere und mit dem Passwort "geheim1234" bestätige
    Dann wird nicht gespeichert und ich sehe die Meldung "Diese Kombination aus E-Mail-Adresse und Name hat bereits ein Konto"

  Szenario: Szenario 5 – Gemeinsame E-Mail-Adresse mit anderem Namen
    Angenommen die Personen teilen sich die E-Mail-Adresse "familie@example.org" und haben ein Konto:
      | firstName | lastName | password   |
      | Peter     | Muster   | vater12345 |
    Wenn ich meine E-Mail-Adresse auf "familie@example.org" ändere und mit dem Passwort "geheim1234" bestätige
    Dann wird gespeichert
    Wenn ich im ersten Schritt die E-Mail-Adresse "familie@example.org" eingebe
    Dann werde ich nach dem Namen gefragt

  Szenario: Szenario 6 – Falsches aktuelles Passwort ändert nichts
    Wenn ich meine E-Mail-Adresse auf "neu@example.org" ändere und mit dem Passwort "falsch1234" bestätige
    Dann wird nicht gespeichert und ich sehe die Meldung "Das aktuelle Passwort ist falsch"
    Und kann ich mich mit "user@example.org" und "geheim1234" anmelden
    Wenn ich mein Passwort von "falsch1234" auf "neues-pw-123" ändere
    Dann wird nicht gespeichert und ich sehe die Meldung "Das aktuelle Passwort ist falsch"

  Szenario: Szenario 7 – Passwort ändern beendet die anderen Sitzungen
    Angenommen ich bin zusätzlich in einer zweiten Sitzung angemeldet
    Wenn ich mein Passwort von "geheim1234" auf "neues-pw-123" ändere
    Dann wird gespeichert
    Und kann ich mich mit "user@example.org" und "neues-pw-123" anmelden
    Und kann ich mich mit "user@example.org" und "geheim1234" nicht anmelden
    Und ist die zweite Sitzung beendet
    Und bleibt meine Sitzung aktiv

  Szenario: Szenario 8 – Zu kurzes neues Passwort
    Wenn ich mein Passwort von "geheim1234" auf "kurz" ändere
    Dann wird nicht gespeichert und ich sehe die Meldung "Passwort: mindestens 8 Zeichen"

  Szenario: Szenario 8 – Wiederholung stimmt nicht überein
    Wenn ich mein Passwort von "geheim1234" auf "neues-pw-123" mit der Wiederholung "anderes-pw-1" ändere
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Passwörter stimmen nicht überein"

  Szenario: Szenario 8 – Neues Passwort gleich dem aktuellen
    Wenn ich mein Passwort von "geheim1234" auf "geheim1234" ändere
    Dann wird nicht gespeichert und ich sehe die Meldung "Das neue Passwort muss sich vom aktuellen unterscheiden"

  Szenario: Szenario 9 – Passkey anlegen und damit anmelden
    Wenn ich einen Passkey mit der Bezeichnung "iPhone von Anna" hinzufüge
    Dann wird gespeichert
    Und enthält meine Passkey-Liste 1 Eintrag
    Und trägt der Passkey die Bezeichnung "iPhone von Anna"
    Und kann ich mich mit dem Passkey als "Admin Example" anmelden

  Szenario: Szenario 9 – Passkey ohne Bezeichnung
    Wenn ich einen Passkey hinzufüge
    Dann wird gespeichert
    Und enthält meine Passkey-Liste 1 Eintrag

  Szenario: Szenario 10 – Prüfung auf dem Gerät fehlgeschlagen
    Wenn ich einen Passkey hinzufügen will und die Prüfung auf dem Gerät fehlschlägt
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Passkey konnte nicht geprüft werden"
    Und enthält meine Passkey-Liste 0 Einträge

  Szenario: Szenario 10 – Derselbe Passkey wird nicht doppelt angelegt
    Angenommen ich einen Passkey hinzufüge
    Wenn ich denselben Passkey nochmals hinzufüge
    Dann wird nicht gespeichert und ich sehe die Meldung "Dieser Passkey ist bereits registriert"
    Und enthält meine Passkey-Liste 1 Eintrag

  Szenario: Szenario 12 – Passkey entfernen, solange eine andere Anmeldemethode bleibt
    Angenommen ich einen Passkey hinzufüge
    Wenn ich den Passkey entferne
    Dann wird gespeichert
    Und enthält meine Passkey-Liste 0 Einträge
    Und kann ich mich mit dem Passkey nicht mehr anmelden

  Szenario: Szenario 13 – Chilis-Konto ändert keine Zugangsdaten
    Angenommen mein Konto ist mit einem Chilis-Konto verknüpft
    Wenn ich mein Profil öffne
    Dann wird gespeichert
    Wenn ich meine E-Mail-Adresse auf "neu@example.org" ändere und mit dem Passwort "geheim1234" bestätige
    Dann wird die Anfrage abgewiesen
    Wenn ich mein Passwort von "geheim1234" auf "neues-pw-123" ändere
    Dann wird die Anfrage abgewiesen
    Wenn ich einen Passkey hinzufüge
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 15 – Ohne Anmeldung gibt es kein Profil
    Angenommen ich bin nicht angemeldet
    Wenn ich mein Profil öffne
    Dann wird die Anfrage abgewiesen
    Wenn ich mein Passwort von "geheim1234" auf "neues-pw-123" ändere
    Dann wird die Anfrage abgewiesen
