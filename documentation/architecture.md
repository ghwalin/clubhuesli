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
  Http/              ApiKernel, Router, Request, Response, Session (Identität des Requests aus dem Token), Jwt, RefreshCookie, HttpException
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
wird aus den Untergruppen abgeleitet und nicht gespeichert. Gruppen werden deaktiviert;
gelöscht werden kann nur eine inaktive Gruppe, die nie verwendet wurde.

`cashctrl_link` (Person ↔ Kontakt-ID in CashCtrl) hat bewusst keinen Fremdschlüssel: die Verknüpfung einer gelöschten
Person bleibt, bis ihr Kontakt inaktiv gesetzt ist. Der Abgleich (`CashCtrlSyncService`) rechnet die Abweichungen bei jedem
Aufruf neu gegen CashCtrl und schreibt nur, was pro Person bestätigt wurde. `src/CashCtrl/` enthält den API-Client
(HTTP über `Transport`, in Tests ersetzt durch `FakeCashCtrl`) und die Feldzuordnung (`ContactMapper`). Weil
`person/update.json` den ganzen Kontakt ersetzt, wird er vorher gelesen, vollständig zurückgeschickt und danach
auf unbeabsichtigte Änderungen geprüft.

`setting` hält je Abschnitt (`mail`, `cashctrl`) die Einstellungen des Administrators als JSON (`SettingsService`;
Geheimnisse mit `SecretBox` verschlüsselt). Ein gespeicherter Abschnitt ersetzt den der Konfigurationsdatei.

## Rollen
admin (alles) · office/Geschäftsstelle (Personen, Gruppen, Zuordnung; bei den Helfereinsätzen wie ein normaler Benutzer) · coach (Termine + An-/Abmeldungen seiner Teams) · helper_coordinator/Helferkoordinatorin (verwaltet die Helfereinsätze clubweit, ohne Team- oder Personenbezug; der Admin hat dieselben Rechte, `Role::mayManageHelpers()`) · finance/Finanzen (liest Name, Adresse, E-Mail-Adresse und Gruppen aller Personen, ändert nichts; `Role::mayReadContacts()`, Ansicht `#/contacts`; Anmeldeanforderungen wie Admin; nur Admins vergeben die Rolle) · js_coordinator/J+S Koordination (Abrechnung mit Jugend+Sport; darf die AHV-Nummer sehen; Anmeldeanforderungen wie Admin; Ansicht `#/js` für die Anmeldung der Angebote mit Zugriff nur auf die Personen der Kursteams, Ansicht `#/awk` für die Anwesenheitskontrolle (der An-/Abmeldestatus gilt als Anwesenheit), Abschluss unter `#/js/{id}/settlement` mit den CSV-Dateien für die NDS; nur Admins vergeben die Rolle) · communication/Kommunikation (Gruppen-Mails an alle Gruppen, markiert E-Mail-Adressen als ungültig unter `#/email-addresses`; Anmeldeanforderungen wie Admin; nur Admins vergeben die Rolle).
**Spielerin ist keine Rolle** (sie ergibt sich aus der Teammitgliedschaft `PLAYER` der aktuellen Saison); **Eltern, Freunde, Partner und Geschwister** sind ebenfalls keine Rolle, sondern Benutzer mit Basiszugang (inkl. Helfereinsätze anzeigen und anmelden).
Jede natürliche Person ist ein potenzieller Benutzer: das Konto ist keine eigene Tabelle, sondern
besteht aus den Spalten `password_hash`, `active` und `external_id` (Microsoft-`oid`) der
Tabelle `person` und den Rollen in `person_role` (eine Person kann mehrere Rollen haben). Ein Konto hat, wer ein
Passwort oder eine Microsoft-Verknüpfung hat; eine Rolle ist nicht nötig (**Basiszugang**: anmelden, eigene
Personalien bearbeiten, eigene Gruppen lesen; alles andere antwortet mit `403`). Die Rolle `coach` braucht eine
Teamzuordnung als Coach in der aktuellen Saison (`MembershipReader::isCurrentCoach`) und erlaubt das Erfassen von
Personen samt Einladungslink (nicht das Lesen oder Ändern von Personen). Team-/Kinder-Bezug ergibt sich aus
Gruppenzuordnung und Eltern-Kind-Beziehung; «für ein Kind handeln» ist eine Berechtigungsprüfung auf
Basis der Erziehungsberechtigung (`GuardianshipService`, nur solange das Kind minderjährig ist) und kein eigenes Konto.

Neue Personen legen ihr Passwort selbst an: Beim Erfassen einer natürlichen Person entsteht ein **Einladungslink**
(`InvitationService`, Tabelle `account_token`, nur der SHA-256-Hash des Tokens wird gespeichert, 48 Stunden gültig,
einmalig verwendbar, ein neuer Link macht die früheren ungültig). Der Link `?invitation=<token>` braucht keine
Anmeldung; `POST /api/auth/invitation/complete` setzt das Passwort und meldet die Person an.

Das eigene Profil (`/api/me/...`, Seite «Mein Profil») bearbeitet jede angemeldete Person selbst: Personalien (Name,
Adresse, Telefon), Gruppenzuordnungen lesen, E-Mail-Adresse und Passwort
ändern (mit dem aktuellen Passwort bestätigt; eine Passwortänderung beendet die anderen Sitzungen) und Passkeys
(WebAuthn, `src/Auth/WebAuthn.php`) anlegen und entfernen; Personen mit Chilis-Konto verwalten ihre Zugangsdaten bei
Microsoft. Die Anmeldung mit Passkey braucht keine E-Mail-Adresse.

Rollen weist nur ein Admin zu: im Personenformular gibt es für ihn den Tab «Rollen»
(`PUT /api/persons/{id}/account`; Rollen, aktiv, Passwort, Microsoft-Verknüpfung lösen; ohne Rolle
bleibt das Konto als Basiszugang bestehen, zum Sperren wird es auf «inaktiv» gesetzt). Berechtigt ist, wer mindestens eine passende Rolle hat. Die Geschäftsstelle sieht den Tab nicht, das Backend antwortet ihr mit `403`.
Der letzte aktive Admin kann nicht entfernt, herabgestuft oder gesperrt werden.

Anmeldung in Schritten: **Microsoft** oder **E-Mail-Adresse** (1), **Name** nur wenn die Adresse von
mehreren Konten verwendet wird (2, Familien) und **Passwort** (3). `POST /api/auth/identify` sagt
dem Formular nur den nächsten Schritt (eine unbekannte Adresse wird wie eine eindeutige behandelt,
damit nichts über vorhandene Adressen verraten wird); geprüft wird alles in `POST /api/auth/login`.
E-Mail-Adresse und Name dürfen bei zwei Konten nicht gleichzeitig übereinstimmen. Microsoft ordnet
über die `oid`, vor dem ersten Login über die E-Mail-Adresse, aber nur wenn genau ein Konto sie hat.
Implementiert sind admin und office (`src/Model/Role.php`); Passkey ist umgesetzt. Die Applikation ist zustandslos (keine PHP-Session): Access-Token (JWT, HS256, 10 Minuten, nur im Speicher des Browsers, Header `Authorization: Bearer`) und rotierendes Refresh-Token (10 Tage gleitend, `HttpOnly`-Cookie, Tabelle `refresh_token`); Passkey-Challenges liegen in `auth_challenge`, der Microsoft-Versuch in einem signierten Cookie. Siehe `specifications/userstories/3_done/Zustandslose_Authentifizierung_JWT.md`.

Sensible Personendaten (AHV-Nummer, Geschlecht, Nationalität, Muttersprache): Das Profil liefert sie nur verdeckt. Anzeigen verlangt eine erneute Bestätigung (`ProfileController::revealSensitive`), Speichern ein fünf Minuten gültiges, signiertes `ConfirmationToken`. Änderungen protokolliert und meldet `Service/SensitiveData`.
(siehe `entra-id-oauth.md`).
