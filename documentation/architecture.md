# Architektur und Projektstruktur

```
bin/                 install.php (erstes Konto), import_admidio.php (Datenimport), dev_router.php
config/              Konfiguration (nicht im Repository)
database/            Datenbank-Skripte (MySQL 8)
  bootstrap.example.sql      Vorlage für Datenbank und DB-Benutzer (Kopie als root ausführen)
  schema.sql         Datenbankschema (Tabellen, als root ausführen)
  migrate_uuid_keys.sql  Umstellung einer bestehenden Datenbank auf UUIDv7-Schlüssel (einmalig)
  seed_demo.sql      Demodaten (optional)
public/              alles, was der Client erreicht
  index.html         Single-Page-Application
  api/index.php      Front-Controller der JSON-API
  css/, js/, views/  Stylesheet, ES-Module (api.js, app.js, groups.js), HTML-Teilansichten
src/                 Backend (PSR-4: Clubhuesli\)
  Config.php         Konfiguration
  Controller/        PersonController, SeasonController, GroupController,
                     MembershipController, AuthController
  Dao/               Database, PersonDao, UserDao, SeasonDao, GroupDao, MembershipDao
  Http/              ApiKernel, Router, Request, Response, Session, HttpException
  Model/             AbstractPerson, NaturalPerson, TeamMember, LegalPerson, User,
                     Season, Group, GroupHierarchy, Membership, Enums
  Import/            SqlDumpReader, AdmidioMapper, AdmidioImporter (Import aus Admidio)
  Service/           MembershipReader (Mitglieder inkl. Untergruppen, Gruppen einer Person)
  Validation/        Validator, ValidationException
tests/unit/          PHPUnit (Modelle, Validierung, JSON-API)
tests/behat/         Behat: Akzeptanzkriterien der User Stories
```

Architektur: MVC mit DAO. Alle Attribute der Modelle sind `private`, der Zugriff läuft auch
innerhalb der Klasse über Getter und Setter, und die Validierung einzelner Werte erfolgt im
Setter. Regeln über mehrere Attribute (vollständige Adresse, Pflicht-E-Mail) prüft
`validate()` bzw. `assertValid()` vor dem Speichern.

Vererbung in der Datenbank als *Table-per-Type*: `person` enthält die gemeinsamen
Attribute, `natural_person`, `team_member` und `legal_person` teilen sich den
Primärschlüssel (`ON DELETE CASCADE`).

Gruppen und Zuordnungen: `club_group` (die Tabelle heisst so, weil `group` in SQL reserviert
ist), `group_hierarchy` (n:n, Zyklenfreiheit prüft die Applikation), `membership` (Person,
Gruppe, Saison, Rolle, Funktion, Shirtnummer, Austrittsdatum). Die Zugehörigkeit zu Obergruppen
wird aus den Untergruppen abgeleitet und nicht gespeichert. Gruppen werden nie gelöscht, nur
deaktiviert.

## Rollen
admin (alles) · office/Geschäftsstelle (Personen, Gruppen, Zuordnung, Helfer) · coach (Termine + An-/Abmeldungen seiner Teams; Coach = Gruppenrolle mit `is_coach`) · communication (E-Mail an Gruppen) · member (eigene/Kinder-Anmeldungen, Helfer eintragen).
Benutzer werden über eine Person verknüpft; Team-/Kinder-Bezug ergibt sich aus Gruppenzuordnung und Eltern-Kind-Beziehung.

In Sprint 1 sind nur admin und office implementiert (`src/Model/Role.php`). Der Login ist ein
Stub mit E-Mail/Passwort und PHP-Session; OAuth 2.0 (Microsoft Identity Platform), Passkey
und JWT folgen in einem späteren Sprint (siehe `entra-id-oauth.md`).
