# language: de
Funktionalität: Helfer selbst registrieren
  Als Helfer ohne Mitgliedschaft im Verein möchte ich mich selbst mit Name, Mobilnummer und E-Mail-Adresse registrieren,
  damit ich Helfereinsätze übernehmen kann, ohne dass die Geschäftsstelle mich zuerst erfassen und einladen muss.

  Grundlage:
    Angenommen die Testumgebung ist aufgesetzt
    Und ich bin mit der Rolle Admin angemeldet

  Szenario: Szenario 1 – Registrierung schickt nur einen Bestätigungslink
    Wenn ich mich als Helfer "Heidi Helfer" mit der E-Mail-Adresse "heidi@helfer.ch" und der Mobilnummer "079 123 45 67" registriere
    Dann wird gespeichert
    Und liegen 1 Mail an "heidi@helfer.ch" in der Warteschlange
    Und enthält die letzte Mail an "heidi@helfer.ch" Bestätigungslink
    Und gibt es 0 Personen namens "Heidi Helfer"

  Szenario: Szenario 2 – Bestätigen legt Person und Konto an und meldet an
    Angenommen ich mich als Helfer "Heidi Helfer" mit der E-Mail-Adresse "heidi@helfer.ch" und der Mobilnummer "079 123 45 67" registriere
    Und enthält die letzte Mail an "heidi@helfer.ch" Bestätigungslink
    Wenn ich den Bestätigungslink öffne und das Passwort "geheimes-passwort-1" festlege
    Dann wird gespeichert
    Und gibt es 1 Person namens "Heidi Helfer"
    Und bin ich angemeldet und habe nur den Basiszugang
    Und kann sich "Heidi Helfer" mit "heidi@helfer.ch" und "geheimes-passwort-1" anmelden, ohne dass eine Rolle zugewiesen ist
    Und zeigt die Personenliste "Heidi Helfer" als selbst registriert

  Szenario: Szenario 3 – Der Bestätigungslink gilt nur einmal
    Angenommen ich mich als Helfer "Heidi Helfer" mit der E-Mail-Adresse "heidi@helfer.ch" und der Mobilnummer "079 123 45 67" registriere
    Und enthält die letzte Mail an "heidi@helfer.ch" Bestätigungslink
    Und ich den Bestätigungslink öffne und das Passwort "geheimes-passwort-1" festlege
    Wenn ich den Bestätigungslink nochmals öffne
    Dann wird die Anfrage abgewiesen
    Und gibt es 1 Person namens "Heidi Helfer"

  Szenario: Szenario 4 – Pflichtangaben
    Wenn ich mich als Helfer registriere, aber das Feld "firstName" leer lasse
    Dann steht beim Feld "firstName" eine Fehlermeldung
    Wenn ich mich als Helfer registriere, aber das Feld "phone" leer lasse
    Dann steht beim Feld "phone" eine Fehlermeldung
    Wenn ich mich als Helfer registriere, aber das Feld "email" leer lasse
    Dann steht beim Feld "email" eine Fehlermeldung
    Wenn ich mich als Helfer registriere, aber das Feld "consent" leer lasse
    Dann steht beim Feld "consent" eine Fehlermeldung
    Und liegen 0 Mails an "heidi@helfer.ch" in der Warteschlange

  Szenario: Szenario 5 – Bekannte Adresse mit demselben Namen bekommt nur einen Hinweis
    Angenommen es gibt "Anna Muster" mit der E-Mail-Adresse "anna@muster.ch"
    Wenn ich mich als Helfer "Anna Muster" mit der E-Mail-Adresse "anna@muster.ch" und der Mobilnummer "079 123 45 67" registriere
    Dann wird gespeichert
    Und ist die Antwort dieselbe wie bei einer unbekannten Adresse
    Und liegen 1 Mail an "anna@muster.ch" in der Warteschlange
    Und enthält die letzte Mail an "anna@muster.ch" keinen Bestätigungslink
    Und gibt es 1 Person namens "Anna Muster"

  Szenario: Szenario 5a – Bekannte Adresse mit unbekanntem Namen ist eine neue Person
    Angenommen es gibt "Anna Muster" mit der E-Mail-Adresse "familie@muster.ch"
    Wenn ich mich als Helfer "Peter Muster" mit der E-Mail-Adresse "familie@muster.ch" und der Mobilnummer "079 123 45 67" registriere
    Und enthält die letzte Mail an "familie@muster.ch" Bestätigungslink
    Und ich den Bestätigungslink öffne und das Passwort "geheimes-passwort-1" festlege
    Dann wird gespeichert
    Und gibt es 1 Person namens "Peter Muster"
    Und gibt es 1 Person namens "Anna Muster"

  Szenario: Szenario 5b – Erfasste Person ohne Konto bekommt einen Hinweis statt einer zweiten Person
    Angenommen es gibt "Hans Helfer" mit der E-Mail-Adresse "hans@helfer.ch" und noch ohne aktiviertes Konto
    Wenn ich mich als Helfer "Hans Helfer" mit der E-Mail-Adresse "hans@helfer.ch" und der Mobilnummer "079 123 45 67" registriere
    Dann wird gespeichert
    Und ist die Antwort dieselbe wie bei einer unbekannten Adresse
    Und enthält die letzte Mail an "hans@helfer.ch" keinen Bestätigungslink
    Und gibt es 1 Person namens "Hans Helfer"
