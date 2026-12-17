# language: de
Funktionalität: Datenschutz der selbst registrierten Helfer
  Die Zustimmung wird mit Zeitpunkt und Version gespeichert. Helfer ohne Gruppe, die seit 24 Monaten weder einen Einsatz
  noch eine Anmeldung hatten, werden nach einer Warnung 30 Tage vorher anonymisiert.
  (Story «Helfer_selbst_registrieren», Szenarien 13 und 14)

  Grundlage:
    Angenommen die Testumgebung ist aufgesetzt
    Und ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "Verein" der Art OTHER ist erfasst

  Szenario: Szenario 13 – Die Zustimmung wird mit Version und Zeitpunkt gespeichert
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Dann ist die Zustimmung von "Heidi Helfer" mit der Version "2026-12-17" und dem Zeitpunkt gespeichert

  Szenario: Szenario 14 – Vor Ablauf der Frist passiert nichts
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Und die letzte Aktivität von "Heidi Helfer" liegt 600 Tage zurück
    Wenn die Aufbewahrung der Helferdaten geprüft wird
    Dann liegt keine Mail "Clubhüsli: Dein Konto läuft ab" an "heidi.helfer@helfer.example" in der Warteschlange
    Und ist die Helferin "Heidi Helfer" nicht anonymisiert

  Szenario: Szenario 14 – 30 Tage vor Ablauf kommt die Warnung, erst danach die Anonymisierung
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Und die letzte Aktivität von "Heidi Helfer" liegt 710 Tage zurück
    Wenn die Aufbewahrung der Helferdaten geprüft wird
    Dann liegt die Mail "Clubhüsli: Dein Konto läuft ab" an "heidi.helfer@helfer.example" in der Warteschlange
    Und ist die Helferin "Heidi Helfer" nicht anonymisiert
    Wenn die Aufbewahrung der Helferdaten geprüft wird
    Dann ist die Helferin "Heidi Helfer" nicht anonymisiert
    Angenommen die letzte Aktivität von "Heidi Helfer" liegt 31 Tage zurück
    Wenn die Aufbewahrung der Helferdaten geprüft wird
    Dann sind die Daten der Helferin "Heidi Helfer" anonymisiert

  Szenario: Szenario 14 – Eine Anmeldung nach der Warnung verlängert die Frist
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Und die letzte Aktivität von "Heidi Helfer" liegt 710 Tage zurück
    Und die Aufbewahrung der Helferdaten geprüft wird
    Und kann sich "Heidi Helfer" mit "heidi.helfer@helfer.example" und "geheimes-passwort-1" anmelden, ohne dass eine Rolle zugewiesen ist
    Und die letzte Aktivität von "Heidi Helfer" liegt 40 Tage zurück
    Wenn die Aufbewahrung der Helferdaten geprüft wird
    Dann ist die Helferin "Heidi Helfer" nicht anonymisiert

  Szenario: Szenario 14 – Mitglieder einer Gruppe sind nie betroffen
    Angenommen ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Und ich bin mit der Rolle Admin angemeldet
    Und "Heidi Helfer" ist in der Saison "Aktuell" der Gruppe "Verein" zugeordnet
    Und die letzte Aktivität von "Heidi Helfer" liegt 900 Tage zurück
    Wenn die Aufbewahrung der Helferdaten geprüft wird
    Dann liegt keine Mail "Clubhüsli: Dein Konto läuft ab" an "heidi.helfer@helfer.example" in der Warteschlange
    Und ist die Helferin "Heidi Helfer" nicht anonymisiert

  Szenario: Szenario 14 – Wer einen offenen Einsatz hat, ist nie betroffen
    Angenommen die Einsatzart ist erfasst:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | 0            |
      | durationHours      | 2            |
    Und die Anlassart "Heimspiel" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 1      |
    Und der Anlass ist erfasst:
      | label     | Heimspiel Chilis |
      | eventType | Heimspiel        |
      | date      | in 20 Tagen      |
      | startTime | 18:00            |
      | endTime   | 22:00            |
    Und ich habe mich als Helfer "Heidi Helfer" selbst registriert und bin angemeldet
    Und ich mich für den Einsatz "Kuchenbuffet" im Anlass "Heimspiel Chilis" anmelde
    Und die letzte Aktivität von "Heidi Helfer" liegt 900 Tage zurück
    Wenn die Aufbewahrung der Helferdaten geprüft wird
    Dann liegt keine Mail "Clubhüsli: Dein Konto läuft ab" an "heidi.helfer@helfer.example" in der Warteschlange
    Und ist die Helferin "Heidi Helfer" nicht anonymisiert
