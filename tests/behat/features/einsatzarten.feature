# language: de
Funktionalität: Einsatzarten definieren
  Als Helferkoordinatorin möchte ich die Arten von Helfereinsätzen mit Zeiten und Voraussetzungen als Vorlage
  erfassen, damit ich sie beim Planen eines Anlasses nur noch auswählen muss.

  Grundlage:
    Angenommen ich bin mit der Rolle Helferkoordinatorin angemeldet

  Szenario: Szenario 1 – Einsatzart erfassen
    Wenn ich die Einsatzart erfasse:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | -60          |
      | durationHours      | 3.5          |
    Dann wird gespeichert
    Und hat die Einsatzart "Kuchenbuffet" den Startoffset "-60"
    Und hat die Einsatzart "Kuchenbuffet" die Dauer "3.5"
    Und hat die Einsatzart "Kuchenbuffet" den Status "active"
    Wenn ich die Einsatzarten abrufe
    Dann zeigt die Liste die Einsatzarten "Kuchenbuffet"

  Szenario: Der Admin hat dieselben Rechte
    Angenommen ich bin mit der Rolle Admin angemeldet
    Wenn ich die Einsatzart erfasse:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | -60          |
      | durationHours      | 3.5          |
    Dann wird gespeichert

  Szenario: Szenario 2 – Pflichtfelder fehlen
    Wenn ich die Einsatzart erfasse:
      | description | Verkauf von Kuchen |
    Dann wird die Anfrage abgewiesen
    Und werden die Felder "label, startOffsetMinutes, durationHours" markiert
    Und existiert die Einsatzart "Kuchenbuffet" nicht

  Szenario: Szenario 3 – Bezeichnung ist eindeutig
    Angenommen die Einsatzart "Spielsekretär" ist erfasst
    Wenn ich die Einsatzart erfasse:
      | label              | Spielsekretär |
      | startOffsetMinutes | 0             |
      | durationHours      | 2             |
    Dann wird nicht gespeichert und ich sehe die Meldung "Eine Einsatzart mit dieser Bezeichnung existiert bereits"

  Szenario: Szenario 4 – Startoffset vor dem Schichtbeginn
    Wenn ich die Einsatzart erfasse:
      | label              | Aufbau |
      | startOffsetMinutes | -90    |
      | durationHours      | 1.5    |
    Dann wird gespeichert
    Und hat die Einsatzart "Aufbau" den Startoffset "-90"

  Szenario: Szenario 5 – Startoffset nach dem Schichtbeginn
    Wenn ich die Einsatzart erfasse:
      | label              | Aufräumen |
      | startOffsetMinutes | 120       |
      | durationHours      | 1         |
    Dann wird gespeichert
    Und hat die Einsatzart "Aufräumen" den Startoffset "120"

  Szenario: Der Startoffset 0 gilt mit dem Schichtbeginn
    Wenn ich die Einsatzart erfasse:
      | label              | Spielsekretär |
      | startOffsetMinutes | 0             |
      | durationHours      | 2             |
    Dann wird gespeichert
    Und hat die Einsatzart "Spielsekretär" den Startoffset "0"

  Szenario: Szenario 6 – Ungültige Dauer
    Wenn ich die Einsatzart erfasse:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | -60          |
      | durationHours      | 0            |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Dauer muss grösser als 0 sein"
    Wenn ich die Einsatzart erfasse:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | -60          |
      | durationHours      | -2           |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Dauer muss grösser als 0 sein"

  Szenario: Die Dauer hat höchstens eine Dezimalstelle
    Wenn ich die Einsatzart erfasse:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | -60          |
      | durationHours      | 3.25         |
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 7 – Mindestalter erfassen
    Wenn ich die Einsatzart erfasse:
      | label              | Spielsekretär |
      | startOffsetMinutes | -30           |
      | durationHours      | 2.5           |
      | minimumAge         | 16            |
    Dann wird gespeichert
    Und hat die Einsatzart "Spielsekretär" das Mindestalter "16"

  Szenario: Das Mindestalter liegt zwischen 6 und 99 Jahren
    Wenn ich die Einsatzart erfasse:
      | label              | Spielsekretär |
      | startOffsetMinutes | -30           |
      | durationHours      | 2.5           |
      | minimumAge         | 5             |
    Dann wird nicht gespeichert und ich sehe die Meldung "Das Mindestalter muss zwischen 6 und 99 Jahren liegen"
    Wenn ich die Einsatzart erfasse:
      | label              | Spielsekretär |
      | startOffsetMinutes | -30           |
      | durationHours      | 2.5           |
      | minimumAge         | 100           |
    Dann wird nicht gespeichert und ich sehe die Meldung "Das Mindestalter muss zwischen 6 und 99 Jahren liegen"

  Szenario: Szenario 8 – Ohne Mindestalter
    Wenn ich die Einsatzart erfasse:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | -60          |
      | durationHours      | 3.5          |
      | minimumAge         |              |
    Dann wird gespeichert
    Und hat die Einsatzart "Kuchenbuffet" das Mindestalter ""

  Szenario: Szenario 9 – Mehrere Gruppen als Voraussetzung erfassen
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die Gruppe "Spielsekretärin" der Art FUNCTIONARY ist erfasst
    Und die Gruppe "Funktionärin" der Art FUNCTIONARY ist erfasst
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Einsatzart erfasse:
      | label              | Spielsekretär                |
      | startOffsetMinutes | -30                          |
      | durationHours      | 2.5                          |
      | groups             | Spielsekretärin, Funktionärin |
    Dann wird gespeichert
    Und verlangt die Einsatzart "Spielsekretär" eine der Gruppen "Spielsekretärin, Funktionärin"

  Szenario: Ohne Gruppe darf jede Person den Einsatz übernehmen
    Wenn ich die Einsatzart erfasse:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | -60          |
      | durationHours      | 3.5          |
    Dann wird gespeichert
    Und verlangt die Einsatzart "Kuchenbuffet" eine der Gruppen ""

  Szenario: Szenario 10 – Nur aktive Gruppen als Voraussetzung
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die Gruppe "Materialwart" der Art FUNCTIONARY ist erfasst
    Und ich die Gruppe "Materialwart" auf inaktiv setze
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Einsatzart erfasse:
      | label              | Material |
      | startOffsetMinutes | 0        |
      | durationHours      | 1        |
      | groups             | Materialwart |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte nur aktive Gruppen als Voraussetzung wählen"

  Szenario: Eine Gruppe, die später inaktiv wird, bleibt in der Voraussetzung erhalten
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die Gruppe "Materialwart" der Art FUNCTIONARY ist erfasst
    Und die Einsatzart ist erfasst:
      | label              | Material     |
      | startOffsetMinutes | 0            |
      | durationHours      | 1            |
      | groups             | Materialwart |
    Und ich die Gruppe "Materialwart" auf inaktiv setze
    Und ich bin mit der Rolle Helferkoordinatorin angemeldet
    Wenn ich die Einsatzart "Material" ändere:
      | durationHours | 2 |
    Dann wird gespeichert
    Und verlangt die Einsatzart "Material" eine der Gruppen "Materialwart"

  Szenario: Eine unbekannte Gruppe wird abgelehnt
    Angenommen die Einsatzart "Material" ist erfasst
    Wenn ich die Einsatzart "Material" ändere:
      | groups | ?unbekannt |
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 12 – Beschreibung als Text und URL erfassen
    Wenn ich die Einsatzart erfasse:
      | label              | Spielsekretär                           |
      | startOffsetMinutes | -30                                     |
      | durationHours      | 2.5                                     |
      | description        | Du führst das Spielprotokoll.           |
      | infoUrl            | https://intranet.example.org/spielsek   |
    Dann wird gespeichert
    Und hat die Einsatzart "Spielsekretär" die Beschreibung "Du führst das Spielprotokoll."
    Und hat die Einsatzart "Spielsekretär" die Info-URL "https://intranet.example.org/spielsek"

  Szenario: Szenario 12a – Beschreibung zu lang
    Wenn ich die Einsatzart mit einer Beschreibung von 501 Zeichen erfasse
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Beschreibung darf höchstens 500 Zeichen lang sein"

  Szenario: Szenario 13 – Ungültige URL
    Wenn ich die Einsatzart erfasse:
      | label              | Spielsekretär |
      | startOffsetMinutes | -30           |
      | durationHours      | 2.5           |
      | infoUrl            | kein-link     |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte eine gültige URL angeben"

  Szenario: Szenario 14 – Einsatzart bearbeiten
    Angenommen die Einsatzart ist erfasst:
      | label              | Kuchenbuffet |
      | startOffsetMinutes | -60          |
      | durationHours      | 3.5          |
    Wenn ich die Einsatzart "Kuchenbuffet" ändere:
      | durationHours | 4 |
    Dann wird gespeichert
    Und hat die Einsatzart "Kuchenbuffet" die Dauer "4"
    Und hat die Einsatzart "Kuchenbuffet" den Startoffset "-60"

  Szenario: Beim Ändern bleibt die Bezeichnung eindeutig
    Angenommen die Einsatzart "Spielsekretär" ist erfasst
    Und die Einsatzart "Kuchenbuffet" ist erfasst
    Wenn ich die Einsatzart "Kuchenbuffet" ändere:
      | label | Spielsekretär |
    Dann wird nicht gespeichert und ich sehe die Meldung "Eine Einsatzart mit dieser Bezeichnung existiert bereits"

  Szenario: Szenario 15 – Einsatzart deaktivieren
    Angenommen die Einsatzart "Festwirtschaft" ist erfasst
    Und die Einsatzart "Festwirtschaft" wird in einer Anlassart verwendet
    Wenn ich die Einsatzart "Festwirtschaft" deaktiviere
    Dann wird gespeichert
    Und hat die Einsatzart "Festwirtschaft" den Status "inactive"
    Wenn ich die nur aktiven Einsatzarten abrufe
    Dann zeigt die Liste die Einsatzarten ""

  Szenario: Eine deaktivierte Einsatzart lässt sich wieder aktivieren
    Angenommen die Einsatzart "Festwirtschaft" ist erfasst
    Und ich die Einsatzart "Festwirtschaft" deaktiviere
    Wenn ich die Einsatzart "Festwirtschaft" aktiviere
    Dann hat die Einsatzart "Festwirtschaft" den Status "active"

  Szenario: Szenario 16 – Unbenutzte Einsatzart löschen
    Angenommen die Einsatzart "Testart" ist erfasst
    Wenn ich die Einsatzart "Testart" lösche
    Dann wird gespeichert
    Und existiert die Einsatzart "Testart" nicht

  Szenario: Szenario 16 – Verwendete Einsatzart lässt sich nur deaktivieren
    Angenommen die Einsatzart "Testart" ist erfasst
    Und die Einsatzart "Testart" wird in einer Anlassart verwendet
    Wenn ich die Einsatzart "Testart" lösche
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Einsatzart ist in Verwendung und kann nur deaktiviert werden"

  Szenario: Szenario 17 – Keine Berechtigung für die Geschäftsstelle
    Angenommen die Einsatzart "Kuchenbuffet" ist erfasst
    Und ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Einsatzarten abrufe
    Dann wird die Anfrage abgewiesen
    Wenn ich die Einsatzart erfasse:
      | label              | Aufbau |
      | startOffsetMinutes | -90    |
      | durationHours      | 1.5    |
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 17 – Keine Berechtigung für den Coach
    Angenommen ich bin mit der Rolle Coach angemeldet
    Wenn ich die Einsatzarten abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 17 – Ohne Anmeldung gibt es keinen Zugriff
    Angenommen ich bin nicht angemeldet
    Wenn ich die Einsatzarten abrufe
    Dann wird die Anfrage abgewiesen
