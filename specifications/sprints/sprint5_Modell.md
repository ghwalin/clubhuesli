# Sprint 5: Änderungen am Datenmodell

Gegenüber [Sprint 4](sprint4_Modell.md) kommt die Teamkasse dazu ([Teamkasse verwalten](../userstories/3_done/Teamkasse.md)). Migration für bestehende Datenbanken: `database/migrations/2026-12-24_team_cash.sql`.

```mermaid
erDiagram
    club_group ||--o{ team_treasurer : "hat Kassenwarte"
    season ||--o{ team_treasurer : "gilt in"
    person ||--o{ team_treasurer : "ist Kassenwart"
    club_group ||--o| team_cash : "Einstellungen"
    club_group ||--o{ fine_type : "Strafenkatalog"
    club_group ||--o{ fine : "Strafen"
    club_group ||--o{ fine_payment : "Zahlungen"
    club_group ||--o{ cash_expense : "Ausgaben"
    fine_type |o--o{ fine : "Vorlage"
    team_event |o--o{ fine : "Bezug"
    person |o--o{ fine : "bestraft"
    person |o--o{ fine_payment : "bezahlt"
```

* **`team_treasurer`** (`team_id`, `season_id`, `person_id`): das Zusatzrecht Kassenwart/in. Eigene Tabelle, `membership` bleibt unverändert. Es wirkt nur, solange die Person Mitglied des Teams ist.
* Offene Beträge und Kassenstand werden berechnet, nicht gespeichert.
* Wird eine Person gelöscht, bleiben ihre Strafen und Zahlungen ohne Personenbezug (`person_id` = `NULL`, Kommentar geleert).
* Ein Team mit Buchungen kann nicht gelöscht werden.
* Stornieren (`database/migrations/2026-12-24_team_cash_cancel.sql`): `cancelled_by`, `cancelled_at`, `cancel_reason` an `fine`, `fine_payment` und `cash_expense`. Stornierte Einträge zählen nicht.
* Übernahme: `team_cash.opening_balance` und `opening_date`; `carried_over` an `fine` (offener Betrag) und `fine_payment` (Guthaben, ohne Zahlungsart, zählt nicht zum Kassenstand).
