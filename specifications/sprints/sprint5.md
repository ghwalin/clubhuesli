# Sprint 5
## Dauer
18.1.2027 - 31.1.2027

## Ziel
Ein Team kann von SpielerPlus auf die Teamkasse umsteigen. Dafür braucht es beide Stories.

## User Stories
* [Teamkasse_verwalten](../userstories/3_done/Teamkasse.md) *(8 Punkte, eher knapp)*
  * Rolle Kassenwart/in, Strafenkatalog, Strafen mit E-Mail, Zahlungen, Ausgaben
  * Ansichten für Kassenwart/in, eigenes Konto und Erziehungsberechtigte (nur lesend), Austritt mit offenem Betrag
* [Teamkasse_Stornieren_Erinnern_Uebernehmen](../userstories/3_done/Teamkasse_Stornieren_Erinnern_Uebernehmen.md) *(5 Punkte)*
  * Stornieren statt löschen, Zahlungserinnerung, Übernahme aus SpielerPlus mit Guthaben

## Reihenfolge
Jeder Schritt enthält API, Oberfläche und Tests.

1. Datenmodell: sprint5_Modell.md, Migration, `schema.sql`, `schema_behat.sql`
2. Rolle Kassenwart/in und Zugriffsprüfung
3. Strafenkatalog und Zahlungsinfos
4. Strafen (aus dem Katalog und frei) mit E-Mail
5. Zahlungen, «Alles bezahlt», Ausgaben
6. Ansichten: Kassenwart/in, eigenes Konto, Eltern, Austritt
7. Stornieren (vor dem Rest von Story 2, damit Fehleingaben korrigierbar sind)
8. Übernahme aus SpielerPlus mit Guthaben
9. Zahlungserinnerung
10. Dokumentation, Review, Abnahme, Pilot mit einem Team

## Wenn die Zeit nicht reicht
* Zuerst verschieben: Zahlungserinnerung, dann die Elternsicht
* Nicht verschieben: Stornieren und Übernahme

## Abhängigkeiten
* **Teamkasse_verwalten** vor **Stornieren, Erinnern und Übernehmen**
* Teams, Rolle Coach, Trainings/Matches ([Sprint 3](sprint3.md)) und der E-Mail-Versand über `mail_queue` sind vorhanden.

## Datenmodell
Siehe [sprint5_Modell.md](sprint5_Modell.md) (Änderungen gegenüber [Sprint 4](sprint4_Modell.md)).

## Zurückgestellt (späterer Sprint)
* Beiträge und andere Einnahmen, Belege und Kategorien zu Ausgaben
* Online-Bezahlung, automatische Strafen und automatische Erinnerungen
* Export, vereinsweite Übersicht über alle Teamkassen

## Entscheide (Defaults)
* Sprint-Dauer 18.1.2027 – 31.1.2027 *(angenommen im Anschluss an Sprint 4; bitte prüfen)*.
* Die fachlichen Entscheide vom 24.12.2026 stehen in den beiden Stories.

## Offene Punkte
* Vor Sprintbeginn mit 2–3 Kassenwart/innen klären, was sie in SpielerPlus sonst bei den Strafen nutzen.
* Schätzung und Priorität der beiden Stories bestätigen.
