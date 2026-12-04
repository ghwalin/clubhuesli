# Sprint 2: Änderungen am Datenmodell

Gegenüber [Sprint 1](sprint1_Modell.md) ändert sich nur der Teil der Konten. Die frühere Tabelle `app_user` entfällt: Jede natürliche Person ist ein potenzieller Benutzer. Neu dazu kommen die Tabelle `account_token` für den Einladungslink und die Rolle `coach`.

```mermaid
erDiagram
    person ||--o{ person_role : "hat"
    person ||--o| natural_person : "ist"
    person ||--o{ account_token : "wird eingeladen mit"

    person {
        binary16 id PK "UUIDv7"
        string email "nicht eindeutig (Familien)"
        string password_hash "leer = nur Microsoft"
        boolean active "Konto gesperrt = false"
        string external_id UK "Microsoft oid"
    }
    person_role {
        binary16 person_id PK, FK
        enum role PK "admin, office, coach"
    }
    account_token {
        binary16 id PK "UUIDv7"
        binary16 person_id FK "eingeladene Person"
        enum zweck "einladung, zuruecksetzen"
        string token_hash "nur der Hash (SHA-256)"
        datetime gueltig_bis "Einladung: Erstellung + 48 h"
        datetime erstellt_am
        binary16 erstellt_von FK "Admin, Geschäftsstelle oder Trainer"
        datetime verwendet_am "gesetzt beim Einlösen"
    }
```

* **Konto:** Eine Person hat ein Konto, sobald sie ein Passwort (`password_hash`, über den Einladungslink angelegt) oder eine Microsoft-Verknüpfung (`external_id`) hat — **eine Rolle ist nicht nötig**. Ein Konto ohne Rolle in `person_role` kann sich anmelden, bearbeitet die eigenen Personalien und sieht seine Gruppenzuordnungen nur lesend.
* **Rollen:** Eine Person kann mehrere Rollen haben. Berechtigt ist, wer mindestens eine passende Rolle hat. Die Rollen steuern die Funktionen über den Basiszugang hinaus; das Entziehen der letzten Rolle löscht das Konto **nicht**.
* **Rolle `coach`:** Neu im Enum (`admin`, `office`, `coach`). Der Team-Bezug steht **nicht** in `person_role`, sondern ergibt sich aus den Teamzuordnungen der Person (`membership.role = 'COACH'` in der aktuellen Saison); Coach-Rechte werden immer zusätzlich gegen diese Teams geprüft. Die Rolle setzt mindestens eine solche Zuordnung voraus.
* **Anmeldung:** E-Mail-Adresse und Name identifizieren das Konto, wenn die Adresse mehrfach vorkommt. Die Kombination darf bei Konten nicht doppelt vorkommen (Prüfung in der Anwendung, MySQL kann sie nicht tabellenübergreifend erzwingen).
* **Nur natürliche Personen** können ein Konto haben.
* **Einladung:** Beim Erfassen einer natürlichen Person entsteht ein `account_token` mit `zweck = 'einladung'` und `gueltig_bis = NOW() + 48 Stunden`. Pro Person und Zweck ist höchstens ein Token offen; ein neuer Link macht die früheren ungültig. Das Einlösen setzt `person.password_hash` und `verwendet_am`; verwendete und abgelaufene Tokens werden aufgeräumt (siehe [Story] Konto_per_Einladung_aktivieren).
* **Migration** bestehender Datenbanken: `database/migrate_app_user_to_person.sql`, danach `database/migrate_person_roles.sql`.
