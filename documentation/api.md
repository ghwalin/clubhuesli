# API

Alle Endpunkte liegen unter `/api` und antworten mit JSON. Zugriff nur für angemeldete
Benutzer mit der Rolle Admin oder Geschäftsstelle.

| Methode | Pfad                         | Beschreibung                                    |
|---------|------------------------------|-------------------------------------------------|
| POST    | `/api/auth/identify`         | Nächster Anmeldeschritt (`email`) → `name` oder `password` |
| POST    | `/api/auth/login`            | Anmelden (`email`, `password`, bei gemeinsamer Adresse `firstName`, `lastName`); die Antwort enthält zusätzlich `accessToken` (JWT, HS256) und `expiresIn` (600 Sekunden), sofern `jwt.secret` gesetzt ist |
| POST    | `/api/auth/logout`           | Abmelden                                        |
| GET     | `/api/auth/me`               | Angemeldetes Konto                              |
| POST    | `/api/auth/refresh`          | Access-Token erneuern: das Refresh-Token kommt aus dem `HttpOnly`-Cookie `refresh_token` (Pfad `/api/auth`) und wird rotiert; Antwort wie beim Login (`user`, `accessToken`, `expiresIn`); `401` bei fehlendem, abgelaufenem, widerrufenem oder wiederverwendetem Token; Header `X-Requested-With` Pflicht (`403` sonst); ohne Anmeldung |
| POST    | `/api/auth/logout/all`       | Auf allen Geräten abmelden: widerruft alle Refresh-Token des Kontos; Header `X-Requested-With` Pflicht |
| GET     | `/api/auth/log`              | Protokoll der Anmeldungen und Rollenänderungen (nur Admin; Filter `person`, `result`, `kind`, `limit`); 90 Tage aufbewahrt |
| GET     | `/api/meta`                  | Personenarten für die Formulare |
| POST    | `/api/auth/passkey/options`  | Anmeldung mit Passkey starten (Challenge) |
| POST    | `/api/auth/passkey/verify`   | Anmeldung mit Passkey abschliessen (`credential`) |
| GET     | `/api/me/profile`            | Eigenes Profil (Name, E-Mail, Personalien, Rollen, Passkeys) |
| PUT     | `/api/me/profile`            | Eigene Personalien ändern (`firstName`, `lastName`, `phone`, `address`, `zip`, `city`, `country`); jede angemeldete Person, auch ohne Rolle |
| GET     | `/api/me/memberships`        | Eigene Gruppen- und Teamzuordnungen der aktuellen Saison (nur lesend) |
| GET     | `/api/me/children`           | Minderjährige Kinder, für die die Person handeln darf (`id`, `displayName`) |
| GET     | `/api/me/events`, `/api/me/events/{id}` | Eigene Termine mit Antwort (Filter `from`, `to`); mit `childId` die Termine eines minderjährigen Kindes, sonst `403` |
| GET     | `/api/me/helper-assignments` | Zugesagte Helfereinsätze für den Kalender (`from`, `to`); mit `childId` die eines minderjährigen Kindes, sonst `403` |
| GET     | `/api/data-checks` | Datencheck: betroffene Personen mit Stand und Protokoll (Admin, Geschäftsstelle) |
| POST    | `/api/data-checks/start` | Alle noch offenen Personen anschreiben |
| POST    | `/api/data-checks/{personId}/{action}` | `send` (erneut anschreiben), `anonymize` oder `reject` |
| POST    | `/api/data-check/view` | Ohne Anmeldung: Kontaktdaten zum `token` eines Links; `410` ungültig |
| POST    | `/api/data-check/answer` | Ohne Anmeldung: `token`, `answer` (`confirmed`, `change`, `delete`); ändert keine Daten |
| GET     | `/api/email-addresses` | Alle E-Mail-Adressen mit Personen und Status (Admin, Geschäftsstelle, Kommunikation) |
| PUT     | `/api/email-addresses` | Adresse als ungültig markieren oder freigeben: `address`, `invalid` |
| GET     | `/api/group-mails/groups` | Gruppen, an die die Person schreiben darf (Admin, Geschäftsstelle, Helferkoordinatorin, Kommunikation: alle aktiven; Coach: eigene Teams) |
| POST    | `/api/group-mails/recipients` | Vorschau zu `groupIds`: Namen je Adresse und Mitglieder ohne Adresse |
| POST    | `/api/group-mails` | Gruppen-Mail vormerken (jede Adresse einmal): `groupIds`, `subject`, `html` (fett, Listen, Links), `attachments` (`name`, `type`, `content` Base64; zusammen höchstens 5 MB) |
| GET     | `/api/group-mails` | Protokoll mit Zustellstatus (Admin und Geschäftsstelle: alle; sonst nur eigene) |
| GET     | `/api/group-mails/{id}` | Ein Protokolleintrag mit Text und Namen der Anhänge |
| PUT     | `/api/events/{id}/participation` | An- oder abmelden (`status` `attending`/`absent`, `reason`, `comment`); mit `childId` für ein minderjähriges Kind, sonst `403` |
| POST    | `/api/rsvp/check`            | Ohne Anmeldung: Termin, Name und Antwort zum `token` eines Erinnerungs-Links; `404` ungültig, `410` abgelaufen, abgesagt oder verschoben |
| POST    | `/api/rsvp`                  | Ohne Anmeldung: über den Link antworten (`token`, `status`, `reason`, `comment`), Regeln wie in der App, nur bis zum Anmeldeschluss |
| GET, PUT | `/api/teams/{id}/reminders` | Erinnerungszeitpunkte des Teams (Coaches): `days`, beim Ändern Text wie `10, 5`; leer = keine Erinnerungen |
| POST    | `/api/me/absences`           | Für einen Zeitraum abmelden (`from`, `to`, `reason`, `comment`), auch für später erfasste Termine; mit `childId` für ein minderjähriges Kind, sonst `403` |
| PUT     | `/api/me/email`              | Eigene E-Mail-Adresse ändern (`email`, `currentPassword`) |
| PUT     | `/api/me/password`           | Eigenes Passwort ändern (`currentPassword`, `newPassword`, `newPasswordRepeat`); beendet die anderen Sitzungen |
| POST    | `/api/me/passkeys/options`   | Passkey anlegen: Challenge und Optionen (`currentPassword`; ohne Passwort genügt eine Anmeldung mit Passkey oder Chilis-Konto vor höchstens 5 Minuten) |
| POST    | `/api/me/passkeys`           | Passkey speichern (`credential`, `label`, `currentPassword` wie oben) |
| DELETE  | `/api/me/passkeys/{id}`      | Passkey entfernen (`currentPassword` wie oben im Body; nie die letzte Anmeldemethode) |
| GET     | `/api/persons`               | Personenliste (`search`, `personType`, `invitation`; nur Admin zusätzlich `role=admin\|office\|coach\|helper_coordinator\|finance\|js_coordinator\|none`, die Einträge tragen dann `roles`). Die Rolle `finance` liest hier, in `GET /api/persons/{id}` und in `GET /api/persons/{id}/memberships` alle Personen, aber nur Name, Firma, Kontaktperson, Adresse, E-Mail-Adresse und Gruppen (Liste: `groups` der aktuellen Saison, `active`; `search` wird ignoriert); jede Änderung ergibt `403` |
| GET     | `/api/persons/{id}/account`  | Konto/Rolle einer natürlichen Person, Admin und Geschäftsstelle (`availableRoles` enthält für die Geschäftsstelle nur `coach` und `helper_coordinator`, `canManageAccount` ist dann `false`) |
| PUT     | `/api/persons/{id}/account`  | Rollen zuweisen (`roles`: Liste aus `admin`, `office`, `coach`, `helper_coordinator`, `finance`, `js_coordinator`; `coach` braucht eine Teamzuordnung als Coach in der aktuellen Saison; eine leere Liste nimmt alle Rollen weg, Passwort und Microsoft-Verknüpfung bleiben = Basiszugang; dazu `active`, `password`, `unlinkMicrosoft`), Admin; die Geschäftsstelle ändert nur `roles` und nur `coach` und `helper_coordinator`, die übrigen Rollen bleiben (sonst `403`) |
| POST    | `/api/persons/{id}/invitation` | Neuen Einladungslink erzeugen (frühere werden ungültig); Admin, Geschäftsstelle, Coach (nur für selbst erfasste Personen); der Link steht nur in dieser Antwort |
| POST    | `/api/persons/{id}/invitation/send` | Einladung per E-Mail senden, nur auf diese Anfrage; Body `link` (oder `token`) mit dem Link, den der Client hält (der Server speichert nur den Hash); Mail an die Person, ohne eigene Adresse an die erste erziehungsberechtigte Person mit Adresse; `422` bei ungültigem oder ersetztem Link und ohne Adresse |
| POST    | `/api/persons/{id}/access/reset` | Zugang zurücksetzen, **nur Admin**, nicht für den eigenen Zugang: entfernt alle Passkeys und das Passwort, beendet alle Sitzungen, startet die 14-Tage-Frist für das Passwort neu und liefert einen neuen Einladungslink (`invitation`, einmalig im Klartext) und `removedPasskeys`; die Person erhält eine Mail |
| GET     | `/api/persons/{id}/invitation` | Status der Einladung (`none`, `valid`, `expired`, `used`), nie der Link |
| POST    | `/api/auth/invitation/check` | Einladungslink prüfen (`token`) → `valid`, `expired`, `used`, `invalid`; ohne Anmeldung |
| POST    | `/api/auth/registration` | Helfer selbst registrieren (`firstName`, `lastName`, `phone`, `email`, `consent` = true, verstecktes Feld `website` bleibt leer); schickt einen Bestätigungslink (48 Stunden); die Antwort ist immer dieselbe (`200`), ob Adresse und Name bekannt sind oder nicht (dann geht stattdessen eine Hinweismail an die Adresse); `422` bei ungültigen Feldern; höchstens 3 Mails pro Adresse und 10 Anfragen pro IP-Adresse und Stunde (`429`); ohne Anmeldung |
| POST    | `/api/auth/registration/check` | Link prüfen (`token`) → `valid`, `expired`, `used`, `invalid`; ohne Anmeldung |
| POST    | `/api/auth/registration/complete` | Passwort setzen (`token`, `password`, `passwordRepeat`): legt Person und Konto an (Basiszugang, ohne Rolle und Gruppe), informiert die Geschäftsstelle und meldet an; ohne Anmeldung |
| POST    | `/api/auth/recovery` | «Zugang vergessen»: Link zum Zurücksetzen per Mail anfordern (`email`); die Antwort ist immer dieselbe (`200`), auch bei unbekannter Adresse; höchstens 3 Mails pro Konto und 10 Anfragen pro IP-Adresse und Stunde (`429`); ohne Anmeldung |
| POST    | `/api/auth/recovery/check` | Link prüfen (`token`) → `valid`, `expired`, `used`, `invalid`; ohne Anmeldung |
| POST    | `/api/auth/recovery/complete` | Neues Passwort über den Link setzen (`token`, `password`, `passwordRepeat`); beendet alle Sitzungen, hebt eine Sperre auf, meldet nicht an; Link 30 Minuten gültig, einmalig; ohne Anmeldung |
| POST    | `/api/auth/invitation/complete` | Passwort über den Link anlegen (`token`, `password`, `passwordRepeat`, bei Personen ohne Adresse `email`); meldet die Person an; ohne Anmeldung |
| GET     | `/api/helper/assignment-types` | Einsatzarten (Vorlagen der Helferaufgaben) mit Gruppen und `inUse`; Filter `status` (`active`/`inactive`); **Helferkoordinatorin und Admin** |
| POST    | `/api/helper/assignment-types` | Einsatzart erfassen (`label`, `startOffsetMinutes`, `durationHours`, `description`, `infoUrl`, `minimumAge`, `groupIds` = eine davon genügt, `status`) |
| PUT     | `/api/helper/assignment-types/{id}` | Einsatzart ändern (wirkt nur auf künftig generierte Einsätze; deaktivieren mit `status`) |
| DELETE  | `/api/helper/assignment-types/{id}` | Einsatzart löschen; `409`, solange eine Anlassart oder ein Einsatz sie verwendet |
| GET     | `/api/helper/event-types`    | Anlassarten mit Einsätzen (`positions`: `assignmentTypeId`, `quantity`), `totalQuantity` und `inUse`; Filter `status`; **Helferkoordinatorin und Admin** |
| POST    | `/api/helper/event-types`    | Anlassart erfassen (`label`, `status`, `positions`; mindestens ein Einsatz, jede Einsatzart einmal, nur aktive Einsatzarten, `quantity` ≥ 1) |
| PUT     | `/api/helper/event-types/{id}` | Anlassart ändern; die Einsätze werden als Ganzes ersetzt, bestehende Anlässe bleiben unverändert |
| POST    | `/api/helper/event-types/{id}/duplicate` | Kopie «… (Kopie)» mit allen Einsätzen speichern (bei Namensgleichheit «(Kopie 2)» usw.) |
| DELETE  | `/api/helper/event-types/{id}` | Anlassart löschen; `409`, solange ein Anlass sie verwendet |
| GET     | `/api/helper/games`          | Kommende Spiele der aktiven Teams zum Verknüpfen (`from`), mit `linkedEventId`/`linkedEventLabel`; Helferkoordinatorin/Admin |
| GET     | `/api/helper/events`         | Anlässe (Filter `from`, `status`) mit Zahl der Einsätze; **Helferkoordinatorin und Admin** |
| POST    | `/api/helper/events`         | Anlass erfassen und Einsätze pro Schicht aus der Anlassart kopieren (`label`, `eventTypeId`, `date`, `startTime`, `endTime`, `shiftCount`, `shifts` mit `startTime`/`endTime`, `location`, `remark`, `reminderDays` 0–60 für die Erinnerung an die Koordinatorin, leer = Standard; `gameIds` Liste verknüpfter Spiele des Teamplans, ein Spiel gehört zu höchstens einem Anlass; bei `PUT` ohne `gameIds` bleiben die Spiele); Antwort mit `warnings` (Vergangenheit, keine Saison) |
| GET     | `/api/helper/events/{id}`    | Anlass mit Schichten und Einsätzen |
| PUT     | `/api/helper/events/{id}`    | Anlass ändern (Anlassart bleibt); neue Schichtzahl fügt Schichten hinzu oder entfernt die letzten (mit Anmeldungen nur mit `confirm: true`; die betroffenen Helfer und Personen mit Gutschrift erhalten eine Mail, `notify: false` unterdrückt sie), mit angemeldeten Helfern nur mit `confirm: true` (sonst `409`); Datum und Zeiten verschieben die Einsätze mit |
| DELETE  | `/api/helper/events/{id}`    | Anlass löschen; `409` mit angemeldeten Helfern |
| POST    | `/api/helper/events/{id}/games/acknowledge` | Hinweise zu verschobenen oder abgesagten verknüpften Spielen (`gameWarnings` am Anlass) bestätigen; Zeiten und Einsätze werden nie automatisch angepasst |
| POST    | `/api/helper/events/{id}/cancel`, `/reactivate` | Anlass absagen bzw. wieder aktivieren; beim Absagen erhalten die angemeldeten Helfer und die Personen mit Gutschrift eine Mail (Body `notify: false` unterdrückt sie) |
| POST    | `/api/helper/events/{id}/assignments` | Einsatz hinzufügen (`assignmentTypeId`, `shiftNumber`) |
| PUT     | `/api/helper/assignments/{id}` | Zeiten übersteuern (`startAt`, `endAt` als `JJJJ-MM-TT HH:MM`) oder `remark` |
| DELETE  | `/api/helper/assignments/{id}` | Einsatz entfernen; `409`, sobald für diese Einsatzart in der Schicht Anmeldungen bestehen (die Platzanzahl lässt sich dann nur noch erhöhen) |
| GET     | `/api/helper/available`      | Anlässe mit Schichten und Einsätzen (`state`: `open`, `taken`, `mine`; `eligible`/`blockReason`; `covered`/`total`; `conflict`). Query: `from` (zeigt auch Vergangenes), `to`, `seasonId`, `onlyOpen=1`, `includeCancelled=1`, `includeConflicts=1`. Anlässe, die mit einem eigenen Spiel/Training (oder dem der Kinder; «Absage» zählt nicht) am selben Tag kollidieren, fehlen standardmässig; Helferkoordinatorin/Admin sehen alle. Namen, Vertretung und Bemerkung nur für sie und für den eigenen Einsatz; **jedes Konto** |
| GET     | `/api/helper/quotas`         | Saisons und aktive Teams mit Anzahl Pflichteinsätze (`?seasonId=`, sonst laufende Saison); Helferkoordinatorin/Admin |
| PUT     | `/api/helper/quotas/{seasonId}/{groupId}` | Anzahl eines Teams setzen (`requiredAssignments` ganze Zahl ≥ 0, ersetzt den bestehenden Wert); Helferkoordinatorin/Admin |
| PUT     | `/api/helper/quotas/{seasonId}/players/{personId}` | Anzahl einer Spielerin überschreiben (`requiredAssignments`, 0 = befreit, `reason` ≤ 200 Zeichen); Helferkoordinatorin/Admin |
| DELETE  | `/api/helper/quotas/{seasonId}/players/{personId}` | Überschreibung entfernen; Helferkoordinatorin/Admin |
| GET     | `/api/helper/quotas/{seasonId}/status` | Stand pro Spielerin (`required`, `done`, `planned`, `open`, `overridden`, `reason`) und `withoutCredit`; Helferkoordinatorin/Admin alle, Coach die eigenen Teams |
| GET     | `/api/helper/my-status`      | Eigener Stand und der Stand der eigenen Kinder (laufende Saison); jedes Konto |
| PUT     | `/api/helper/assignments/{id}/status` | Status setzen (`signed_up`, `completed`, `no_show`), geleistet/nicht erschienen erst nach dem Einsatz, mit Protokoll; Helferkoordinatorin/Admin |
| GET     | `/api/helper/events/{id}/callouts/preview` | Vorschau einer Ausschreibung: `recipients`, `excluded` (mit Grund: Konflikt, abgewählt, Mindestabstand), `unreachable` (jeder Empfänger mit `group`: `player`, `coach`, `helper`), `openCount`, `mail`, `mails` (Mail je Gruppe); Standard: Spielerinnen mit offenen Pflichteinsätzen ohne Konflikt; Query `includeSatisfiedPlayers`, `includeCoaches`, `includeOtherHelpers`, `includeConflicts`, `overrideInterval`, `exclude`, `message`; Helferkoordinatorin/Admin |
| POST    | `/api/helper/events/{id}/callouts` | Ausschreibung protokollieren und die E-Mails vormerken (Body wie Vorschau, `exclude` als Liste, `confirmNoOpen`); jede Gruppe erhält ihren eigenen Einleitungstext. Antwort: `recipientCount`, `queued` (Mails), `sent: false`. Versendet wird asynchron durch `bin/send_mails.php` (Cron) in Paketen zu `mail_batch_size` (Standard 30); ein fehlgeschlagener Versand wird bis zu 5-mal wiederholt. `409` bei abgesagtem Anlass, ohne offene Einsätze (ohne Bestätigung) und ohne Empfänger |
| GET     | `/api/helper/events/{id}/callouts` | Versandverlauf des Anlasses (je Ausschreibung `pending`, `sent`, `failed` E-Mails) |
| GET     | `/api/helper/statistics`     | Zahlen pro Anlass (`planned`, `registered`, `open`, `coverage`, `done`, `noShow`, `withSubstitute`, `withoutCredit`); Query `seasonId`, `from`, `to`, `onlyOpen=1`; Helferkoordinatorin/Admin |
| GET     | `/api/helper/members` | Kontaktangaben der Spielerinnen mit Pflichteinsätzen in der laufenden Saison für die Helferkoordination (Admin, Helferkoordinatorin); Query `search`, `includeActive=1` (zusätzlich alle Aktivmitglieder inkl. Untergruppen); je Eintrag nur `id`, `displayName`, `email`, `phone` und `age`, nie Adresse, Geburtsdatum, Nummern oder Notiz |
| GET     | `/api/helper/events/{id}/statistics` | Zahlen eines Anlasses, zusätzlich `byType` und `byShift`; Helferkoordinatorin/Admin |
| GET     | `/api/helper/events/{id}/print` | Daten der Druckansicht (alle Einsätze mit Name von Helfer und Vertretung, ohne Kontaktangaben); Helferkoordinatorin/Admin |
| GET     | `/api/helper/my-assignments` | Eigene künftige Einsätze chronologisch (`?all=1` auch vergangene) mit `canWithdraw`, `withdrawUntil` und `overlap`; jedes Konto |
| GET     | `/api/helper/assignments/{id}/signup-check` | Was die Anmeldung braucht: `groupBlock`, `age` (Warnung), `overlap`, `players` für die Gutschrift, `ownPlayerId` |
| POST    | `/api/helper/assignments/{id}/signup` | Anmelden (`creditedPersonId`, `substituteName`, `substitutePhone`, `ageConfirmed`, `substituteConfirmed`, `confirmOverlap`, `remark`; Helferkoordinatorin/Admin zusätzlich `helperId`). Gruppen hart (`403`), Mindestalter und Überlappung brauchen Bestätigung (`422`), besetzt/abgesagt/Schicht vorbei `409` |
| PUT     | `/api/helper/assignments/{id}/signup` | Gutschrift oder Bemerkung ändern: der Helfer bis Anlassbeginn, danach nur Helferkoordinatorin/Admin (mit Protokoll) |
| DELETE  | `/api/helper/assignments/{id}/signup` | Anmeldung zurückziehen: Helfer bis 10 Tage vor Schichtbeginn (sonst `409`), Helferkoordinatorin/Admin jederzeit |
| GET     | `/api/season-change`         | Zuordnungen der alten Saison ohne Austritt, die in der neuen fehlen (`from`, `to`; Standard: laufende und folgende Saison); Admin/Geschäftsstelle |
| POST    | `/api/season-change/{id}/take-over` | Gleiche Gruppe, Rolle, Funktion und Rückennummer in `toSeasonId` zuordnen; `409`, wenn inzwischen bearbeitet |
| POST    | `/api/season-change/{id}/switch` | Andere Gruppe zuordnen (`toSeasonId`, `groupId`, `role`, `shirtNumber`) und die alte Zuordnung beenden |
| POST    | `/api/season-change/{id}/exit` | Austritt per Ende der alten Saison (`toSeasonId`) |
| GET     | `/api/settings`              | nur Admin: `mail` (`transport` `system`/`password`/`oauth2`, `from`, `host`, `port`, `encryption`, `user`, `passSet`, `tenantId`, `clientId`, `clientSecretSet`) und `cashctrl` (`organisation`, `sequenceNumberId`, `apiKeySet`), je mit `saved` und `secretLost`. Geheimnisse werden nie ausgegeben |
| PUT     | `/api/settings/{mail\|cashctrl}` | nur Admin: Abschnitt speichern (Felder wie oben, dazu `pass`, `clientSecret`, `apiKey`; leer = behalten, bei anderem Mailserver oder Konto neu nötig); `422` mit Feldfehlern |
| POST    | `/api/settings/mail/test`    | nur Admin: sofort eine Test-Mail mit den gespeicherten Einstellungen an `to` (leer: eigene Adresse); `502` mit dem Grund, wenn der Versand scheitert |
| GET     | `/api/cashctrl`              | Finanzen/Admin: vergleicht mit CashCtrl und schreibt nichts. `rows` je Person mit `kind` (`new`, `match`, `changed`, `inactive`, `reactivated`), `changes` (`field`, `old`, `new`), `candidates` (vorgeschlagene Kontakte), `warnings`, `signature`, `groups` (Gruppen der laufenden Saison inkl. übergeordnete, nur zur Anzeige); `categories` (`id`, `name`, `parentId`) für neue Kontakte. `422` ohne aktuelle Saison, `502`, wenn CashCtrl nicht eingerichtet oder erreichbar ist oder ablehnt |
| POST    | `/api/cashctrl/persons/{id}` | Finanzen/Admin: eine Zeile bestätigen (`action` `create` mit `categoryId`, `link` mit `contactId`, `apply`; `signature` der gesehenen Zeile, `409`, wenn sie sich geändert hat). Antwort `row` (was noch offen ist, sonst `null`) und `warnings` |
| GET     | `/api/me/cash`               | Teams, deren Teamkasse die Person öffnen darf (eigene Teams, Teams mit eigenen Buchungen, Teams der minderjährigen Kinder) |
| GET     | `/api/teams/{id}/cash`       | Teamkasse, soweit sichtbar: `accounts` (eigenes Konto und Kinder; Kassenwart/in alle), `paymentInfo`; Mitglieder zusätzlich `balance`, `catalog`, `expenses`; Coach `members`; Kassenwart/in `openTotal`, `members`, `events`, `deletedPersons`. `403` für Fremde |
| PUT, DELETE | `/api/teams/{id}/cash/treasurers/{personId}` | Rolle Kassenwart/in für die laufende Saison geben oder entziehen; Coaches des Teams |
| PUT     | `/api/teams/{id}/cash/settings` | `paymentInfo` (≤ 500 Zeichen); Kassenwart/in |
| POST, PUT | `/api/teams/{id}/cash/fine-types[/{typeId}]` | Strafenkatalog (`label`, `amount`, `status` `active`/`inactive`); Kassenwart/in |
| POST    | `/api/teams/{id}/cash/fines` | Strafe an `personIds`: `fineTypeId` oder `reason` und `amount`; optional `date`, `eventId`, `comment`. Mail an die Betroffenen und Erziehungsberechtigte Minderjähriger; Kassenwart/in |
| POST    | `/api/teams/{id}/cash/payments` | Zahlung (`personId`, `method` `cash`/`twint`/`bank_transfer`, `amount` oder `all: true`, optional `date`); Kassenwart/in |
| POST    | `/api/teams/{id}/cash/expenses` | Ausgabe (`purpose`, `amount`, `method`, optional `date`, `comment`); Kassenwart/in |
| POST    | `/api/teams/{id}/cash/{fines\|payments\|expenses}/{entryId}/cancel` | Eintrag stornieren (`reason`); er bleibt sichtbar und zählt nicht mehr. Mail an die Betroffenen (nicht bei Ausgaben und Überträgen); Kassenwart/in |
| POST    | `/api/teams/{id}/cash/reminders` | Zahlungserinnerung (`personIds` oder `all: true`); Antwort `reminded`, `unreachable`; Kassenwart/in |
| POST    | `/api/teams/{id}/cash/takeover` | Stand aus SpielerPlus (`date`, `balance`, `accounts` mit `personId` und `amount`, negativ = Guthaben); keine Mails; Kassenwart/in |
| POST    | `/api/persons`               | Person erfassen. Bei minderjährigen Teammitgliedern optional `newGuardians` (Liste aus `firstName`, `lastName`, `email`, `phone`): erfasst die Erziehungsberechtigten gleich mit und ordnet sie zu; wer als Erwachsene/r mit gleichem Namen und gleicher E-Mail schon erfasst ist, wird verknüpft. Antwort zusätzlich `guardians` (`person`, `isNew`, `invitation`). Coaches dürfen beim Erfassen `ahvNumber`, `sex` (`m`, `w`), `nationality` (`CH`, `FL`, `Andere`) und `motherTongue` (`DE`, `FR`, `IT`, `Andere`) mitschicken; sie erhalten die Angaben nie zurück |
| GET     | `/api/persons/{id}`          | Person inkl. Erziehungsberechtigte und Kinder   |
| PUT     | `/api/persons/{id}`          | Person ändern. Coaches: bei minderjährigen Spielerinnen der eigenen Teams Erziehungsberechtigte ergänzen (`newGuardians` wie bei `POST`; entfernen nicht möglich); sie sehen davon nur die Namen |
| DELETE  | `/api/persons/{id}`          | Person löschen                                  |
| PUT     | `/api/persons/{id}/guardians`| Erziehungsberechtigte setzen (`guardianIds`)    |
| GET     | `/api/js/options`            | J+S (Admin, J+S Koordination, wie alle `/api/js/…`): Saisons, aktive Teams |
| GET, POST | `/api/js/offers`           | J+S-Angebote auflisten; anlegen (`name`, `seasonId`, `startDate`, `endDate`, `teamIds`) |
| GET, PUT, DELETE | `/api/js/offers/{id}` | Angebot mit Kursen, Personen und fehlenden Angaben; ändern; löschen (nur in Vorbereitung) |
| POST    | `/api/js/offers/{id}/register` | Als angemeldet markieren (`offerNumber`)     |
| PUT     | `/api/js/offers/{id}/courses/{teamId}/persons/{personId}` | Person ab- oder wieder anwählen (`included`) |
| GET     | `/api/events/{id}/participations` | Status von Spielerinnen und Coaches (Coach des Teams; bei J+S-Kursen auch Admin und J+S Koordination, ohne Gründe); mit `canEdit` und `awk` |
| PUT     | `/api/events/{id}/participations/{personId}` | Status einer Person setzen (`status`: `attending`, `absent`), auch nach dem Termin |
| POST    | `/api/events/{id}/awk`       | Anwesenheit bestätigen (`present`, `duration`, bei Trainings `startTime`, `location`) |
| PUT     | `/api/events/{id}/training-day` | Anlass eines Kursteams als J+S-Trainingstag (`trainingDay`; Admin, J+S Koordination) |
| GET     | `/api/awk`                   | Offene Anwesenheitskontrollen und Anlässe (`filter=all`: auch erfasste) |
| GET     | `/api/js/offers/{id}/check`  | Abschluss prüfen: je Kurs fehlende und ungültige Kontrollen, Personen ohne J+S-Nummer |
| GET     | `/api/js/offers/{id}/courses/{teamId}/attendance.csv` | AWK-Import der NDS; `409`, solange etwas fehlt |
| GET     | `/api/js/offers/{id}/courses/{teamId}/activities.csv` | Aktivitätenimport der NDS (nur Aktivitäten mit Anwesenden); `409`, solange Kontrollen fehlen oder ungültig sind |
| GET     | `/api/js/offers/{id}/courses/{teamId}/persons.csv` | Personenimport der NDS; `409`, wenn Pflichtangaben fehlen |
| POST    | `/api/js/offers/{id}/close`, `…/reopen` | Abschliessen (nur angemeldete) bzw. wieder öffnen (Protokolleintrag `js_reopened`) |
| GET, PUT | `/api/js/persons/{id}`      | Person eines Kursteams (Name, Geburtsdatum, Adresse, Kontakt, AHV-, J+S-Nummer); änderbar nur `ahvNumber`, `jsNumber`, `sex`, `nationality`, `motherTongue`; sonst `403` |

Fehler kommen als `{"error": "…"}`, Validierungsfehler zusätzlich mit
`{"errors": [{"field": "birthDate", "message": "…"}]}` und Status 422.

## Sensible Daten und Kinderprofile
`GET /me/profile` liefert `sensitive` nur verdeckt (oder `null`, wenn die Person kein Teammitglied ist).

| Endpunkt | Zweck |
|---|---|
| `POST /me/confirm/options` | Optionen für die Bestätigung mit Passkey |
| `POST /me/sensitive` | Werte anzeigen: `currentPassword` oder `credential` (oder frische Anmeldung), `childId` für ein Kind; Antwort `values`, `token` |
| `PUT /me/sensitive` | Speichern mit `token` (5 Minuten), `childId`, `ahvNumber`, `sex`, `nationality`, `motherTongue` |
| `GET /me/children/{id}/profile` | Profil eines minderjährigen Kindes (403, wenn nicht berechtigt) |
| `PUT /me/children/{id}/profile` | Personalien des Kindes, mit `currentPassword` der erziehungsberechtigten Person |

Änderungen stehen im Protokoll mit `kind` = `sensitive_changed` (nur Feldnamen).

## Bestätigung von Erziehungsberechtigten
Verknüpft jemand ohne Admin- oder Geschäftsstellen-Rolle (Coach) eine erziehungsberechtigte Person, oder verknüpft sich jemand selbst, ist die Verknüpfung unbestätigt: An- und Abmelden geht, Profil und sensible Daten des Kindes nicht (403), und es gehen keine Mails über Profiländerungen an diese Person.

`POST /persons/{id}/guardians/{guardianId}/confirm` (Admin, Geschäftsstelle; nicht für sich selbst). `GET /persons/{id}` liefert dazu `unconfirmedGuardianIds`. Protokoll: `guardian_linked`, `guardian_confirmed` (Detail: Name der erziehungsberechtigten Person). Importe gelten als bestätigt und werden nicht protokolliert.

## Termine durch die J+S Koordination
`POST /teams/{id}/events`, `PATCH /events/{id}`, `POST /events/{id}/cancel` und `DELETE /events/{id}` stehen für Trainings und Matches ausser den Coaches des Teams auch `js_coordinator` und `admin` offen, wenn das Team zu einem nicht abgeschlossenen J+S-Angebot gehört. `GET /teams/{id}/events` liefert `canEdit`.

Trainings und Matches dürfen mit vergangenem Datum erfasst werden, ausser der Tag liegt in einem abgeschlossenen J+S-Angebot des Teams (422). Anlässe einer Gruppe nicht. Vergangene Termine lassen sich nicht ändern oder absagen. `DELETE /events/{id}` löscht ein vergangenes Training oder Match samt An- und Abmeldungen (nur diesen Termin, `scope` wird ignoriert), ausser die AWK ist bestätigt oder das Angebot abgeschlossen (409).

Die Anwesenheitskontrolle (`/awk`, `/events/{id}/participations`, `/events/{id}/awk`, `/events/{id}/training-day`) steht für die Teams der J+S-Angebote auch der Rolle `office` offen, wie `js_coordinator` und `admin` (ohne Abmeldegründe von Trainings und Matches).
