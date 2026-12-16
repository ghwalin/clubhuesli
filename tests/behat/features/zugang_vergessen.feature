# language: de
Funktionalität: Zugang vergessen und Benachrichtigung bei geänderten Anmeldemethoden
  Als Person, die sich nicht mehr anmelden kann, möchte ich per E-Mail-Link ein neues Passwort festlegen,
  und als Benutzerin möchte ich per Mail erfahren, wenn an meinen Anmeldemethoden etwas geändert wurde.

  Grundlage:
    Angenommen die Testumgebung ist aufgesetzt
    Und ich bin als "Anna Muster" ohne Rolle angemeldet

  Szenario: Szenario 8 – Link zum Zurücksetzen per Mail
    Wenn ich für "anna.muster@example.org" «Zugang vergessen» wähle
    Dann wird gespeichert
    Und liegen 1 Mail mit einem Link zum Zurücksetzen an "anna.muster@example.org" in der Warteschlange
    Und hat der Link zum Zurücksetzen den Zustand "valid"

  Szenario: Szenario 8 – Die Antwort verrät nicht, ob das Konto existiert
    Wenn ich für "anna.muster@example.org" «Zugang vergessen» wähle
    Dann ist die Antwort dieselbe wie für eine unbekannte Adresse bei «Zugang vergessen»
    Wenn ich für "niemand@example.org" «Zugang vergessen» wähle
    Dann wird gespeichert
    Und liegen 0 Mails mit einem Link zum Zurücksetzen an "niemand@example.org" in der Warteschlange

  Szenario: Szenario 8 – Neues Passwort festlegen
    Angenommen ich für "anna.muster@example.org" «Zugang vergessen» wähle
    Und liegen 1 Mail mit einem Link zum Zurücksetzen an "anna.muster@example.org" in der Warteschlange
    Wenn ich den Link zum Zurücksetzen öffne und das Passwort "neues-passwort-1234" festlege
    Dann wird gespeichert
    Und kann sich "Anna Muster" mit "anna.muster@example.org" und "neues-passwort-1234" anmelden
    Und kann sich "Anna Muster" mit "anna.muster@example.org" und "geheimes-pw-1234" nicht anmelden

  Szenario: Szenario 8 – Der Link gilt nur einmal
    Angenommen ich für "anna.muster@example.org" «Zugang vergessen» wähle
    Und liegen 1 Mail mit einem Link zum Zurücksetzen an "anna.muster@example.org" in der Warteschlange
    Und ich den Link zum Zurücksetzen öffne und das Passwort "neues-passwort-1234" festlege
    Wenn ich den Link zum Zurücksetzen öffne und das Passwort "anderes-passwort-12" festlege
    Dann wird die Anfrage abgewiesen
    Und hat der Link zum Zurücksetzen den Zustand "used"
    Und kann sich "Anna Muster" mit "anna.muster@example.org" und "neues-passwort-1234" anmelden

  Szenario: Szenario 8 – Ein abgelaufener Link wird abgewiesen
    Angenommen ich für "anna.muster@example.org" «Zugang vergessen» wähle
    Und liegen 1 Mail mit einem Link zum Zurücksetzen an "anna.muster@example.org" in der Warteschlange
    Und der Link zum Zurücksetzen von "Anna Muster" abgelaufen ist
    Wenn ich den Link zum Zurücksetzen öffne und das Passwort "neues-passwort-1234" festlege
    Dann wird die Anfrage abgewiesen
    Und hat der Link zum Zurücksetzen den Zustand "expired"
    Und kann sich "Anna Muster" mit "anna.muster@example.org" und "geheimes-pw-1234" anmelden

  Szenario: Szenario 8 – Ein schwaches Passwort wird abgelehnt und der Link bleibt gültig
    Angenommen ich für "anna.muster@example.org" «Zugang vergessen» wähle
    Und liegen 1 Mail mit einem Link zum Zurücksetzen an "anna.muster@example.org" in der Warteschlange
    Wenn ich den Link zum Zurücksetzen öffne und das Passwort "kurz" festlege
    Dann wird die Anfrage abgewiesen
    Und hat der Link zum Zurücksetzen den Zustand "valid"

  Szenario: Szenario 8 – Ein neuer Link macht den früheren ungültig
    Angenommen ich für "anna.muster@example.org" «Zugang vergessen» wähle
    Und liegen 1 Mail mit einem Link zum Zurücksetzen an "anna.muster@example.org" in der Warteschlange
    Und ich für "anna.muster@example.org" «Zugang vergessen» wähle
    Dann hat der Link zum Zurücksetzen den Zustand "invalid"

  Szenario: Szenario 8 – Das Zurücksetzen hebt die Sperre nach Fehlversuchen auf
    Angenommen ich mich 3-mal mit "anna.muster@example.org" und "falsches-pw-1234" anmelde
    Und kann sich "Anna Muster" mit "anna.muster@example.org" und "geheimes-pw-1234" nicht anmelden
    Und ich für "anna.muster@example.org" «Zugang vergessen» wähle
    Und liegen 1 Mail mit einem Link zum Zurücksetzen an "anna.muster@example.org" in der Warteschlange
    Wenn ich den Link zum Zurücksetzen öffne und das Passwort "neues-passwort-1234" festlege
    Dann kann sich "Anna Muster" mit "anna.muster@example.org" und "neues-passwort-1234" anmelden

  Szenario: Szenario 8 – Höchstens drei Mails pro Konto und Stunde
    Wenn ich 5-mal «Zugang vergessen» für "anna.muster@example.org" wähle
    Dann wird gespeichert
    Und liegen 3 Mails mit einem Link zum Zurücksetzen an "anna.muster@example.org" in der Warteschlange

  Szenario: Szenario 8 – Ein Chilis-Konto bekommt keinen Link
    Angenommen mein Konto ist mit einem Chilis-Konto verknüpft
    Wenn ich für "admin@example.org" «Zugang vergessen» wähle
    Dann wird gespeichert
    Und liegen 0 Mails mit einem Link zum Zurücksetzen an "admin@example.org" in der Warteschlange

  Szenario: Szenario 9 – Neues Passwort durch Zurücksetzen wird gemeldet
    Angenommen ich für "anna.muster@example.org" «Zugang vergessen» wähle
    Und liegen 1 Mail mit einem Link zum Zurücksetzen an "anna.muster@example.org" in der Warteschlange
    Wenn ich den Link zum Zurücksetzen öffne und das Passwort "neues-passwort-1234" festlege
    Dann liegt eine Mail «Passwort zurückgesetzt» an "anna.muster@example.org" in der Warteschlange

  Szenario: Szenario 9 – Passwortänderung wird gemeldet
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "neues-pw-1234" ändere
    Dann wird gespeichert
    Und liegt eine Mail «Passwort geändert» an "anna.muster@example.org" in der Warteschlange

  Szenario: Szenario 9 – Eine abgewiesene Änderung wird nicht gemeldet
    Wenn ich mein Passwort von "falsches-pw-1234" auf "neues-pw-1234" ändere
    Dann wird nicht gespeichert und ich sehe die Meldung "Das aktuelle Passwort ist falsch"
    Und liegt keine Mail «Passwort geändert» an "anna.muster@example.org" in der Warteschlange

  Szenario: Szenario 9 – Passkey hinzufügen und entfernen wird gemeldet
    Wenn ich einen Passkey mit der Bezeichnung "iPhone von Anna" hinzufüge
    Dann wird gespeichert
    Und liegt eine Mail «Passkey hinzugefügt» an "anna.muster@example.org" in der Warteschlange
    Wenn ich den Passkey entferne
    Dann wird gespeichert
    Und liegt eine Mail «Passkey entfernt» an "anna.muster@example.org" in der Warteschlange
