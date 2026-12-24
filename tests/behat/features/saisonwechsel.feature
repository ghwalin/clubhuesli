# language: de
Funktionalität: Saisonwechsel durchführen
  Als Geschäftsstelle entscheide ich für jede Zuordnung, die in der neuen Saison fehlt.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die aktuelle Saison "Aktuell" ist erfasst
    Und die Gruppe "NLB" der Art TEAM ist erfasst
    Und die Gruppe "Juniorinnen" der Art TEAM ist erfasst
    Und "Anna Muster" ist Spielerin im Team "NLB"

  Szenario: Szenario 11 – ohne neue Saison gibt es nichts zu entscheiden
    Wenn ich den Saisonwechsel öffne
    Dann stehen beim Saisonwechsel ""

  Szenario: Szenario 1 bis 4 und 12 – Liste und Übernehmen
    Angenommen die Saison "Neu" von 2099-07-01 bis 2100-06-30 ist erfasst
    Und "Lea Meier" ist Spielerin im Team "NLB"
    Und "Mia Muster" ist Spielerin im Team "NLB"
    Und "Lea Meier" ist aus dem Team "NLB" ausgetreten
    Und "Mia Muster" ist in der Saison "Neu" der Gruppe "NLB" zugeordnet mit:
      | role | PLAYER |
    Dann stehen beim Saisonwechsel "Anna Muster/NLB/PLAYER"
    Wenn ich beim Saisonwechsel "Anna Muster/NLB/PLAYER" übernehme
    Dann wird gespeichert
    Und stehen beim Saisonwechsel ""

  Szenario: Szenario 5 und 13 – Austritt, und nicht zweimal
    Angenommen die Saison "Neu" von 2099-07-01 bis 2100-06-30 ist erfasst
    Wenn ich den Saisonwechsel öffne
    Und ich beim Saisonwechsel "Anna Muster/NLB/PLAYER" austrage
    Dann wird gespeichert
    Und hat "Anna Muster" in "NLB" der Saison "Aktuell" den Austritt "Saisonende"
    Wenn ich beim Saisonwechsel "Anna Muster/NLB/PLAYER" übernehme
    Dann wird nicht gespeichert und ich sehe die Meldung "Der Eintrag wurde inzwischen bearbeitet"
    Und stehen beim Saisonwechsel ""

  Szenario: Szenario 6 – Wechsel in eine andere Gruppe
    Angenommen die Saison "Neu" von 2099-07-01 bis 2100-06-30 ist erfasst
    Wenn ich den Saisonwechsel öffne
    Und ich beim Saisonwechsel "Anna Muster/NLB/PLAYER" nach "Juniorinnen" als PLAYER wechsle
    Dann wird gespeichert
    Und hat "Anna Muster" in "NLB" der Saison "Aktuell" den Austritt "Saisonende"
    Und hat "Anna Muster" in "Juniorinnen" der Saison "Neu" die Rückennummer ""
    Und stehen beim Saisonwechsel ""

  Szenario: Szenario 7 und 8 – zwei Rollen, und kein Wechsel auf Vorhandenes
    Angenommen die Saison "Neu" von 2099-07-01 bis 2100-06-30 ist erfasst
    Und "Anna Muster" ist in der Saison "Aktuell" der Gruppe "NLB" zugeordnet mit:
      | role | COACH |
    Und "Anna Muster" ist in der Saison "Neu" der Gruppe "Juniorinnen" zugeordnet mit:
      | role | PLAYER |
    Wenn ich den Saisonwechsel öffne
    Und ich beim Saisonwechsel "Anna Muster/NLB/PLAYER" nach "Juniorinnen" als PLAYER wechsle
    Dann wird nicht gespeichert und ich sehe die Meldung "Anna Muster ist in der neuen Saison bereits dieser Gruppe zugeordnet"
    Wenn ich beim Saisonwechsel "Anna Muster/NLB/PLAYER" übernehme
    Dann stehen beim Saisonwechsel "Anna Muster/NLB/COACH"

  Szenario: Szenario 9 – inaktive Gruppe nur wechseln oder austragen
    Angenommen die Saison "Neu" von 2099-07-01 bis 2100-06-30 ist erfasst
    Wenn ich den Saisonwechsel öffne
    Und die Gruppe "NLB" inzwischen inaktiv ist
    Und ich beim Saisonwechsel "Anna Muster/NLB/PLAYER" übernehme
    Dann wird nicht gespeichert und ich sehe die Meldung "Die Gruppe ist inaktiv"

  Szenario: Szenario 14 – nur Admin und Geschäftsstelle
    Angenommen ich bin als "Anna Muster" ohne Rolle angemeldet
    Wenn ich den Saisonwechsel öffne
    Dann wird der Zugriff verweigert
