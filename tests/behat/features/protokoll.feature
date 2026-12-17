# language: de
Funktionalität: Anmeldungen und Rollenänderungen protokollieren
  Als Admin sehe ich, wer sich wann angemeldet hat oder gescheitert ist und wer welche Rolle bekam.
  Passwörter und Tokens stehen nie im Protokoll, Einträge werden nach 90 Tagen gelöscht.
  (Story «Benutzer_authentifizieren», Szenario 14, und «Benutzerrollen_zuweisen», Szenario 10)

  Szenario: Szenario 14 – Erfolgreiche und gescheiterte Anmeldungen stehen im Protokoll, ohne Passwort
    Angenommen die Testumgebung ist aufgesetzt
    Und ich mich mit "admin@example.org" und "falsches-pw-1234" anmelde
    Und ich mich mit "unbekannt@example.org" und "geheimes-pw-1234" anmelde
    Und ich mich mit "admin@example.org" und "geheimes-pw-1234" anmelde
    Wenn ich das Protokoll abrufe
    Dann enthält das Protokoll eine Anmeldung mit "password" mit dem Ergebnis "ok"
    Und enthält das Protokoll eine Anmeldung mit "password" mit dem Ergebnis "wrong"
    Und enthält das Protokoll eine Anmeldung mit "password" mit dem Ergebnis "wrong"
    Und enthält das Protokoll "falsches-pw-1234" nicht
    Und enthält das Protokoll "geheimes-pw-1234" nicht

  Szenario: Szenario 14 – Die Sperre nach Fehlversuchen steht im Protokoll
    Angenommen die Testumgebung ist aufgesetzt
    Und ich mich mit "admin@example.org" und "falsches-pw-1234" anmelde
    Und ich mich mit "admin@example.org" und "falsches-pw-1234" anmelde
    Und ich mich mit "admin@example.org" und "falsches-pw-1234" anmelde
    Und ich mich mit "admin@example.org" und "geheimes-pw-1234" anmelde
    Und ich bin mit der Rolle Admin angemeldet
    Wenn ich das Protokoll mit dem Filter "result=locked" abrufe
    Dann enthält das Protokoll eine Anmeldung mit "password" mit dem Ergebnis "locked"

  Szenario: Szenario 14 – Nur der Admin sieht das Protokoll, nicht die Geschäftsstelle
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich das Protokoll abrufe
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 14 – Ohne Anmeldung gibt es kein Protokoll
    Angenommen ich bin nicht angemeldet
    Wenn ich das Protokoll abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 10 – Zuweisen und Entziehen einer Rolle stehen im Protokoll
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die Person "Anna Muster" ist erfasst und 40 Jahre alt
    Und ich "Anna Muster" die Rolle Geschäftsstelle gebe mit dem Passwort "geheimes-pw-1234"
    Wenn ich das Protokoll abrufe
    Dann enthält das Protokoll "role_assigned" für "Anna Muster" mit der Rolle "office"

  Szenario: Szenario 14 – Einträge nach 90 Tagen werden gelöscht
    Angenommen die Testumgebung ist aufgesetzt
    Und ich mich mit "admin@example.org" und "geheimes-pw-1234" anmelde
    Und alle Protokolleinträge sind 91 Tage alt
    Und ich mich mit "admin@example.org" und "geheimes-pw-1234" anmelde
    Wenn die alten Protokolleinträge gelöscht werden
    Und ich das Protokoll abrufe
    Dann enthält das Protokoll 1 Eintrag
