# Sprint 2: Änderungen am Datenmodell

Gegenüber [Sprint 1](sprint1_Modell.md) ändert sich nur der Teil der Konten. Die frühere Tabelle `app_user` entfällt: Jede natürliche Person ist ein potenzieller Benutzer.

```mermaid
erDiagram
    person ||--o{ person_role : "hat"
    person ||--o| natural_person : "ist"

    person {
        binary16 id PK "UUIDv7"
        string email "nicht eindeutig (Familien)"
        string password_hash "leer = nur Microsoft"
        boolean active "Konto gesperrt = false"
        string external_id UK "Microsoft oid"
    }
    person_role {
        binary16 person_id PK, FK
        enum role PK "admin, office"
    }
```

* **Konto:** Eine Person hat ein Konto, sobald sie mindestens eine Rolle in `person_role` hat. Ohne Rolle sind `password_hash` und `external_id` leer.
* **Rollen:** Eine Person kann mehrere Rollen haben. Berechtigt ist, wer mindestens eine passende Rolle hat.
* **Anmeldung:** E-Mail-Adresse und Name identifizieren das Konto, wenn die Adresse mehrfach vorkommt. Die Kombination darf bei Konten nicht doppelt vorkommen (Prüfung in der Anwendung, MySQL kann sie nicht tabellenübergreifend erzwingen).
* **Nur natürliche Personen** können ein Konto haben.
* **Migration** bestehender Datenbanken: `database/migrate_app_user_to_person.sql`, danach `database/migrate_person_roles.sql`.
