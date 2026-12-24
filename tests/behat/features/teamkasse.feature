# language: de
Funktionalität: Teamkasse verwalten
  Als Kassenwart eines Teams vergebe ich Strafen, verbuche Zahlungen und Ausgaben; als Mitglied sehe ich mein Konto.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "NLB" der Art TEAM ist erfasst
    Und die Gruppe "Jun D" der Art TEAM ist erfasst
    Und "Anna Muster" ist Spielerin im Team "NLB"
    Und "Lea Meier" ist Spielerin im Team "NLB"
    Und "Lia Muster" ist minderjährige Spielerin im Team "NLB"
    Und die Person "Peter Muster" ist erfasst und 45 Jahre alt
    Und ich "Peter Muster" als erziehungsberechtigt mit "Lia Muster" verknüpfe
    Und ich bin als Coach "Carla Coach" des Teams "NLB" angemeldet
    Und ich "Anna Muster" im Team "NLB" die Rolle Kassenwart gebe
    Und wird gespeichert
    Und ich bin als "Anna Muster" ohne Rolle angemeldet

  Szenario: Szenario 1 – nur der Coach vergibt die Rolle
    Wenn ich "Lea Meier" im Team "NLB" die Rolle Kassenwart gebe
    Dann wird der Zugriff verweigert
    Angenommen ich bin als "Lea Meier" ohne Rolle angemeldet
    Wenn ich im Team "NLB" die Strafe "Zu spät" mit "5" in den Katalog aufnehme
    Dann wird der Zugriff verweigert

  Szenario: Szenario 2 und 3 – Katalog pflegen, bestehende Strafen behalten den Betrag
    Wenn ich im Team "NLB" die Strafe "Zu spät" mit "5" in den Katalog aufnehme
    Dann wird gespeichert
    Wenn ich im Team "NLB" "Lea Meier" mit der Strafe "Zu spät" bestrafe
    Und ich im Team "NLB" bei der Strafe "Zu spät" den Betrag auf "8" setze
    Dann ist in der Teamkasse "NLB" bei "Lea Meier" "5" offen
    Wenn ich im Team "NLB" bei der Strafe "Zu spät" den Status auf "inactive" setze
    Und ich im Team "NLB" "Lea Meier" mit der Strafe "Zu spät" bestrafe
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte eine aktive Strafe aus dem Katalog wählen"
    Angenommen ich bin als "Lea Meier" ohne Rolle angemeldet
    Dann sehe ich nicht in der Teamkasse "NLB" die Strafe im Katalog "Zu spät"

  Szenario: Szenario 4 und 5 – Strafen an mehrere und freie Strafe, mit Mail
    Wenn ich im Team "NLB" die Strafe "Zu spät" mit "5" in den Katalog aufnehme
    Und ich im Team "NLB" "Lea Meier, Lia Muster" mit der Strafe "Zu spät" bestrafe
    Dann wird gespeichert
    Und ist eine Mail an "lea.meier@example.org" zur Strafe in der Warteschlange
    Und ist eine Mail an "lia.muster@example.org" zur Strafe in der Warteschlange
    Und ist eine Mail an "peter.muster@example.org" zur Strafe in der Warteschlange
    Wenn ich im Team "NLB" "Lea Meier" frei mit "2.50" für "Ball vergessen" bestrafe
    Dann ist in der Teamkasse "NLB" bei "Lea Meier" "7.50" offen
    Und ist die Summe offen in der Teamkasse "NLB" "12.50"

  Szenario: Szenario 6 bis 8 – Zahlungen, alles bezahlt, Guthaben
    Wenn ich im Team "NLB" "Lea Meier" frei mit "20" für "Test" bestrafe
    Und ich im Team "NLB" von "Lea Meier" eine Zahlung über "5.50" mit "cash" verbuche
    Dann ist in der Teamkasse "NLB" bei "Lea Meier" "14.50" offen
    Und ist der Kassenstand der Teamkasse "NLB" "5.50"
    Wenn ich im Team "NLB" bei "Lea Meier" alles als bezahlt mit "twint" verbuche
    Dann ist in der Teamkasse "NLB" bei "Lea Meier" "0" offen
    Und ist der Kassenstand der Teamkasse "NLB" "20"
    Wenn ich im Team "NLB" von "Lea Meier" eine Zahlung über "10" mit "cash" verbuche
    Dann ist in der Teamkasse "NLB" bei "Lea Meier" "-10" offen
    Und ist die Summe offen in der Teamkasse "NLB" "0"
    Wenn ich im Team "NLB" bei "Lea Meier" alles als bezahlt mit "cash" verbuche
    Dann wird nicht gespeichert und ich sehe die Meldung "Es ist nichts offen"

  Szenario: Szenario 9 und 10 – Spielerin sieht nur das eigene Konto und die Zahlungsinfos
    Wenn ich im Team "NLB" die Zahlungsinfos "TWINT 079 000 00 00" erfasse
    Und ich im Team "NLB" "Lea Meier" frei mit "3" für "Test" bestrafe
    Angenommen ich bin als "Lea Meier" ohne Rolle angemeldet
    Dann sehe ich in der Teamkasse "NLB" die Konten "Lea Meier"
    Und sehe ich in der Teamkasse "NLB" die Zahlungsinfo "TWINT 079 000 00 00"

  Szenariogrundriss: Szenario 11 – ungültige Beträge
    Wenn ich im Team "NLB" "Lea Meier" frei mit "<betrag>" für "Test" bestrafe
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Betrag muss grösser als 0 sein und höchstens zwei Nachkommastellen haben"

    Beispiele:
      | betrag |
      | 0      |
      | -5     |
      | 1.234  |
      | abc    |

  Szenario: Szenario 11 – freie Strafe ohne Grund
    Wenn ich im Team "NLB" "Lea Meier" frei mit "5" für "" bestrafe
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Grund ist erforderlich"

  Szenario: Szenario 12 – fremde Personen haben keinen Zugriff
    Angenommen ich bin als "Fremde Person" ohne Rolle angemeldet
    Wenn ich die Teamkasse von "NLB" öffne
    Dann wird der Zugriff verweigert

  Szenario: Szenario 13 bis 15 – Ausgaben, auch über den Kassenstand
    Wenn ich im Team "NLB" die Ausgabe "Teamessen" über "120" erfasse
    Dann wird gespeichert
    Und ist der Kassenstand der Teamkasse "NLB" "-120"
    Angenommen ich bin als "Lea Meier" ohne Rolle angemeldet
    Dann sehe ich in der Teamkasse "NLB" die Ausgabe "Teamessen"
    Und ist in der Teamkasse "NLB" bei "Lea Meier" "0" offen

  Szenario: Szenario 16 – Konto bleibt nach dem Austritt
    Wenn ich im Team "NLB" "Lea Meier" frei mit "4" für "Test" bestrafe
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und "Lea Meier" ist aus dem Team "NLB" ausgetreten
    Und ich bin als "Anna Muster" ohne Rolle angemeldet
    Dann ist in der Teamkasse "NLB" bei "Lea Meier" "4" offen
    Angenommen ich bin als "Lea Meier" ohne Rolle angemeldet
    Dann ist in der Teamkasse "NLB" bei "Lea Meier" "4" offen
    Wenn ich die Teamkassen auflisten lasse
    Dann enthält die Liste der Teamkassen "NLB"

  Szenario: Szenario 17 – Erziehungsberechtigte lesen das Konto des Kindes
    Wenn ich im Team "NLB" "Lia Muster" frei mit "6" für "Test" bestrafe
    Angenommen ich bin als "Peter Muster" ohne Rolle angemeldet
    Dann sehe ich in der Teamkasse "NLB" die Konten "Lia Muster"
    Und ist in der Teamkasse "NLB" bei "Lia Muster" "6" offen
    Wenn ich im Team "NLB" von "Lia Muster" eine Zahlung über "6" mit "cash" verbuche
    Dann wird der Zugriff verweigert

  Szenario: Gelöschte Personen verändern den Kassenstand nicht
    Wenn ich im Team "NLB" von "Lea Meier" eine Zahlung über "9" mit "cash" verbuche
    Angenommen ich bin mit der Rolle Admin angemeldet
    Wenn ich die Person "Lea Meier" aus der Datenbank entferne
    Dann wird gespeichert
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Dann ist der Kassenstand der Teamkasse "NLB" "9"
