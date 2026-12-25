# language: de
Funktionalität: Teamkasse stornieren, erinnern, übernehmen
  Als Kassenwart korrigiere ich Fehleingaben, erinnere an offene Beträge und übernehme den Stand aus SpielerPlus.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "NLB" der Art TEAM ist erfasst
    Und "Anna Muster" ist Spielerin im Team "NLB"
    Und "Lea Meier" ist Spielerin im Team "NLB"
    Und "Lia Muster" ist minderjährige Spielerin im Team "NLB"
    Und die Person "Peter Muster" ist erfasst und 45 Jahre alt
    Und ich "Peter Muster" als erziehungsberechtigt mit "Lia Muster" verknüpfe
    Und ich bin als Coach "Carla Coach" des Teams "NLB" angemeldet
    Und ich "Anna Muster" im Team "NLB" die Rolle Kassenwart gebe
    Und ich bin als "Anna Muster" ohne Rolle angemeldet

  Szenario: Szenario 1 – Strafe, Zahlung und Ausgabe stornieren
    Wenn ich im Team "NLB" "Lea Meier" frei mit "10" für "Falsch" bestrafe
    Und ich im Team "NLB" von "Lea Meier" eine Zahlung über "4" mit "cash" verbuche
    Und ich im Team "NLB" die Ausgabe "Bälle" über "3" erfasse
    Und ich im Team "NLB" die Strafe von "Lea Meier" mit dem Grund "Verwechslung" storniere
    Dann wird gespeichert
    Und ist in der Teamkasse "NLB" bei "Lea Meier" "-4" offen
    Und ist in der Warteschlange eine Mail an "lea.meier@example.org" mit dem Text "Verwechslung"
    Wenn ich im Team "NLB" die Zahlung von "Lea Meier" mit dem Grund "Doppelt" storniere
    Dann ist in der Teamkasse "NLB" bei "Lea Meier" "0" offen
    Und ist der Kassenstand der Teamkasse "NLB" "-3"
    Wenn ich im Team "NLB" die Ausgabe "Bälle" mit dem Grund "Zurückgegeben" storniere
    Dann ist der Kassenstand der Teamkasse "NLB" "0"
    Und sehe ich in der Teamkasse "NLB" die Ausgabe "Bälle"
    Wenn ich im Team "NLB" die Strafe von "Lea Meier" mit dem Grund "Nochmals" storniere
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Eintrag ist schon storniert"

  Szenario: Szenario 2 – Erinnerung mit Betrag und Zahlungsinfos, auch an die Eltern
    Wenn ich im Team "NLB" die Zahlungsinfos "TWINT 079 000 00 00" erfasse
    Und ich im Team "NLB" "Lia Muster" frei mit "7" für "Test" bestrafe
    Und ich im Team "NLB" alle an die offenen Beträge erinnere
    Dann wird gespeichert
    Und ist in der Warteschlange eine Mail an "lia.muster@example.org" mit dem Text "CHF 7.00 offen"
    Und ist in der Warteschlange eine Mail an "peter.muster@example.org" mit dem Text "TWINT 079 000 00 00"
    Wenn ich im Team "NLB" "Lea Meier" an die offenen Beträge erinnere
    Dann wird nicht gespeichert und ich sehe die Meldung "Es ist nichts offen"

  Szenario: Szenario 3 – Anfangsbestand übernehmen, ohne Mails, und korrigieren
    Wenn ich im Team "NLB" den Stand mit Stichtag "2026-12-01", Kassenstand "200" und den Beträgen "Lea Meier=15,Lia Muster=-5" übernehme
    Dann wird gespeichert
    Und ist der Kassenstand der Teamkasse "NLB" "200"
    Und ist in der Teamkasse "NLB" bei "Lea Meier" "15" offen
    Und ist in der Teamkasse "NLB" bei "Lia Muster" "-5" offen
    Und ist die Warteschlange leer
    Wenn ich im Team "NLB" den Stand mit Stichtag "2026-12-01", Kassenstand "200" und den Beträgen "Lea Meier=20" übernehme
    Dann wird nicht gespeichert und ich sehe die Meldung "Für Lea Meier gibt es schon einen Anfangsbestand. Bitte zuerst stornieren."
    Wenn ich im Team "NLB" die Strafe von "Lea Meier" mit dem Grund "Falsch übertragen" storniere
    Und ich im Team "NLB" den Stand mit Stichtag "2026-12-02", Kassenstand "180" und den Beträgen "Lea Meier=20" übernehme
    Dann ist in der Teamkasse "NLB" bei "Lea Meier" "20" offen
    Und ist der Kassenstand der Teamkasse "NLB" "180"
    Und ist die Warteschlange leer

  Szenario: Szenario 4 – ungültige Eingaben speichern nichts
    Wenn ich im Team "NLB" den Stand mit Stichtag "2026-12-01", Kassenstand "200" und den Beträgen "Lea Meier=15,Anna Muster=1.234" übernehme
    Dann wird nicht gespeichert und ich sehe die Meldung "Bitte einen Betrag mit höchstens zwei Nachkommastellen eingeben"
    Und ist der Kassenstand der Teamkasse "NLB" "0"
    Und ist in der Teamkasse "NLB" bei "Lea Meier" "0" offen
    Wenn ich im Team "NLB" "Lea Meier" frei mit "1" für "Test" bestrafe
    Und ich im Team "NLB" die Strafe von "Lea Meier" mit dem Grund "" storniere
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Grund ist erforderlich"

  Szenario: Szenario 5 – nur die Kassenwartin
    Angenommen ich bin als "Lea Meier" ohne Rolle angemeldet
    Wenn ich im Team "NLB" alle an die offenen Beträge erinnere
    Dann wird der Zugriff verweigert
    Wenn ich im Team "NLB" den Stand mit Stichtag "2026-12-01", Kassenstand "1" und den Beträgen "" übernehme
    Dann wird der Zugriff verweigert
