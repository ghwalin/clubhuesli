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
    Wenn ich meine E-Mail-Adresse auf "neu@example.org" ändere und mit dem Passwort "geheimes-pw-1234" bestätige
    Dann wird gespeichert
    Und zeigt das Profil als E-Mail-Adresse "neu@example.org"
    Und kann ich mich mit "neu@example.org" und "geheimes-pw-1234" anmelden
    Und kann ich mich mit "user@example.org" und "geheimes-pw-1234" nicht anmelden

  Szenario: Szenario 3 – Ungültige E-Mail-Adresse
    Wenn ich meine E-Mail-Adresse auf "keine-adresse" ändere und mit dem Passwort "geheimes-pw-1234" bestätige
    Dann wird nicht gespeichert
    Und wird das Feld "email" markiert

  Szenario: Szenario 3 – Ohne E-Mail-Adresse
    Wenn ich meine E-Mail-Adresse auf "" ändere und mit dem Passwort "geheimes-pw-1234" bestätige
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte E-Mail-Adresse eingeben"

  Szenario: Szenario 4 – Adresse mit demselben Namen ist bereits vergeben
    Angenommen die Personen teilen sich die E-Mail-Adresse "familie@example.org" und haben ein Konto:
      | firstName | lastName | password   |
      | Admin     | Example  | vater-pw-12345 |
    Wenn ich meine E-Mail-Adresse auf "familie@example.org" ändere und mit dem Passwort "geheimes-pw-1234" bestätige
    Dann wird nicht gespeichert und ich sehe die Meldung "Diese Kombination aus E-Mail-Adresse und Name hat bereits ein Konto"

  Szenario: Szenario 5 – Gemeinsame E-Mail-Adresse mit anderem Namen
    Angenommen die Personen teilen sich die E-Mail-Adresse "familie@example.org" und haben ein Konto:
      | firstName | lastName | password   |
      | Peter     | Muster   | vater-pw-12345 |
    Wenn ich meine E-Mail-Adresse auf "familie@example.org" ändere und mit dem Passwort "geheimes-pw-1234" bestätige
    Dann wird gespeichert
    Wenn ich im ersten Schritt die E-Mail-Adresse "familie@example.org" eingebe
    Dann werde ich nach dem Namen gefragt

  Szenario: Szenario 6 – Falsches aktuelles Passwort ändert nichts
    Wenn ich meine E-Mail-Adresse auf "neu@example.org" ändere und mit dem Passwort "falsches-pw-1234" bestätige
    Dann wird nicht gespeichert und ich sehe die Meldung "Das aktuelle Passwort ist falsch"
    Und kann ich mich mit "user@example.org" und "geheimes-pw-1234" anmelden
    Wenn ich mein Passwort von "falsches-pw-1234" auf "neues-pw-123" ändere
    Dann wird nicht gespeichert und ich sehe die Meldung "Das aktuelle Passwort ist falsch"

  Szenario: Szenario 6 – Personalien brauchen die Bestätigung mit dem Passwort
    Angenommen ich bin als "Anna Muster" ohne Rolle und mit unvollständigem Profil angemeldet
    Wenn ich meine Personalien ohne Bestätigung wie folgt ändere:
      | phone | 079 123 45 67 |
    Dann wird nicht gespeichert und ich sehe die Meldung "Das aktuelle Passwort ist falsch"
    Wenn ich meine Personalien mit dem Passwort "falsches-pw-1234" wie folgt ändere:
      | phone | 079 123 45 67 |
    Dann wird nicht gespeichert und ich sehe die Meldung "Das aktuelle Passwort ist falsch"
    Und hat der Personen-Datensatz von "Anna Muster" bei "phone" den Wert ""
    Wenn ich meine Personalien mit dem Passwort "geheimes-pw-1234" wie folgt ändere:
      | birthDate | 1990-01-31    |
      | phone     | 079 123 45 67 |
    Dann wird gespeichert
    Und hat der Personen-Datensatz von "Anna Muster" bei "phone" den Wert "079 123 45 67"

  Szenario: Szenario 6 – Ohne Passwort bestätigt eine frische Anmeldung mit Passkey
    Angenommen ich bin als "Paula Passkey" ohne Passwort mit Passkey angemeldet
    Wenn ich meine Personalien ohne Bestätigung wie folgt ändere:
      | phone | 079 123 45 67 |
    Dann wird gespeichert
    Und zeigt das Profil bei den Personalien das Feld "phone" als "079 123 45 67"

  Szenario: Szenario 6 – Eine ältere Anmeldung mit Passkey genügt nicht
    Angenommen ich bin als "Paula Passkey" ohne Passwort mit Passkey angemeldet vor 6 Minuten
    Wenn ich meine Personalien ohne Bestätigung wie folgt ändere:
      | phone | 079 123 45 67 |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte melde dich erneut mit Passkey oder Microsoft an, um diese Änderung zu bestätigen"
    Und hat der Personen-Datensatz von "Paula Passkey" bei "phone" den Wert ""

  Szenario: Szenario 7 – Passwort ändern beendet die anderen Sitzungen
    Angenommen ich bin zusätzlich in einer zweiten Sitzung angemeldet
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "neues-pw-123" ändere
    Dann wird gespeichert
    Und kann ich mich mit "user@example.org" und "neues-pw-123" anmelden
    Und kann ich mich mit "user@example.org" und "geheimes-pw-1234" nicht anmelden
    Und ist die zweite Sitzung beendet
    Und bleibt meine Sitzung aktiv

  Szenario: Szenario 8 – Zu kurzes neues Passwort
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "kurz" ändere
    Dann wird nicht gespeichert und ich sehe die Meldung "Passwort: mindestens 12 Zeichen"

  Szenario: Szenario 8 – Zu häufiges neues Passwort
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "passwort12345" ändere
    Dann wird nicht gespeichert und ich sehe die Meldung "Dieses Passwort ist zu häufig"
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "123456789012" ändere
    Dann wird nicht gespeichert und ich sehe die Meldung "Dieses Passwort ist zu häufig"

  Szenario: Szenario 8 – Ein Passwort mit genau 12 Zeichen ist gültig
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "neues-pw-123" ändere
    Dann wird gespeichert

  Szenario: Szenario 8 – Wiederholung stimmt nicht überein
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "neues-pw-123" mit der Wiederholung "anderes-pw-1" ändere
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Passwörter stimmen nicht überein"

  Szenario: Szenario 8 – Neues Passwort gleich dem aktuellen
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "geheimes-pw-1234" ändere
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

  Szenario: Szenario 6 – Falsche Passwörter bei der Bestätigung zählen als Fehlversuche
    Wenn ich mein Passwort von "falsches-pw-1234" auf "neues-pw-123" ändere
    Und ich mein Passwort von "falsches-pw-1234" auf "neues-pw-123" ändere
    Dann wird nicht gespeichert und ich sehe die Meldung "Das aktuelle Passwort ist falsch"
    Wenn ich mein Passwort von "falsches-pw-1234" auf "neues-pw-123" ändere
    Dann wird die Anfrage abgewiesen
    Und sehe ich eine Meldung, die "gesperrt" enthält
    Wenn ich einen Passkey hinzufüge
    Dann wird die Anfrage abgewiesen
    Und sehe ich eine Meldung, die "gesperrt" enthält
    Und enthält meine Passkey-Liste 0 Einträge

  Szenario: Szenario 12 – Passkey hinzufügen und entfernen braucht das aktuelle Passwort
    Wenn ich einen Passkey mit dem Passwort "falsches-pw-1234" hinzufüge
    Dann wird nicht gespeichert und ich sehe die Meldung "Das aktuelle Passwort ist falsch"
    Und enthält meine Passkey-Liste 0 Einträge
    Wenn ich einen Passkey hinzufüge
    Dann wird gespeichert
    Wenn ich den Passkey mit dem Passwort "falsches-pw-1234" entferne
    Dann wird nicht gespeichert und ich sehe die Meldung "Das aktuelle Passwort ist falsch"
    Und enthält meine Passkey-Liste 1 Eintrag
    Wenn ich den Passkey entferne
    Dann wird gespeichert
    Und enthält meine Passkey-Liste 0 Einträge

  Szenario: Szenario 12 – Ohne Passwort bestätigt eine frische Anmeldung mit Passkey die Passkey-Änderung
    Angenommen ich bin als "Paula Passkey" ohne Passwort mit Passkey angemeldet
    Wenn ich einen Passkey hinzufüge
    Dann wird gespeichert

  Szenario: Szenario 12 – Eine ältere Anmeldung mit Passkey genügt für die Passkey-Änderung nicht
    Angenommen ich bin als "Paula Passkey" ohne Passwort mit Passkey angemeldet vor 6 Minuten
    Wenn ich einen Passkey hinzufüge
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte melde dich erneut mit Passkey oder Microsoft an, um diese Änderung zu bestätigen"

  Szenario: Szenario 13 – Chilis-Konto ändert keine Zugangsdaten
    Angenommen mein Konto ist mit einem Chilis-Konto verknüpft
    Wenn ich mein Profil öffne
    Dann wird gespeichert
    Wenn ich meine E-Mail-Adresse auf "neu@example.org" ändere und mit dem Passwort "geheimes-pw-1234" bestätige
    Dann wird die Anfrage abgewiesen
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "neues-pw-123" ändere
    Dann wird die Anfrage abgewiesen
    Wenn ich einen Passkey hinzufüge
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 15 – Ohne Anmeldung gibt es kein Profil
    Angenommen ich bin nicht angemeldet
    Wenn ich mein Profil öffne
    Dann wird die Anfrage abgewiesen
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "neues-pw-123" ändere
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 17 – Eigene Personalien bearbeiten, auch ohne Rolle
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | phone       | 079 123 45 67 |
      | address     | Bahnhofstrasse 12 |
      | zip         | 3011          |
      | city        | Bern          |
    Dann wird gespeichert
    Und zeigt das Profil bei den Personalien das Feld "phone" als "079 123 45 67"
    Und zeigt das Profil bei den Personalien das Feld "city" als "Bern"
    Und hat der Personen-Datensatz von "Anna Muster" bei "address" den Wert "Bahnhofstrasse 12"
    Und hat der Personen-Datensatz von "Anna Muster" bei "zip" den Wert "3011"

  Szenario: Szenario 17 – Vor- und Nachname ändern
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | firstName | Annemarie  |
      | lastName  | Meier      |
    Dann wird gespeichert
    Und zeigt das Profil bei den Personalien das Feld "firstName" als "Annemarie"
    Und zeigt das Profil als Name "Annemarie Meier"
    Und kann sich "Annemarie Meier" mit "anna.muster@example.org" und "geheimes-pw-1234" anmelden

  Szenario: Szenario 17 – Dieselbe Validierung wie im Personenformular
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | address | Bahnhofstrasse 12 |
    Dann wird nicht gespeichert
    Und wird das Feld "address" markiert
    Wenn ich meine Personalien wie folgt ändere:
      | firstName | A |
    Dann wird nicht gespeichert
    Und wird das Feld "firstName" markiert

  Szenario: Szenario 17 – Nicht änderbar sind Personennummer und Notiz
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | phone        | 079 123 45 67  |
      | personNumber | 4711           |
      | note         | Ich bestimme   |
    Dann wird gespeichert
    Und hat der Personen-Datensatz von "Anna Muster" bei "personNumber" den Wert ""
    Und hat der Personen-Datensatz von "Anna Muster" bei "note" den Wert ""

  Szenario: Szenario 17 – Die Telefonnummer ist ein Pflichtfeld
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | phone | |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte Telefonnummer erfassen"
    Und wird das Feld "phone" markiert

  Szenario: Szenario 17 – Vorname, Nachname und Geburtsdatum sind Pflichtfelder
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | firstName | |
      | lastName  | |
      | birthDate | |
    Dann wird nicht gespeichert
    Und wird das Feld "firstName" markiert
    Und wird das Feld "lastName" markiert
    Und wird das Feld "birthDate" markiert

  Szenario: Szenario 17 – Fehlende Pflichtangaben müssen auch bei einem direkten API-Zugriff ergänzt werden
    Angenommen ich bin als "Anna Muster" ohne Rolle und mit unvollständigem Profil angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | city | Bern |
    Dann wird nicht gespeichert
    Und wird das Feld "birthDate" markiert
    Und wird das Feld "phone" markiert
    Wenn ich meine Personalien wie folgt ändere:
      | birthDate | 1990-01-31    |
      | phone     | 079 123 45 67 |
    Dann wird gespeichert

  Szenario: Szenario 17 – Das Geburtsdatum kann selbst geändert werden
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | birthDate | 1990-01-31 |
    Dann wird gespeichert
    Und zeigt das Profil bei den Personalien das Feld "birthDate" als "1990-01-31"
    Und hat der Personen-Datensatz von "Anna Muster" bei "birthDate" den Wert "1990-01-31"

  Szenario: Szenario 17 – Ein ungültiges Geburtsdatum wird am Feld gemeldet
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | birthDate | 31.02.1990 |
    Dann wird nicht gespeichert
    Und wird das Feld "birthDate" markiert

  Szenario: Szenario 17 – Ohne Anmeldung können keine Personalien geändert werden
    Angenommen ich bin nicht angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | phone | 079 123 45 67 |
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 20 – Kontakt-E-Mail für Gruppen-Mails hinterlegen
    Angenommen ich bin als "Anna Muster" mit der E-Mail-Adresse "anna@example.org" ohne Rolle angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | contactEmail | anna.privat@example.org |
    Dann wird gespeichert
    Und zeigt das Profil bei den Personalien das Feld "contactEmail" als "anna.privat@example.org"
    Und zeigt das Profil als E-Mail-Adresse "anna@example.org"
    Und hat der Personen-Datensatz von "Anna Muster" bei "contactEmail" den Wert "anna.privat@example.org"
    Und kann sich "Anna Muster" mit "anna@example.org" und "geheimes-pw-1234" anmelden

  Szenario: Szenario 20 – Die Kontakt-E-Mail zählt nicht für die Anmeldung und darf leer bleiben
    Angenommen ich bin als "Anna Muster" mit der E-Mail-Adresse "anna@example.org" ohne Rolle angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | contactEmail | anna.privat@example.org |
    Dann wird gespeichert
    Und kann sich "Anna Muster" mit "anna.privat@example.org" und "geheimes-pw-1234" nicht anmelden
    Wenn ich meine Personalien wie folgt ändere:
      | contactEmail |  |
    Dann wird gespeichert
    Und zeigt das Profil bei den Personalien das Feld "contactEmail" als ""

  Szenario: Szenario 20 – Ungültige Kontakt-E-Mail
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich meine Personalien wie folgt ändere:
      | contactEmail | keine-adresse |
    Dann wird nicht gespeichert
    Und wird das Feld "contactEmail" markiert

  Szenario: Szenario 21 – Passwort ohne bisheriges Passwort nach frischer Anmeldung mit Passkey
    Angenommen ich bin als "Paula Passkey" ohne Passwort mit Passkey angemeldet
    Wenn ich ohne bisheriges Passwort das Passwort "neues-pw-1234" setze
    Dann wird gespeichert
    Und kann sich "Paula Passkey" mit "paula.passkey@example.org" und "neues-pw-1234" anmelden

  Szenario: Szenario 21 – Das neue Passwort folgt denselben Regeln
    Angenommen ich bin als "Paula Passkey" ohne Passwort mit Passkey angemeldet
    Wenn ich ohne bisheriges Passwort das Passwort "kurz" setze
    Dann wird nicht gespeichert und ich sehe die Meldung "Passwort: mindestens 12 Zeichen"
    Wenn ich ohne bisheriges Passwort das Passwort "passwort12345" setze
    Dann wird nicht gespeichert und ich sehe die Meldung "Dieses Passwort ist zu häufig"

  Szenario: Szenario 21 – Nach mehr als 5 Minuten braucht es eine erneute Anmeldung
    Angenommen ich bin als "Paula Passkey" ohne Passwort mit Passkey angemeldet vor 6 Minuten
    Wenn ich ohne bisheriges Passwort das Passwort "neues-pw-1234" setze
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte melde dich erneut mit Passkey oder Microsoft an, um diese Änderung zu bestätigen"

  Szenario: Szenario 22 – Weitere Angaben sind nur lesend sichtbar, AHV-Nummer nur verdeckt, Notiz nicht
    Angenommen die Person ist erfasst:
      | personType   | NATURAL            |
      | teamMember   | true               |
      | firstName    | Lea                |
      | lastName     | Meier              |
      | birthDate    | vor 30 Jahren      |
      | email        | lea@meier.ch       |
      | personNumber | 4711               |
      | jsNumber     | 1234567            |
      | ahvNumber    | 756.1234.5678.97   |
      | note         | Interne Notiz      |
    Und ich bin als "Lea Meier" ohne Rolle angemeldet
    Wenn ich mein Profil öffne
    Dann zeigt das Profil bei den weiteren Angaben das Feld "personNumber" als "4711"
    Und zeigt das Profil bei den weiteren Angaben das Feld "jsNumber" als "1234567"
    Und enthält das Profil den Wert "756.1234.5678.97" nicht
    Und zeigt das Profil das Feld "note" nicht
    Wenn ich meine Personalien wie folgt ändere:
      | jsNumber | 7654321 |
    Dann wird gespeichert
    Und zeigt das Profil bei den weiteren Angaben das Feld "jsNumber" als "1234567"

  Szenario: Szenario 18 – Namensänderung mit Konflikt bei gemeinsamer E-Mail-Adresse
    Angenommen ich bin als "Anna Muster" mit der E-Mail-Adresse "familie@muster.ch" ohne Rolle angemeldet
    Und die Personen teilen sich die E-Mail-Adresse "familie@muster.ch" und haben ein Konto:
      | firstName | lastName | password   |
      | Lea       | Muster   | tochter-pw-123 |
    Wenn ich meine Personalien wie folgt ändere:
      | firstName | Lea    |
      | lastName  | Muster |
    Dann wird nicht gespeichert und ich sehe die Meldung "Diese Kombination aus E-Mail-Adresse und Name hat bereits ein Konto"
    Und hat der Personen-Datensatz von "Anna Muster" bei "firstName" den Wert "Anna"
    Wenn ich mein Profil öffne
    Dann zeigt das Profil als Name "Anna Muster"

  Szenario: Szenario 18 – Nach der Namensänderung meldet man sich mit dem neuen Namen an
    Angenommen ich bin als "Anna Muster" mit der E-Mail-Adresse "familie@muster.ch" ohne Rolle angemeldet
    Und die Personen teilen sich die E-Mail-Adresse "familie@muster.ch" und haben ein Konto:
      | firstName | lastName | password   |
      | Lea       | Muster   | tochter-pw-123 |
    Wenn ich meine Personalien wie folgt ändere:
      | lastName | Meier |
    Dann wird gespeichert
    Und kann sich "Anna Meier" mit "familie@muster.ch" und "geheimes-pw-1234" anmelden
    Und kann sich "Anna Muster" mit "familie@muster.ch" und "geheimes-pw-1234" nicht anmelden

  Szenario: Szenario 19 – Gruppenzuordnungen sind nur lesend sichtbar
    Angenommen die aktuelle Saison "Aktuell" ist erfasst
    Und die vergangene Saison "Vorjahr" ist erfasst
    Und die Gruppe "U18" der Art TEAM ist erfasst
    Und die Gruppe "U12" der Art TEAM ist erfasst
    Und die Person ist erfasst:
      | personType | NATURAL         |
      | teamMember | true            |
      | firstName  | Lea             |
      | lastName   | Meier           |
      | birthDate  | vor 30 Jahren   |
      | email      | lea@meier.ch    |
    Und "Lea Meier" ist in der Saison "Aktuell" der Gruppe "U18" zugeordnet als COACH
    Und "Lea Meier" ist in der Saison "Vorjahr" der Gruppe "U12" zugeordnet als PLAYER
    Und ich bin als "Lea Meier" ohne Rolle angemeldet
    Wenn ich meine Gruppenzuordnungen abrufe
    Dann zeigen meine Gruppenzuordnungen:
      | groupName | role  |
      | U18       | COACH |
    Wenn ich versuche, eine Gruppenzuordnung zu ändern
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 19 – Ohne Anmeldung gibt es keine Gruppenzuordnungen
    Angenommen ich bin nicht angemeldet
    Wenn ich meine Gruppenzuordnungen abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 16 – Passwortänderung wird an die Adresse gemeldet
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "neues-pw-1234" ändere
    Dann wird gespeichert
    Und liegt eine Mail «Passwort geändert» an "user@example.org" in der Warteschlange

  Szenario: Szenario 16 – Adressänderung geht an die bisherige Adresse
    Wenn ich meine E-Mail-Adresse auf "neu@example.org" ändere und mit dem Passwort "geheimes-pw-1234" bestätige
    Dann wird gespeichert
    Und liegen 1 Mail an "user@example.org" mit dem Betreff «Clubhüsli: E-Mail-Adresse geändert» und dem Text «n***@example.org» in der Warteschlange
    Und liegen 0 Mails an "neu@example.org" mit dem Betreff «Clubhüsli: E-Mail-Adresse geändert» und dem Text «Hallo» in der Warteschlange

  Szenario: Szenario 23 – Erziehungsberechtigte erfahren von Änderungen einer Minderjährigen
    Angenommen die minderjährige Person "Lia Muster" hat die erziehungsberechtigten Personen "Peter Muster und Petra Muster"
    Und ich bin als "Lia Muster" ohne Rolle und mit unvollständigem Profil angemeldet
    Wenn ich meine Personalien mit dem Passwort "geheimes-pw-1234" wie folgt ändere:
      | phone | 079 123 45 67 |
    Dann wird gespeichert
    Und liegen 1 Mail an "peter.muster@example.org" mit dem Betreff «Clubhüsli: Änderung am Profil von Lia Muster» und dem Text «Telefon» in der Warteschlange
    Und liegen 1 Mail an "petra.muster@example.org" mit dem Betreff «Clubhüsli: Änderung am Profil von Lia Muster» und dem Text «Telefon» in der Warteschlange
    Und liegen 0 Mails an "peter.muster@example.org" mit dem Betreff «Clubhüsli: Änderung am Profil» und dem Text «079» in der Warteschlange

  Szenario: Szenario 23 – Auch Passwort und Passkeys einer Minderjährigen werden gemeldet
    Angenommen die minderjährige Person "Lia Muster" hat die erziehungsberechtigten Personen "Peter Muster"
    Und ich bin als "Lia Muster" ohne Rolle angemeldet
    Wenn ich mein Passwort von "geheimes-pw-1234" auf "neues-pw-1234" ändere
    Dann liegen 1 Mail an "peter.muster@example.org" mit dem Betreff «Clubhüsli: Änderung am Profil von Lia Muster» und dem Text «Passwort» in der Warteschlange

  Szenario: Szenario 23 – Bei Volljährigen wird niemand informiert
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich meine Personalien mit dem Passwort "geheimes-pw-1234" wie folgt ändere:
      | phone | 079 123 45 67 |
    Dann wird gespeichert
    Und liegt keine Mail mit dem Betreff «Clubhüsli: Änderung am Profil von» in der Warteschlange

  Szenario: Szenario 23 – Eine unveränderte Angabe löst keine Mail aus
    Angenommen die minderjährige Person "Lia Muster" hat die erziehungsberechtigten Personen "Peter Muster"
    Und ich bin als "Lia Muster" ohne Rolle angemeldet
    Wenn ich meine Personalien mit dem Passwort "geheimes-pw-1234" wie folgt ändere:
      | firstName | Lia |
    Dann wird gespeichert
    Und liegt keine Mail mit dem Betreff «Clubhüsli: Änderung am Profil von» in der Warteschlange
