# Sprint 4: Änderungen am Datenmodell

Gegenüber [Sprint 3](sprint3.md) (Tabellen `team_event`, `participation`, `absence`) kommen die Helfereinsätze dazu. Grundlage sind `models/helpers.md` und die Stories des Epics [Helfereinsätze verwalten](../userstories/2_doing/Helfereinsaetze_verwalten.md). Alle Tabellen tragen das Präfix `helper_`, damit sie nicht mit dem «Anlass» des Teamplans (`team_event`) verwechselt werden.

Dieses Dokument beschreibt den **Entwurf** für die Umsetzung; die Migration für bestehende Datenbanken kommt als `database/migrate_helpers.sql` mit dem Sprint.

```mermaid
erDiagram
    person ||--o{ person_role : "hat"
    helper_assignment_type ||--o{ helper_assignment_type_group : "verlangt eine von"
    club_group ||--o{ helper_assignment_type_group : "ist Voraussetzung"
    helper_assignment_type ||--o{ helper_event_type_position : "kommt vor in"
    helper_event_type ||--|{ helper_event_type_position : "enthält"
    helper_event_type ||--o{ helper_event : "Vorlage von"
    helper_event ||--|{ helper_shift : "hat"
    helper_event ||--o{ helper_event_game : "verknüpft"
    team_event ||--o| helper_event_game : "gehört zu"
    helper_shift ||--o{ helper_assignment : "enthält"
    helper_assignment_type ||--o{ helper_assignment : "Herkunft"
    helper_assignment ||--o{ helper_assignment_group : "Kopie der Gruppen"
    helper_assignment ||--o{ helper_assignment_log : "protokolliert"
    person ||--o{ helper_assignment : "hilft (Helfer)"
    person ||--o{ helper_assignment : "bekommt Gutschrift"
    season ||--o{ helper_event : "Saison"
    season ||--o{ helper_quota : "gilt in"
    club_group ||--o{ helper_quota : "Team"
    season ||--o{ helper_quota_override : "gilt in"
    person ||--o{ helper_quota_override : "Spielerin"
    helper_event ||--o{ helper_callout : "ausgeschrieben mit"
    helper_callout ||--o{ helper_callout_recipient : "geht an"
    person ||--o{ helper_callout_recipient : "Empfänger"

    person_role {
        binary16 person_id PK, FK
        enum role PK "admin, office, coach, helper_coordinator"
    }
    helper_assignment_type {
        binary16 id PK "UUIDv7"
        string label UK "max. 100"
        int start_offset_minutes "negativ = vor Schichtbeginn"
        decimal duration_hours "Stunden, grösser 0, eine Dezimalstelle"
        string description "Text, max. 500, optional"
        string info_url "optional"
        int minimum_age "6 bis 99, optional, nur Warnung"
        enum status "aktiv, inaktiv"
    }
    helper_assignment_type_group {
        binary16 assignment_type_id PK, FK
        binary16 group_id PK, FK "ODER-Verknüpfung"
    }
    helper_event_type {
        binary16 id PK "UUIDv7"
        string label UK "max. 100"
        enum status "aktiv, inaktiv"
    }
    helper_event_type_position {
        binary16 event_type_id PK, FK
        binary16 assignment_type_id PK, FK
        int quantity "ganze Zahl ab 1 = Sollbesetzung"
    }
    helper_event {
        binary16 id PK "UUIDv7"
        string label "max. 150"
        binary16 event_type_id FK "nach dem Generieren nicht änderbar"
        date event_date "lokale Zeit Europe/Zurich"
        time start_time
        time end_time
        int shift_count "ab 1"
        int season_id FK "aus dem Datum abgeleitet, optional"
        string location "optional"
        string remark "optional"
        enum status "aktiv, abgesagt"
        int reminder_days "optional, überschreibt den Standard 7"
        datetime reminder_sent_at "Erinnerung an die Koordinatorin"
        binary16 created_by FK
    }
    helper_event_game {
        binary16 event_id PK, FK
        binary16 team_event_id PK, FK "UK: ein Spiel höchstens einem Anlass"
    }
    helper_shift {
        binary16 id PK "UUIDv7"
        binary16 event_id FK
        int number "1 bis n, UK mit event_id"
        time start_time
        time end_time
    }
    helper_assignment {
        binary16 id PK "UUIDv7"
        binary16 shift_id FK
        binary16 assignment_type_id FK "nur Herkunft, SET NULL"
        string label "Kopie"
        datetime start_at "Schichtstart plus Offset, übersteuerbar"
        datetime end_at "Start plus Dauer, übersteuerbar"
        string description "Kopie"
        string info_url "Kopie"
        int minimum_age "Kopie"
        binary16 helper_id FK "NULL = offen"
        binary16 credited_person_id FK "Spielerin, optional"
        string substitute_name "optional"
        string substitute_phone "optional"
        boolean age_confirmed
        boolean substitute_confirmed
        enum status "offen, angemeldet, geleistet, nicht_erschienen"
        string remark "optional"
        datetime signed_up_at "UTC"
    }
    helper_assignment_group {
        binary16 assignment_id PK, FK
        binary16 group_id PK, FK "Kopie der Gruppen"
    }
    helper_assignment_log {
        binary16 id PK "UUIDv7"
        binary16 assignment_id FK
        string field "gutschrift, status, helfer"
        string old_value
        string new_value
        binary16 changed_by FK
        datetime changed_at "UTC"
    }
    helper_quota {
        int season_id PK, FK
        binary16 group_id PK, FK "Gruppenart Team"
        int required_assignments "ab 0"
    }
    helper_quota_override {
        int season_id PK, FK
        binary16 person_id PK, FK "Spielerin"
        int required_assignments "ab 0, 0 = Befreiung"
        string reason "optional, max. 200"
    }
    helper_callout {
        binary16 id PK "UUIDv7"
        binary16 event_id FK
        tinyint recipient_mode "1, 2 oder 3"
        boolean include_conflicts
        boolean copy_coaches
        boolean override_min_interval
        text message "optional"
        datetime sent_at "UTC"
        binary16 sent_by FK
        int recipient_count
    }
    helper_callout_recipient {
        binary16 callout_id PK, FK
        binary16 person_id PK, FK
        string email
        boolean excluded
        string exclusion_reason "Konflikt, Mindestabstand, nicht erreichbar, ..."
    }
```

## Rollen und Berechtigungen

* **Neue Rolle** `helper_coordinator` im Enum `person_role.role` (`admin`, `office`, `coach`, `helper_coordinator`). Sie hat keinen Team- oder Personenbezug und gilt clubweit. Der **Admin** hat dieselben Rechte; die **Geschäftsstelle** hat bei den Helfereinsätzen keine besonderen Rechte.
* **Spielerin ist keine Rolle:** Sie ergibt sich aus `membership.role = 'PLAYER'` in der Saison des Anlasses. **Eltern, Freunde, Partner und Geschwister** haben keine Rolle; sie sind Benutzer mit Basiszugang.
* **Basiszugang** (Konto ohne Rolle) umfasst neu: Anlässe und Einsätze anzeigen, sich anmelden, die eigene Anmeldung zurückziehen (bis 10 Tage vor Schichtbeginn) und die eigene Gutschrift ändern (bis zum Anlass).
* **Sichtbarkeit:** Namen, Vertretungen, Kontaktangaben und Bemerkungen der Helfer liefert das Backend nur an Helferkoordinatorin und Admin aus. Alle anderen erhalten pro Einsatz nur `offen` / `abgedeckt` und ihre eigenen Einsätze.

## Einsatzarten und Anlassarten (Vorlagen)

* `helper_assignment_type` (Einsatzart) und `helper_event_type` (Anlassart) haben je eine **eindeutige Bezeichnung**. Beide werden nur **deaktiviert**, solange sie verwendet werden; unbenutzte dürfen gelöscht werden.
* **Gruppen als Voraussetzung:** `helper_assignment_type_group` (nur aktive Gruppen). Es genügt die Zugehörigkeit zu **mindestens einer** Gruppe (ODER, transitiv über `group_hierarchy`); ohne Zeile darf jede Person. Das **Mindestalter** ist nur eine Warnung.
* **Position einer Anlassart:** `helper_event_type_position` ist pro Anlassart und Einsatzart eindeutig; `quantity` ist die Sollbesetzung, es gibt keine Mindestbesetzung. Eine Anlassart braucht mindestens eine Position.
* **Duplizieren** einer Anlassart kopiert Positionen ohne Verbindung zum Original (kein Vererbungsfeld).

## Anlass, Schichten und Einsätze

* **Zeiten** sind lokale Zeit (`Europe/Zurich`), wie bei `team_event`; Datum und Zeiten werden nicht in UTC gespeichert. Zeitstempel der Anwendung (`signed_up_at`, `sent_at`, `changed_at`) sind UTC.
* **Generieren:** Beim Erfassen eines Anlasses entstehen in **einer Transaktion** der Anlass, seine Schichten und pro Schicht die Einsätze aus den Positionen der Anlassart (`quantity` Einsätze je Position). Der Einsatz **kopiert** Bezeichnung, Beschreibung, Info-URL, Mindestalter und Gruppen (`helper_assignment_group`); `assignment_type_id` bleibt nur Herkunftsnachweis. Spätere Änderungen an Vorlagen wirken nicht zurück.
* **Schichten** dürfen sich überschneiden und liegen innerhalb der Anlasszeiten; bei einer Schicht übernimmt sie die Zeiten des Anlasses.
* **Spielverknüpfung:** `helper_event_game` (UK auf `team_event_id`): ein Spiel gehört zu höchstens einem Helferanlass. Verschieben oder Absagen eines Spiels ändert den Anlass **nicht**, es entsteht nur ein Hinweis.
* **Absage:** `status = 'abgesagt'` statt Löschen. Die Einsätze verfallen und zählen weder als geplant noch als geleistet. Löschen ist nur ohne angemeldete Helfer möglich.
* **Kein Anmeldeschluss:** Anmeldbar ist ein Einsatz, solange `end_at` der Schicht nicht erreicht ist; die Koordinatorin darf jederzeit ändern.

## Status eines Einsatzes

```
offen --anmelden--> angemeldet --(Anlassende + 7 Tage, automatisch)--> geleistet
                        |  ^                                              |
                        |  +----------- zurückziehen (bis 10 Tage) -------+ (nur Koordinatorin)
                        +--Koordinatorin--> nicht_erschienen
```

* `offen`: `helper_id` ist NULL. `angemeldet`: Helfer gesetzt, Anlass noch nicht vorbei. `geleistet` und `nicht_erschienen`: nach dem Anlass.
* Ein **täglicher Job** setzt angemeldete Einsätze 7 Tage nach Anlassende auf `geleistet`, sofern die Koordinatorin sie nicht auf `nicht_erschienen` gesetzt hat.
* **Mehrfachanmeldung** ist erlaubt. Die **Überlappungswarnung** wird bei der Anmeldung berechnet (Einsätze derselben Person am selben Tag, `start_at` und `end_at`; aufeinanderfolgende gelten nicht als Überlappung) und nicht gespeichert.
* **Bedingtes Update** bei der Anmeldung: `UPDATE helper_assignment SET helper_id = ?, status = 'angemeldet' WHERE id = ? AND helper_id IS NULL`. Greift es nicht, ist der Einsatz bereits besetzt.
* **Protokoll:** `helper_assignment_log` hält jede Änderung der Gutschrift, des Status oder des Helfers **nach dem Anlass** fest (wer, wann, alter und neuer Wert).

## Pflichteinsätze

* `helper_quota` (Saison, Team) und `helper_quota_override` (Saison, Spielerin; `0` = Befreiung). Eine Überschreibung gilt nur für eine Saison und hat Vorrang vor der Teamvorgabe.
* **Berechnet, nicht gespeichert** (pro Spielerin und Saison):
  * **Pflicht** = Überschreibung, sonst Maximum der Teamvorgaben über alle Teams, in denen sie Spielerin (`PLAYER`) ist.
  * **Geleistet** = `COUNT` der Einsätze im Status `geleistet` mit `credited_person_id` auf sie, deren Anlass in der Saison liegt.
  * **Geplant** = `COUNT` der Einsätze im Status `angemeldet` mit Gutschrift auf sie.
  * **Offen** = `max(0, Pflicht − Geleistet)`.
* Pflichteinsätze gelten nur für Spielerinnen und Spieler; Einsätze ohne Gutschrift (`credited_person_id` NULL) zählen für keine Bilanz und werden pro Saison als «ohne Gutschrift» ausgewiesen. Einsätze sind ganzzahlig, es gibt keine halben Einsätze.

## Ausschreibung

* `helper_callout` ist das Versandprotokoll, `helper_callout_recipient` die Empfänger mit Ausschlussgrund. Das Protokoll wird **vor** dem Versand geschrieben; der Versand läuft asynchron über eine Queue (der E-Mail-Versand selbst ist noch nicht umgesetzt, siehe [Sprint 4](sprint4.md)).
* **Modus 3** richtet sich an alle Spielerinnen der aktuellen Saison, ihre Erziehungsberechtigten und alle weiteren Personen mit aktivem Konto.
* **Konflikt** (Modus 1 und 2, auch für die Anlassliste): Eine Person hat am Datum des Anlasses in einem ihrer Teams (aktuelle Mitgliedschaft, alle Teams) ein Spiel oder Training aus `team_event`. Ein Eintrag in `participation` mit `status = 'abgemeldet'` ist **kein** Konflikt; `angemeldet` und kein Eintrag (offen) sind einer. Geprüft wird nur das Datum.
* **Mindestabstand:** Pro Person und Anlass mindestens 24 Stunden seit dem letzten Versand (`sent_at` im Empfängerprotokoll); `override_min_interval` hebt ihn auf. Keine Maximalzahl.
* **Erinnerung an die Koordinatorin:** Ein täglicher Job schreibt `reminder_sent_at`, sobald ein Anlass `reminder_days` (Standard 7, systemweit einstellbar) vor dem Datum noch offene Einsätze hat. Pro Anlass höchstens eine Erinnerung. Es wird nichts automatisch an Helfer versendet.

## Constraints (Zusammenfassung)

* `helper_assignment_type.label`, `helper_event_type.label`: eindeutig.
* `helper_event_type_position`: PK (`event_type_id`, `assignment_type_id`), `quantity >= 1`.
* `helper_shift`: UK (`event_id`, `number`); Zeiten innerhalb des Anlasses, Ende nach Start.
* `helper_event_game`: UK auf `team_event_id`.
* `helper_assignment`: `helper_id`, `credited_person_id` verweisen auf `person` (`ON DELETE SET NULL`); `substitute_name` ist Pflicht, sobald `age_confirmed` gesetzt ist; `ON DELETE CASCADE` von `helper_shift`.
* `helper_quota`: PK (`season_id`, `group_id`), `required_assignments >= 0`; `group_id` ist ein Team.
* `helper_quota_override`: PK (`season_id`, `person_id`), `required_assignments >= 0`.
* Indizes: `helper_assignment (helper_id, start_at)` für «Meine Einsätze» und die Überlappungsprüfung, `helper_assignment (status, shift_id)` für die Jobs, `helper_event (event_date, status)` für die Anlassliste.

## Migration

Bestehende Datenbanken: `database/migrate_helpers.sql` (neue Tabellen und das erweiterte Enum `person_role.role`), danach `database/schema.sql` nachführen.
