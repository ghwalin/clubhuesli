# language: de
Funktionalität: Anlassarten definieren
  Als Helferkoordinatorin möchte ich Arten von Anlässen definieren und festlegen, welche Einsätze in welcher Anzahl
  dazugehören, damit beim Erfassen eines Anlasses nur noch die Art gewählt werden muss.

  Grundlage:
    Angenommen ich bin mit der Rolle Helferkoordinatorin angemeldet
    Und die Einsatzart "Spielsekretär" ist erfasst
    Und die Einsatzart "Kuchenbuffet" ist erfasst
    Und die Einsatzart "Garderobendienst" ist erfasst

  Szenario: Szenario 1 – Anlassart erfassen
    Wenn ich die Anlassart "Heimspiel NLB" mit diesen Einsätzen erfasse:
      | Einsatzart    | Anzahl |
      | Spielsekretär | 1      |
      | Kuchenbuffet  | 2      |
    Dann wird gespeichert
    Und enthält die Anlassart "Heimspiel NLB" den Einsatz "Spielsekretär" mit Anzahl 1
    Und enthält die Anlassart "Heimspiel NLB" den Einsatz "Kuchenbuffet" mit Anzahl 2
    Wenn ich die nur aktiven Anlassarten abrufe
    Dann zeigt die Liste der Anlassarten:
      | Bezeichnung   | Einsätze | Status |
      | Heimspiel NLB | 3        | active  |

  Szenario: Der Admin hat dieselben Rechte
    Angenommen ich bin mit der Rolle Admin angemeldet
    Wenn ich die Anlassart "Heimspiel NLB" mit diesen Einsätzen erfasse:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Dann wird gespeichert

  Szenario: Szenario 2 – Bezeichnung ist eindeutig
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Wenn ich die Anlassart "Heimspiel NLB" mit diesen Einsätzen erfasse:
      | Einsatzart    | Anzahl |
      | Spielsekretär | 1      |
    Dann wird nicht gespeichert und ich sehe die Meldung "Eine Anlassart mit dieser Bezeichnung existiert bereits"

  Szenario: Die Bezeichnung ist Pflicht
    Wenn ich die Anlassart "" mit diesen Einsätzen erfasse:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 3 – Anzahl pro Einsatzart
    Wenn ich die Anlassart "Heimturnier" mit diesen Einsätzen erfasse:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 4      |
    Dann wird gespeichert
    Und enthält die Anlassart "Heimturnier" den Einsatz "Kuchenbuffet" mit Anzahl 4

  Szenario: Szenario 4 – Ungültige Anzahl
    Wenn ich die Anlassart "Heimturnier" mit diesen Einsätzen erfasse:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 0      |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Anzahl muss mindestens 1 sein"
    Wenn ich die Anlassart "Heimturnier" mit diesen Einsätzen erfasse:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | -2     |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Anzahl muss mindestens 1 sein"
    Wenn ich die Anlassart "Heimturnier" mit diesen Einsätzen erfasse:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | viele  |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Anzahl muss mindestens 1 sein"
    Und existiert die Anlassart "Heimturnier" nicht

  Szenario: Szenario 5 – Einsatzart nur einmal pro Anlassart
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Wenn ich der Anlassart "Heimspiel NLB" die Einsatzart "Kuchenbuffet" mit Anzahl 1 zuordne
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Einsatzart ist dieser Anlassart bereits zugeordnet; bitte die Anzahl ändern"
    Und enthält die Anlassart "Heimspiel NLB" den Einsatz "Kuchenbuffet" mit Anzahl 2

  Szenario: Szenario 6 – Nur aktive Einsatzarten werden angeboten
    Angenommen die Einsatzart "Festwirtschaft" ist erfasst
    Und ich die Einsatzart "Festwirtschaft" deaktiviere
    Wenn ich die nur aktiven Einsatzarten abrufe
    Dann zeigt die Liste die Einsatzarten "Garderobendienst, Kuchenbuffet, Spielsekretär"
    Wenn ich die Anlassart "Heimspiel NLB" mit diesen Einsätzen erfasse:
      | Einsatzart     | Anzahl |
      | Festwirtschaft | 1      |
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte nur aktive Einsatzarten zuordnen"

  Szenario: Szenario 6 – Eine später deaktivierte Einsatzart bleibt in der Anlassart erhalten
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Und ich die Einsatzart "Kuchenbuffet" deaktiviere
    Wenn ich in der Anlassart "Heimspiel NLB" die Anzahl "Kuchenbuffet" auf 3 setze
    Dann wird gespeichert
    Und enthält die Anlassart "Heimspiel NLB" den Einsatz "Kuchenbuffet" mit Anzahl 3

  Szenario: Eine unbekannte Einsatzart wird abgelehnt
    Wenn ich die Anlassart "Heimspiel NLB" mit diesen Einsätzen erfasse:
      | Einsatzart  | Anzahl |
      | ?unbekannt  | 1      |
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Einsatzart existiert nicht"

  Szenario: Szenario 7 – Einsatz aus einer Anlassart entfernen
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart       | Anzahl |
      | Kuchenbuffet     | 2      |
      | Garderobendienst | 1      |
    Wenn ich in der Anlassart "Heimspiel NLB" den Einsatz "Garderobendienst" entferne
    Dann wird gespeichert
    Und enthält die Anlassart "Heimspiel NLB" den Einsatz "Garderobendienst" nicht
    Und enthält die Anlassart "Heimspiel NLB" den Einsatz "Kuchenbuffet" mit Anzahl 2

  Szenario: Szenario 8 – Anlassart ohne Einsätze
    Wenn ich die Anlassart "Leer" ohne Einsätze erfasse
    Dann wird nicht gespeichert und ich sehe die Meldung "Eine Anlassart braucht mindestens einen Einsatz"
    Und existiert die Anlassart "Leer" nicht

  Szenario: Szenario 8 – Der letzte Einsatz lässt sich nicht entfernen
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Wenn ich in der Anlassart "Heimspiel NLB" den Einsatz "Kuchenbuffet" entferne
    Dann wird nicht gespeichert und ich sehe die Meldung "Eine Anlassart braucht mindestens einen Einsatz"

  Szenario: Szenario 9 – Anzahl ändern
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Wenn ich in der Anlassart "Heimspiel NLB" die Anzahl "Kuchenbuffet" auf 3 setze
    Dann wird gespeichert
    Und enthält die Anlassart "Heimspiel NLB" den Einsatz "Kuchenbuffet" mit Anzahl 3

  Szenario: Bezeichnung ändern, ohne eine vorhandene zu verwenden
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Und die Anlassart "Heimturnier" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 4      |
    Wenn ich die Anlassart "Heimturnier" umbenenne in "Heimspiel NLB"
    Dann wird nicht gespeichert und ich sehe die Meldung "Eine Anlassart mit dieser Bezeichnung existiert bereits"
    Wenn ich die Anlassart "Heimturnier" umbenenne in "Heimturnier 2027"
    Dann wird gespeichert
    Und existiert die Anlassart "Heimturnier 2027"

  Szenario: Szenario 10 – Anlassart deaktivieren
    Angenommen die Anlassart "Heimspiel 1. Liga" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Und die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Wenn ich die Anlassart "Heimspiel 1. Liga" deaktiviere
    Dann wird gespeichert
    Und hat die Anlassart "Heimspiel 1. Liga" den Status "inactive"
    Wenn ich die nur aktiven Anlassarten abrufe
    Dann zeigt die Liste der Anlassarten:
      | Bezeichnung   | Einsätze | Status |
      | Heimspiel NLB | 2        | active  |
    Wenn ich die Anlassart "Heimspiel 1. Liga" aktiviere
    Dann hat die Anlassart "Heimspiel 1. Liga" den Status "active"

  Szenario: Szenario 11 – Unbenutzte Anlassart löschen
    Angenommen die Anlassart "Testart" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 1      |
    Wenn ich die Anlassart "Testart" lösche
    Dann wird gespeichert
    Und existiert die Anlassart "Testart" nicht

  Szenario: Szenario 11 – Verwendete Anlassart lässt sich nur deaktivieren
    Angenommen die Anlassart "Testart" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 1      |
    Und die Anlassart "Testart" wird in einem Anlass verwendet
    Wenn ich die Anlassart "Testart" lösche
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Anlassart ist in Verwendung und kann nur deaktiviert werden"
    Und existiert die Anlassart "Testart"

  Szenario: Eine in einer Anlassart verwendete Einsatzart lässt sich nur deaktivieren
    Angenommen die Anlassart "Testart" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 1      |
    Wenn ich die Einsatzart "Kuchenbuffet" lösche
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Einsatzart ist in Verwendung und kann nur deaktiviert werden"

  Szenario: Szenario 12 – Übersicht der Anlassarten
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart       | Anzahl |
      | Spielsekretär    | 1      |
      | Kuchenbuffet     | 2      |
      | Garderobendienst | 1      |
    Und die Anlassart "Heimturnier" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 4      |
    Und ich die Anlassart "Heimturnier" deaktiviere
    Wenn ich die Anlassarten abrufe
    Dann zeigt die Liste der Anlassarten:
      | Bezeichnung   | Einsätze | Status  |
      | Heimspiel NLB | 4        | active   |
      | Heimturnier   | 4        | inactive |

  Szenario: Szenario 13 – Keine Berechtigung für die Geschäftsstelle
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Und ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich die Anlassarten abrufe
    Dann wird die Anfrage abgewiesen
    Wenn ich die Anlassart "Heimturnier" mit diesen Einsätzen erfasse:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 4      |
    Dann wird die Anfrage abgewiesen
    Wenn ich die Anlassart "Heimspiel NLB" dupliziere
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 13 – Keine Berechtigung für den Coach
    Angenommen ich bin mit der Rolle Coach angemeldet
    Wenn ich die Anlassarten abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 13 – Ohne Anmeldung gibt es keinen Zugriff
    Angenommen ich bin nicht angemeldet
    Wenn ich die Anlassarten abrufe
    Dann wird die Anfrage abgewiesen

  Szenario: Szenario 14 – Anlassart duplizieren
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart    | Anzahl |
      | Spielsekretär | 1      |
      | Kuchenbuffet  | 2      |
    Wenn ich die Anlassart "Heimspiel NLB" dupliziere
    Dann wird gespeichert
    Und heisst die neue Anlassart "Heimspiel NLB (Kopie)"
    Und enthält die Anlassart "Heimspiel NLB (Kopie)" den Einsatz "Spielsekretär" mit Anzahl 1
    Und enthält die Anlassart "Heimspiel NLB (Kopie)" den Einsatz "Kuchenbuffet" mit Anzahl 2

  Szenario: Szenario 14 – Die Bezeichnung der Kopie bleibt eindeutig
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Und ich die Anlassart "Heimspiel NLB" dupliziere
    Wenn ich die Anlassart "Heimspiel NLB" dupliziere
    Dann heisst die neue Anlassart "Heimspiel NLB (Kopie 2)"

  Szenario: Szenario 15 – Die Kopie ist unabhängig vom Original
    Angenommen die Anlassart "Heimspiel NLB" ist erfasst mit diesen Einsätzen:
      | Einsatzart   | Anzahl |
      | Kuchenbuffet | 2      |
    Und ich die Anlassart "Heimspiel NLB" dupliziere
    Und ich die Anlassart "Heimspiel NLB (Kopie)" umbenenne in "Heimturnier"
    Wenn ich in der Anlassart "Heimspiel NLB" die Anzahl "Kuchenbuffet" auf 5 setze
    Dann enthält die Anlassart "Heimturnier" den Einsatz "Kuchenbuffet" mit Anzahl 2
    Und enthält die Anlassart "Heimspiel NLB" den Einsatz "Kuchenbuffet" mit Anzahl 5
