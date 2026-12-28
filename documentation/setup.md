# Installation

## Voraussetzungen
* PHP 8.3 mit den Erweiterungen `mbstring` und `pdo_mysql`
* MySQL 8
* Composer (nur für die Tests; die Applikation selbst läuft auch ohne, siehe `src/autoload.php`)

## Schritte
1. `database/bootstrap.sql` aus `database/bootstrap.example.sql` kopieren und in der Kopie
   das Passwort des DB-Benutzers setzen (`IDENTIFIED BY 'change-me'`, zweimal). Die Kopie ist
   von git ausgeschlossen, das Beispiel enthält keine echten Passwörter. Danach die Kopie
   ausführen; das Skript verwirft eine bestehende Datenbank `clubhuesli` samt Daten:
   ```
   cp database/bootstrap.example.sql database/bootstrap.sql
   mysql -u root -p < database/bootstrap.sql
   ```
2. `config/config.php` aus `config/config.example.php` kopieren und anpassen. Alternativ
   `config/config.local.php` anlegen, die `config/config.php` überschreibt:
   ```php
   <?php return ['db' => ['pass' => '...'], 'debug' => true];
   ```
   Beide Dateien sind von git ausgeschlossen.
3. Schema laden. Das gehört wie Schritt 1 dem Server-Administrator: der DB-Benutzer der
   Applikation hat keine `CREATE TABLE`-Rechte, `bin/install.php` legt deshalb keine Tabellen
   an.
   ```
   mysql -u root -p clubhuesli < database/schema.sql
   ```
   Das Skript ist wiederholbar (`CREATE TABLE IF NOT EXISTS`): eine bestehende Datenbank von
   früher bekommt so die neuen Tabellen `season`, `club_group`, `group_hierarchy` und
   `membership`.
   Optional die Demodaten: `mysql -u root -p clubhuesli < database/seed_demo.sql`
4. Ersten Admin anlegen (braucht `config/config.php` und das geladene Schema):
   ```
   php bin/install.php admin@example.org Vorname Nachname 'Passwort1234'
   ```
   Das Konto gehört zu einer natürlichen Person (sie wird angelegt, falls es sie noch nicht gibt).
   Eine weitere Rolle: `php bin/install.php office@example.org Vorname Nachname 'Passwort1234' office`
   (mehrere Rollen kommagetrennt: `admin,office`).

   Eine bestehende Datenbank mit der früheren Tabelle `app_user` einmalig umstellen (als
   DB-Administrator): `mysql -u root -p clubhuesli < database/migrate_app_user_to_person.sql`.
   Danach Namen von Konten ohne Person («Benutzer …») korrigieren und
   `database/migrate_person_roles.sql` ausführen (mehrere Rollen pro Person: Tabelle `person_role`).
   Für das eigene Profil (Passkeys, Sitzungen beenden) zusätzlich `database/migrate_profile.sql`.
   Für die Rolle Coach und den Einladungslink (Tabelle `account_token`) `database/migrate_invitation.sql`
   (das Testschema braucht das nicht: die Browser-Tests bauen es selbst neu auf).
   Für die Helfereinsätze (Sprint 4: Rolle `helper_coordinator` und die Tabellen `helper_*`) `database/migrate_helpers.sql`
   (neue Installationen bekommen alles mit `schema.sql`).
   Optional in `config/config.php`: `invitation.ttl_hours` (Gültigkeit, Standard 48) und `app.url` (Adresse der Anwendung für den vollständigen Link).
   Für «Zugang vergessen» (Zähler gegen Missbrauch, Tabelle `recovery_request`) `database/migrate_recovery.sql`;
   optional `recovery.ttl_minutes` (Gültigkeit des Links, Standard 30). Die Mails (Link, Benachrichtigung bei geänderten
   Anmeldemethoden) laufen über die Mail-Warteschlange: `bin/send_mails.php` muss regelmässig laufen, und `app.url`
   muss gesetzt sein, sonst enthält die Mail nur einen relativen Link.
   Für die Selbstregistrierung von Helfern (Tabelle `registration`) `database/migrate_registration.sql`; optional
   `registration.ttl_hours` (Gültigkeit des Links, Standard 48). Auch hier müssen `app.url` und `bin/send_mails.php` eingerichtet sein.
   Erinnerung an die Helferkoordinatorin: `bin/remind_coordinators.php` täglich per Cron ausführen (z. B. `0 7 * * *`). Es merkt pro Anlass mit offenen Einsätzen einmalig eine Mail an die Helferkoordinatorinnen vor; die Tage vorher stehen in `helper.reminder_days` (Standard 7) und lassen sich pro Anlass überschreiben. Versendet wird über `bin/send_mails.php`.
   Passkeys brauchen HTTPS (oder `localhost`); `webauthn.rp_id` und `webauthn.origin` in `config/config.php` legen
   Domain und Adresse fest, sonst werden sie vom Host der Anfrage abgeleitet.
5. Webroot auf `public/` setzen (bzw. `http://localhost/clubhuesli/public/`). `config/`, `src/`,
   `database/`, `bin/` und `tests/` nicht öffentlich ausliefern. Für Apache liegt eine
   `public/.htaccess` bereit (Rewrite auf `api/index.php` bzw. `index.html`).
   Für nginx siehe `documentation/nginx.conf.example` (nginx ignoriert `.htaccess`).

## Entwicklungsserver ohne Apache
```
php -S localhost:8000 -t public bin/dev_router.php
```

## Tests
```
composer install
composer test     # PHPUnit: Modelle, Validierung und JSON-API (ohne Datenbank)
composer behat    # Behat: Akzeptanzkriterien der Sprint-1-User-Stories
# Browser-Tests (bin/behat_ui.sh): zu Beginn jedes Laufs wird das Testschema `clubhuesli_behat` mit
# database/schema_behat.sql gelöscht und neu erstellt (der Benutzer clubhuesli_behat braucht dafür die DDL-Rechte aus
# database/bootstrap_behat.sql), vor jedem Szenario werden die Testdaten aus tests/behat/Fixtures.php neu geschrieben.
```
Beide Suiten laufen ohne Datenbank: die API-Tests und die Behat-Szenarien verwenden die
In-Memory-DAOs aus `tests/unit/Fake/`.

## Migration einer bestehenden Datenbank

Personen und Gruppen haben als Primärschlüssel eine UUIDv7 (`BINARY(16)`, von der Anwendung
erzeugt; in der API als UUID-Text) und Personen eine optionale, eindeutige Personennummer.
Bestehende Datenbanken (vor dieser Änderung) einmal umstellen, **nach einem Backup**:
`mysql -u root -p clubhuesli < database/migrate_uuid_keys.sql`. Neue Installationen brauchen das nicht.

Die Mitgliederart (`person.member_type`) ist entfallen. Bestehende Datenbanken einmal anpassen:
`mysql -u root -p clubhuesli < database/migrate_remove_member_type.sql`. Die Standardgruppen
(optional): `mysql -u root -p clubhuesli < database/seed_groups.sql`.

## Rolle «J+S Koordination»

* Bestehende Datenbank anpassen (als DB-Administrator): `mysql -u root -p clubhuesli < database/migrations/2026-12-28_1_js_coordinator_role.sql`.
* Tabellen der J+S Anmeldung: `mysql -u root -p clubhuesli < database/migrations/2026-12-28_2_js_offer.sql`.
* Tabelle der Anwesenheitskontrolle: `mysql -u root -p clubhuesli < database/migrations/2026-12-28_3_js_attendance.sql`.
* J+S Abschluss (nach den beiden vorigen): `mysql -u root -p clubhuesli < database/migrations/2026-12-28_4_js_settlement.sql`. Enthält auch die Protokollart `sensitive_changed` für die sensiblen Daten.
* Bestätigung von Erziehungsberechtigten (nach der vorigen): `mysql -u root -p clubhuesli < database/migrations/2026-12-28_5_guardian_confirmation.sql`. Ohne sie lassen sich Personen nicht speichern.
* Die Behat-Datenbank wird von den Browser-Tests aus `database/schema_behat.sql` neu aufgebaut.

## Rolle «Finanzen»

* Bestehende Datenbank anpassen (als DB-Administrator): `mysql -u root -p clubhuesli < database/migrations/2026-12-27_1_finance_role.sql`.
  Ohne diese Anpassung lässt sich die Rolle nicht speichern.

## Einstellungen (Mailserver, CashCtrl)

* Bestehende Datenbank anpassen (als DB-Administrator): `mysql -u root -p clubhuesli < database/migrations/2026-12-27_3_settings.sql`.
* Der Administrator pflegt Mailversand (Mailsystem des Servers, SMTP mit Passwort oder OAuth2) und CashCtrl in der
  Anwendung. Bis zum ersten Speichern eines Abschnitts gelten `mail_from`, `smtp` bzw. `cashctrl` aus `config/config.php`;
  danach können diese Einträge dort gelöscht werden.
* Passwort, Client-Secret und API-Key liegen verschlüsselt in der Datenbank. Der Schlüssel wird aus `jwt.secret`
  abgeleitet (braucht die PHP-Erweiterung `openssl`): wird es geändert, sind die Geheimnisse neu einzugeben.

## Abgleich mit CashCtrl

* Bestehende Datenbank anpassen (als DB-Administrator): `mysql -u root -p clubhuesli < database/migrations/2026-12-27_2_cashctrl_link.sql`.
* CashCtrl braucht ein PRO-Abo und einen API-Benutzer, der Personen lesen, erstellen und ändern darf. Organisation
  und API-Key trägt der Administrator unter «Einstellungen» ein. Braucht die PHP-Erweiterung `curl`.
* Ansicht «CashCtrl» (Finanzen und Admin). Kein Cron-Job: es wird nur geschrieben, was bestätigt wurde.
* **Vor dem produktiven Einsatz mit einer Test-Organisation prüfen:** Die Antwortformate der API stammen teils aus
  einer inoffiziellen Spezifikation. Insbesondere je einen Kontakt erstellen, verknüpfen und ändern und in CashCtrl
  kontrollieren, dass Bankverbindung, Zusatzfelder, weitere Adressen und Kontaktwege erhalten bleiben.
* Personendaten gehen an einen externen Dienst: Datenschutzerklärung prüfen.

## Terminerinnerungen

* Bestehende Datenbank anpassen: `database/migrations/2026-12-23_event_reminders.sql` ausführen. Ohne diese Anpassung lassen
  sich weder Termine laden noch Mails vormerken.
* `bin/remind_events.php` per Cron stündlich tagsüber ausführen (z. B. `0 7-20 * * *`), dazu `bin/send_mails.php`.
* `app.url` muss die von aussen erreichbare Adresse sein, sonst funktionieren die Antwort-Links nicht.
* Beim ersten Lauf werden alle fälligen Erinnerungen der nächsten Tage auf einmal verschickt.

## Gruppen-Mails

* Bestehende Datenbank anpassen: `database/migrations/2026-12-23_group_mail.sql` ausführen. Ohne diese Anpassung lässt sich
  **keine** Mail mehr vormerken, auch keine Einladung oder Ausschreibung.
* `bin/send_mails.php` muss regelmässig laufen; pro Lauf werden `mail_batch_size` Mails versendet.
* Anhänge sind höchstens 5 MB gross: `post_max_size` in PHP muss mindestens 8 MB sein (Standard).
* Zum Bereinigen des Textes braucht PHP die Erweiterung `dom` (Paket `php-xml`).


## Mailversand mit Exchange Online (OAuth2)

Für ein Microsoft-365-Postfach (im Beispiel `info@chilis.ch`). Die Schritte 1 bis 4 führt ein Administrator des
Microsoft-Mandanten aus.

1. **App registrieren** (Entra Admin Center → App-Registrierungen → Neue Registrierung, nur dieser Mandant), z. B.
   «Clubhüsli Mailversand». Nicht die App der Microsoft-Anmeldung mitverwenden. Mandanten-ID und Anwendungs-ID
   (Client-ID) notieren.
2. **Berechtigung:** API-Berechtigungen → Berechtigung hinzufügen → «Von meiner Organisation verwendete APIs» →
   *Office 365 Exchange Online* → Anwendungsberechtigungen → `SMTP.SendAsApp`, danach die Administratorzustimmung
   erteilen. Unter «Zertifikate & Geheimnisse» ein Client-Secret erzeugen, den **Wert** notieren und das Ablaufdatum
   im Kalender vormerken.
3. **Postfachzugriff** (PowerShell). Die Objekt-ID stammt aus **Unternehmensanwendungen** → App → Übersicht, *nicht*
   aus der App-Registrierung; sonst schlägt die Anmeldung fehl.

   ```powershell
   Install-Module -Name ExchangeOnlineManagement
   Connect-ExchangeOnline -Organization <Mandanten-ID>
   New-ServicePrincipal -AppId <Client-ID> -ObjectId <Objekt-ID der Unternehmensanwendung>
   Get-ServicePrincipal | fl
   Add-MailboxPermission -Identity "info@chilis.ch" -User <Identity aus Get-ServicePrincipal> -AccessRights FullAccess
   ```

   Lehnt der Server das Senden mit `SendAsDenied` ab, zusätzlich:
   `Add-RecipientPermission -Identity "info@chilis.ch" -Trustee <Identity aus Get-ServicePrincipal> -AccessRights SendAs`
4. **SMTP AUTH für das Postfach aktivieren** (Admin Center → Benutzer → Mail → E-Mail-Apps verwalten →
   «Authentifiziertes SMTP»), oder: `Set-CASMailbox -Identity "info@chilis.ch" -SmtpClientAuthenticationDisabled $false`
5. **Einstellungen** (Menü beim Benutzernamen, nur Admin): Versandart «SMTP mit OAuth2», Absender und Benutzer
   `info@chilis.ch`, Server `smtp.office365.com`, Port 587, STARTTLS, dazu Mandanten-ID, Client-ID und Client-Secret.
   `app.url` steht weiterhin in `config/config.php`. Die PHP-Erweiterung `curl` muss installiert sein.
6. **Cron** für den Versand, mit einer Adresse für Fehlermeldungen (der Server braucht dafür ein eigenes Mailsystem;
   diese Meldung kann nicht über das gestörte Postfach gehen):

   ```
   MAILTO=admin@example.org
   */5 * * * * php /var/www/html/clubhuesli/bin/send_mails.php > /dev/null
   ```
7. **DNS:** SPF, DKIM und DMARC der Domain prüfen.
8. **Prüfen:** unter «Einstellungen» «Test-Mail senden» (versendet sofort über den Webserver). Danach eine Gruppen-Mail
   an sich selbst senden und `php bin/send_mails.php` von Hand aufrufen, um auch den Cron-Weg zu prüfen.

**Verhalten bei Fehlern:** Lehnt Microsoft die Anmeldung ab (z. B. abgelaufenes Secret), bricht der Lauf mit Code 2
ab, ohne einen Versuch zu zählen; die Mails bleiben in der Warteschlange. `535 5.7.3` deutet meist auf Schritt 3 oder
4 hin. Exchange Online erlaubt pro Postfach 30 Mails pro Minute und 10'000 Empfänger pro Tag.

## Teamkasse

* Bestehende Datenbank anpassen (als DB-Administrator): `mysql -u root -p < database/migrations/2026-12-24_team_cash.sql`.
  Danach `mysql -u root -p < database/migrations/2026-12-24_team_cash_cancel.sql` (Stornieren und Übernahme).
  Ohne diese Anpassungen lassen sich die Teamkasse nicht öffnen und Personen und Gruppen nicht löschen.
  Danach `mysql -u root -p < database/migrations/2026-12-25_team_cash_opening_label.sql` (benennt bereits übernommene
  Beträge in «Anfangsbestand» um).
* Die Mails zu Strafen laufen über die Mail-Warteschlange (`bin/send_mails.php`, `app.url` für den Link).
