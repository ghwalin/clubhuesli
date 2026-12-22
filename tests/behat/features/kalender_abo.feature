# language: de
Funktionalität: Kalender-Abo
  Als Spielerin, Coach oder Helferin möchte ich meine Trainings, Matches und Helfereinsätze als Abo in meinem
  Kalender sehen und mich über einen Link im Termin in der App an- oder abmelden.
  (Story «Kalender_Abo»; keine Kalendereinladungen)

  Grundlage:
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "U12" der Art TEAM ist erfasst
    Und die Gruppe "U18" der Art TEAM ist erfasst
    Und "Paula Spieler" ist Spielerin im Team "U12"
    Und "Pia Spieler" ist Spielerin im Team "U12"

  # === Szenario 1: Link erzeugen ===========================================

  Szenario: Szenario 1 – Den Link erzeuge ich selbst, danach wird er nicht mehr angezeigt
    Angenommen ich bin als "Paula Spieler" ohne Rolle angemeldet
    Wenn ich den Status des Kalender-Links abrufe
    Dann zeigt der Kalender-Status keinen Link
    Wenn ich einen Kalender-Link erzeuge
    Dann wird gespeichert
    Und nennt die Antwort die Adresse des Kalender-Links
    Wenn ich den Status des Kalender-Links abrufe
    Dann zeigt der Kalender-Status einen vorhandenen Link ohne Adresse

  # === Szenario 2, 3, 4: Termine, Status im Titel, Link zur App ==============

  Szenario: Szenario 2, 3 und 4 – Trainings und Matches mit Status im Titel und Link zur App
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und im Team "U12" gibt es ein Match "Cup-Spiel" in 10 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" anmelde
    Und ich einen Kalender-Link erzeuge
    Wenn ich den Kalender abrufe
    Dann enthält der Kalender 2 Termine
    Und enthält der Kalender "SUMMARY:Techniktraining U12 (zugesagt)"
    Und enthält der Kalender "(offen)"
    Und enthält der Kalender "/#/my-events/"
    Und enthält der Kalender "Zu- oder absagen:"
    Und enthält der Kalender "STATUS:CONFIRMED"

  Szenario: Szenario 3 – Eine Abmeldung steht im Titel, der Grund nie im Kalender
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" mit dem Grund "sick" und dem Kommentar "Grippe" abmelde
    Und ich einen Kalender-Link erzeuge
    Wenn ich den Kalender abrufe
    Dann enthält der Kalender "SUMMARY:Techniktraining U12 (abgemeldet)"
    Und enthält der Kalender "krank" nicht
    Und enthält der Kalender "Grippe" nicht

  # === Szenario 6: Link widerrufen ===========================================

  Szenario: Szenario 6 – Ein neuer Link macht den alten ungültig
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich einen Kalender-Link erzeuge
    Und ich einen Kalender-Link erzeuge
    Wenn ich den Kalender abrufe
    Dann enthält der Kalender 1 Termin
    Wenn ich den Kalender mit dem vorherigen Link abrufe
    Dann ist der Kalender-Link unbekannt (404)

  Szenario: Szenario 6 – Ein unbekannter Link liefert nichts
    Wenn ich den Kalender mit einem unbekannten Link abrufe
    Dann ist der Kalender-Link unbekannt (404)

  Szenario: Szenario 6 – Nach dem Widerruf liefert der Link nichts mehr
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich einen Kalender-Link erzeuge
    Wenn ich den Kalender-Link widerrufe
    Und ich den Kalender abrufe
    Dann ist der Kalender-Link unbekannt (404)

  # === Szenario 7: Nur eigene Termine ==========================================

  Szenario: Szenario 7 – Nur Termine der eigenen Teams
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und im Team "U18" gibt es ein Training "Fremdes Training" in 8 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich einen Kalender-Link erzeuge
    Wenn ich den Kalender abrufe
    Dann enthält der Kalender 1 Termin
    Und enthält der Kalender "Fremdes Training" nicht

  # === Szenario 8: Abgesagte Termine ===========================================

  Szenario: Szenario 8 – Ein abgesagter Termin ist als abgesagt markiert
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als Coach des Teams "U12" angemeldet
    Und ich den Termin "Techniktraining" absage
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich einen Kalender-Link erzeuge
    Wenn ich den Kalender abrufe
    Dann enthält der Kalender "STATUS:CANCELLED"
    Und enthält der Kalender "SUMMARY:Abgesagt: Techniktraining U12"

  # === Caching ==================================================================

  Szenario: Der Kalender meldet «unverändert», wenn der Kalender-Client die Version schon kennt
    Angenommen im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Paula Spieler" ohne Rolle angemeldet
    Und ich einen Kalender-Link erzeuge
    Wenn ich den Kalender abrufe
    Und ich den Kalender erneut mit seiner Version abrufe
    Dann ist der Kalender unverändert (304)

  # === Eltern: Termine der Kinder ================================================

  Szenario: Eltern sehen die Termine ihres Kindes mit dessen Status, aber ohne Link zum Antworten
    Angenommen "Lia Spieler" ist minderjährige Spielerin im Team "U12"
    Und die Person "Mona Mutter" ist erfasst und 40 Jahre alt
    Und ich "Mona Mutter" als erziehungsberechtigt mit "Lia Spieler" verknüpfe
    Und im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Lia Spieler" ohne Rolle angemeldet
    Und ich mich für den Termin "Techniktraining" anmelde
    Und ich bin als "Mona Mutter" ohne Rolle angemeldet
    Und ich einen Kalender-Link erzeuge
    Wenn ich den Kalender abrufe
    Dann enthält der Kalender 1 Termin
    Und enthält der Kalender "SUMMARY:Techniktraining U12 – Lia Spieler (zugesagt)"
    Und enthält der Kalender "Lia Spieler meldet sich selbst in der App an oder ab."
    Und enthält der Kalender "Zu- oder absagen" nicht
    Und enthält der Kalender "/#/my-events/" nicht

  Szenario: Eltern sehen nichts von Kindern anderer Eltern
    Angenommen "Lia Spieler" ist minderjährige Spielerin im Team "U12"
    Und die Person "Mona Mutter" ist erfasst und 40 Jahre alt
    Und die Person "Nina Nachbarin" ist erfasst und 40 Jahre alt
    Und ich "Mona Mutter" als erziehungsberechtigt mit "Lia Spieler" verknüpfe
    Und im Team "U12" gibt es ein Training "Techniktraining" in 7 Tagen
    Und ich bin als "Nina Nachbarin" ohne Rolle angemeldet
    Und ich einen Kalender-Link erzeuge
    Wenn ich den Kalender abrufe
    Dann enthält der Kalender 0 Termine
