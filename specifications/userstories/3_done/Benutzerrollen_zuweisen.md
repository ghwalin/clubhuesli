---
name: Benutzerrollen zuweisen
about: Rollen (Admin, Coach, Spielerin, Eltern/Helfer, Geschäftsstelle, Helferkoordinatorin) Personen zuweisen
title: "[Story] Benutzerrollen_zuweisen"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (17.12.2026):** Abgeschlossen (alle Szenarien umgesetzt oder entfallen).
>
> **Status (Sprint 2):** In Arbeit. Umgesetzt und getestet sind die Szenarien 1, 2, 5–8 und 11–15 mit den Rollen Admin und Geschäftsstelle (`tests/behat/features/rollen.feature`, `tests/behat/ui/rollen.feature`, `tests/unit/AccountApiTest.php`). Neu in Sprint 2 und umgesetzt: die Rolle **Coach** (Szenarien 3 und 3a) und der Basiszugang ohne Rolle (Szenario 5, angepasst), getestet in `tests/behat/features/rollen.feature` und `tests/unit/AccountApiTest.php`. Neu in Sprint 4: die Rolle **Helferkoordinatorin** lässt sich zuweisen (Szenario 4a, umgesetzt und getestet in `tests/behat/features/rollen.feature` und `tests/unit/UserTest.php`); die Sicht auf Name, E-Mail, Telefon und Alter aller Mitglieder ist umgesetzt (Tab «Mitglieder», `tests/behat/features/rollen.feature`, `tests/behat/ui/helfer_mitglieder.feature`). Szenario 4 entfällt (Spielerin und Eltern/Helfer sind keine Rollen), Szenario 9 (Rollen anzeigen und filtern) ist umgesetzt; Szenario 10 (Verlauf der Rollenänderungen) ist zurückgestellt.

> **Änderung (26.12.2026):** Die Geschäftsstelle vergibt und entzieht neu die Rollen **Coach** und **Helferkoordinatorin** (Tab «Rollen»). Die Rollen Admin und Geschäftsstelle, Konto (aktiv, Passwort, Microsoft-Verknüpfung), Zugang zurücksetzen, die Spalte «Rollen» und das Protokoll bleiben Admins vorbehalten. Wo unten «nur Admins» steht, gilt diese Ausnahme.

## 📖 User Story

**Als** Admin
**möchte ich** Personen Rollen zuweisen und wieder entziehen,
**damit** jede Person genau die Daten sehen und die Funktionen nutzen kann, die sie für ihre Aufgabe im Club braucht.

## 🧭 Kontext & Hintergrund

Die Berechtigungen hängen an der Rolle (siehe `Clubadmin.md`): Admin, Coach, Geschäftsstelle und Helferkoordinatorin. **Spielerin ist keine Rolle:** Sie ergibt sich aus der Teammitgliedschaft (`membership.role = 'PLAYER'`) in der aktuellen Saison. **Eltern, Freunde, Partner und Geschwister sind keine Rolle:** Für die Helfereinsätze sind sie einfach Benutzer (Basiszugang); ob jemand für ein Kind handeln darf, ergibt sich aus der Erziehungsberechtigung, nicht aus einer Rolle. Helfereinsätze dürfen alle Benutzer zu Gunsten **jeder** Spielerin leisten. Coach-Rechte gelten nur für das eigene Team. Die Helferkoordinatorin plant die Helfereinsätze (Epic [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md)); ihre Rechte gelten clubweit und brauchen keinen Team- oder Personenbezug. Die Geschäftsstelle hat bei den Helfereinsätzen keine besonderen Rechte und wird wie ein normaler Benutzer behandelt. Ohne eine saubere Zuweisung bleiben die Rechte unklar oder zu weit gefasst. Das Backend wertet die Rollen bei jeder Anfrage aus (siehe [Story] Benutzer_authentifizieren).

**Jede natürliche Person ist ein potenzieller Benutzer, und eine Person kann mehrere Rollen haben.** Die Rollen stehen in der Tabelle `person_role` (eine Zeile pro Person und Rolle). Das **Konto** entsteht mit dem Passwort (Einladungslink) oder der Microsoft-Verknüpfung, nicht erst mit einer Rolle: Ein Konto **ohne** Rolle kann sich anmelden, bearbeitet die eigenen Personalien und sieht seine Gruppenzuordnungen nur lesend (Basiszugang, siehe [Story] Benutzer_authentifizieren, Szenario 12). Die Rollen steuern alles darüber hinaus. Im Personenformular gibt es für Admins den Tab **«Rollen»**; die Geschäftsstelle sieht ihn nicht. **Nur Admins sehen und ändern Rollen.**

Umgesetzt sind die Rollen **Admin** und **Geschäftsstelle**. **Neu in Sprint 2 kommt die Rolle Coach** (Trainer) dazu: Das Enum `person_role.role` wird um `coach` erweitert. Der **Team-Bezug** steht nicht in `person_role`, sondern ergibt sich aus den Teamzuordnungen der Person (`membership.role = 'COACH'` in der aktuellen Saison, siehe [Story] Mitglied_einem_Team_zuordnen); Coach-Rechte gelten nur für diese Teams. Die **Helferkoordinatorin** (ohne Bezug, `helper_coordinator`) folgt mit den Helfereinsätzen in Sprint 4. Spielerin und Eltern/Helfer werden **nicht** als Rollen umgesetzt.

Mit der Rolle Coach kommt eine Berechtigung dazu: **Trainer dürfen Personen erfassen** und sehen deren Einladungslink (siehe [Story] [Konto_per_Einladung_aktivieren](../3_done/Konto_per_Einladung_aktivieren.md) und [Story] [Natürliche_Personen_verwalten](../3_done/Natürliche_Personen_verwalten.md), Szenario 14). Das Passwort setzt nicht mehr der Admin, sondern die Person selbst über den Einladungslink; Szenario 12 bleibt als Support-Fall.

- Epic: Benutzerverwaltung & Berechtigungen
- Verwandte Stories:
  - [Story] Benutzer_authentifizieren
  - [Story] Passkey_und_Passwort_verwalten
  - [Story] [Konto_per_Einladung_aktivieren](../3_done/Konto_per_Einladung_aktivieren.md)
  - [Story] Eigenes_Profil_bearbeiten
  - [Story] Mitglied_einem_Team_zuordnen
  - [Story] Teammitglieder_verwalten
  - [Epic] [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md) (Rolle Helferkoordinatorin)

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Rolle zuweisen
    - **Gegeben** ich bin als Admin angemeldet und öffne eine natürliche Person (Tab «Rollen»),
    - **Wenn** ich eine Rolle auswähle und speichere,
    - **Dann** besitzt die Person die Rolle und hat bei der nächsten Anfrage die zugehörigen Berechtigungen. Dabei kann ich das Passwort der Person setzen.

- [x] **Szenario 2:** Mehrere Rollen
    - **Gegeben** eine Person hat bereits eine Rolle,
    - **Wenn** ich eine weitere Rolle zuweise (z. B. Admin und Geschäftsstelle),
    - **Dann** gelten die Berechtigungen aller Rollen zusammen. Es gibt weiterhin nur einen Personen-Datensatz.

- [x] **Szenario 3:** Rolle Coach *(neu in Sprint 2)*
    - **Gegeben** ich bin als Admin angemeldet und öffne eine natürliche Person (Tab «Rollen»),
    - **Wenn** ich ihr die Rolle «Coach» zuweise,
    - **Dann** ist die Rolle gespeichert und die Person darf Personen **mit Zuordnung zu einem ihrer Teams** erfassen und einladen (siehe [Story] Konto_per_Einladung_aktivieren, Szenario 7) sowie Name, Kontaktangaben (E-Mail, Telefon, Adresse), Geburtsdatum und Teamzuordnung der Personen **ihrer eigenen Teams** sehen und ändern, dazu Termine und Teilnahmen ihrer Teams. Personennummer, AHV- und J+S-Nummer, Notiz, Einwilligung Foto und Rollen bleiben ihr verborgen. Die Teams ergeben sich aus den Teamzuordnungen der Person (`membership.role = 'COACH'`, aktuelle Saison), es gibt kein zusätzliches Feld.

- [x] **Szenario 3a:** Coach ohne Teamzuordnung *(neu in Sprint 2)*
    - **Gegeben** die Person ist in der aktuellen Saison in keinem Team als Coach zugeordnet,
    - **Wenn** ich ihr die Rolle «Coach» zuweisen will,
    - **Dann** wird nicht gespeichert und ich sehe die Meldung «Für die Rolle Coach braucht die Person mindestens eine Teamzuordnung als Coach». Fällt die letzte Teamzuordnung später weg, hat die Rolle keine Wirkung mehr: Die Person sieht keine Personen und Termine mehr und kann auch keine Personen erfassen.

- [x] **Szenario 4:** Spielerin und Eltern/Helfer sind keine Rollen *(entfallen, Entscheid Sprint 4)*
    - **Gegeben** eine Person ist in der aktuellen Saison Teammitglied mit der Rolle Spielerin, oder sie ist Elternteil, Freund, Partner oder Geschwister einer Spielerin,
    - **Wenn** ich im Tab «Rollen» nach diesen Rollen suche,
    - **Dann** gibt es sie nicht: Die Spielerin ergibt sich aus der Teammitgliedschaft, Eltern und Freunde sind Benutzer mit Basiszugang. Dieser umfasst Helfereinsätze anzeigen und anmelden; die **Gutschrift** ist nicht eingeschränkt, Einsätze können zu Gunsten **jeder** Spielerin geleistet werden (siehe [Für einen Einsatz anmelden](../3_done/Fuer_Einsatz_anmelden.md)). Wer für ein Kind handeln darf, ergibt sich aus der Erziehungsberechtigung.

- [x] **Szenario 4a:** Helferkoordinatorin zuweisen *(Sprint 4; die Sicht auf die Mitgliederdaten ist der Tab «Mitglieder» unter Helfereinsätze, `GET /helper/members`; angezeigt werden die Teammitglieder mit Pflichteinsätzen, per Checkbox auch alle Aktivmitglieder)*
    - **Gegeben** ich weise einer Person die Rolle «Helferkoordinatorin» zu,
    - **Wenn** ich speichere, ohne ein Team oder eine Spielerin auszuwählen,
    - **Dann** wird die Rolle gespeichert — sie braucht keinen Bezug — und die Person darf Einsatzarten, Anlassarten, Anlässe und Pflichteinsätze pflegen sowie Ausschreibungen versenden. Mehrere Personen können die Rolle gleichzeitig haben; die Geschäftsstelle hat diese Rechte nicht,
    - **Und** sie sieht von **allen Mitgliedern** Name, E-Mail und Telefon sowie das **Alter** (berechnet, für altersabhängige Helfereinsätze), aber keine weiteren Personalien (Adresse, Geburtsdatum, Personennummer, AHV- und J+S-Nummer, Notiz, Einwilligung Foto).

- [x] **Szenario 5:** Rolle entziehen *(angepasst in Sprint 2: das Konto bleibt bestehen)*
    - **Gegeben** eine Person besitzt eine oder mehrere Rollen,
    - **Wenn** ich eine Rolle entziehe,
    - **Dann** verliert die Person die Berechtigungen dieser Rolle; die anderen Rollen, das Passwort und die Microsoft-Verknüpfung bleiben. Entziehe ich die **letzte** Rolle, behält die Person ihren **Basiszugang** (anmelden, eigene Personalien bearbeiten, Gruppenzuordnungen lesen). Soll sie sich gar nicht mehr anmelden können, wird das Konto auf «inaktiv» gesetzt (Szenario 11). *(Bisher wurden mit der letzten Rolle Passwort und Microsoft-Verknüpfung gelöscht.)*

- [x] **Szenario 6:** Letzten Admin schützen
    - **Gegeben** es gibt nur einen aktiven Admin im System,
    - **Wenn** ich ihm die Admin-Rolle entziehen, das Konto entfernen oder ihn sperren möchte,
    - **Dann** wird das verhindert und ich erhalte den Hinweis «Es muss mindestens ein aktiver Admin bleiben».

- [x] **Szenario 7:** Rollen nur durch Admin
    - **Gegeben** ich bin in der Geschäftsstelle, aber kein Admin,
    - **Wenn** ich im Tab «Rollen» Rollen zuweisen möchte,
    - **Dann** werden mir nur «Coach» und «Helferkoordinatorin» angeboten; die Rolle «Admin» oder «Geschäftsstelle» und Änderungen am Konto lehnt das Backend ab (`403 Forbidden`), vorhandene Rollen dieser Art bleiben erhalten.

- [x] **Szenario 8:** Keine Rechte zum Zuweisen
    - **Gegeben** ich bin nicht angemeldet oder habe keine passende Rolle (z. B. Coach, Spielerin, Helfer),
    - **Wenn** ich die Rollenverwaltung aufrufe oder die API anspreche,
    - **Dann** erhalte ich keinen Zugriff (`401 Unauthorized` ohne Anmeldung, sonst `403 Forbidden`).

- [x] **Szenario 9:** Rollen pro Person anzeigen und filtern
    - **Gegeben** ich bin als Admin angemeldet,
    - **Wenn** ich eine Person öffne oder die Personenliste nach Rolle filtere,
    - **Dann** sehe ich die aktuellen Rollen (und bei Coach/Helfer die zugehörigen Teams bzw. Spielerinnen). *(Umgesetzt: Tab «Rollen» der Person und Spalte «Rollen» mit Filter in der Personenliste, nur für Admins; `GET /persons?rolle=`.)*

- [x] **Szenario 10:** Änderungen nachvollziehen *(Entscheid 17.12.2026: zusammengelegt mit dem Protokoll in [Benutzer_authentifizieren](../3_done/Benutzer_authentifizieren.md), Szenario 14; umgesetzt, `tests/behat/features/protokoll.feature`; angezeigt wird das Protokoll gesamthaft unter «Protokoll», nicht pro Person)*
    - **Gegeben** eine Rolle wurde zugewiesen oder entzogen,
    - **Wenn** ich den Verlauf der Person öffne,
    - **Dann** sehe ich, wer wann welche Änderung vorgenommen hat,
    - **Und** die Rollenänderungen stehen im selben Protokoll wie die Anmeldungen (Tabelle `audit_log`), nur für Admin sichtbar und 90 Tage aufbewahrt.

- [x] **Szenario 11:** Konto sperren und freigeben
    - **Gegeben** eine Person hat ein Konto,
    - **Wenn** ich das Konto auf «inaktiv» setze,
    - **Dann** kann sie sich nicht mehr anmelden; setze ich es wieder auf «aktiv», funktioniert die Anmeldung wieder. Rollen und Passwort bleiben erhalten.

- [x] **Szenario 12:** Passwort setzen und ändern *(Support-Fall; normalerweise legt die Person ihr Passwort über den Einladungslink an, siehe [Story] [Konto_per_Einladung_aktivieren](../3_done/Konto_per_Einladung_aktivieren.md))*
    - **Gegeben** ich bearbeite die Rollen einer Person,
    - **Wenn** ich ein Passwort eingebe (mindestens 12 Zeichen),
    - **Dann** wird es gespeichert (gehasht) und die Person kann sich damit anmelden; bleibt das Feld leer, bleibt das bisherige Passwort. Ein zu kurzes Passwort wird abgelehnt. Ohne Passwort ist nur die Anmeldung mit Microsoft möglich.

- [x] **Szenario 13:** Konto braucht eine E-Mail-Adresse
    - **Gegeben** eine Person hat keine E-Mail-Adresse (z. B. ein minderjähriges Teammitglied),
    - **Wenn** ich ihr eine Rolle zuweisen will,
    - **Dann** wird nicht gespeichert und ich sehe die Meldung «Für ein Konto ist eine E-Mail-Adresse bei der Person nötig».

- [x] **Szenario 14:** Nur natürliche Personen
    - **Gegeben** «Jensen AG» ist eine juristische Person,
    - **Wenn** ich ihr eine Rolle zuweisen will,
    - **Dann** wird der Tab «Rollen» nicht angeboten und das Backend lehnt die Anfrage mit «Nur natürliche Personen können ein Konto haben» ab.

- [x] **Szenario 15:** Microsoft-Verknüpfung lösen
    - **Gegeben** das Konto ist mit einem Microsoft-Konto verknüpft,
    - **Wenn** ich die Verknüpfung löse,
    - **Dann** wird beim nächsten Microsoft-Login das Konto wieder über die E-Mail-Adresse zugeordnet.

> **Ergänzung (2026-12-28):** Neu gibt es die Rolle **J+S Koordination** (`js_coordinator`). Nur Admins vergeben sie. Sie darf die AHV-Nummer sehen und erfassen, die Anmeldung läuft wie bei Admin und Geschäftsstelle. Die Ansichten dazu folgen mit den Stories [J+S Anmeldung](JS_Anmeldung.md), [Anwesenheitskontrolle](JS_Anwesenheitskontrolle.md) und [Abschluss](JS_Abschluss.md).

## 🗂️ Datenanforderungen / Attribute

**Rolle einer Person (`person_role`)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `personId` | UUID | ja | Person, die die Rolle erhält (Fremdschlüssel auf `person`, wird mit der Person gelöscht) |
| `role` | Enum (`admin`, `office`, `coach`) | ja | Primärschlüssel zusammen mit `personId`: eine Rolle pro Person höchstens einmal. `coach` kommt mit Sprint 2 dazu |

Geplante Erweiterung des Enums: `player`, `helper`, `helper_coordinator`.

Die Rolle `coach` braucht **kein** zusätzliches Feld: Die Teams ergeben sich aus `membership` (`role = 'COACH'`, aktuelle Saison). Die Rollen `spielerin` und `helfer` (mit `bezugPersonId`, `gueltigVon`/`gueltigBis` und Soft-Delete für den Verlauf) kommen mit den Szenarien 4 und 10 dazu. Die Rolle `helper_coordinator` (Szenario 4a) braucht **keinen** Bezug und kommt ohne Zusatzfelder aus. Passwort, Status (`active`) und Microsoft-Verknüpfung (`externalId`) gehören zum Konto und stehen in `person` (siehe [Story] Benutzer_authentifizieren).

## 🛠️ Technische Hinweise

- **Berechtigungsprüfung:** Im Backend bei jedem Request, nicht nur im UI. Berechtigt ist, wer **mindestens eine** passende Rolle hat. Die Rollen werden aus der Datenbank gelesen. Coach-Rechte immer zusätzlich gegen die Teams der Person prüfen (`membership.role = 'COACH'`, aktuelle Saison).
- **Konto ohne Rolle:** `HAS_ACCOUNT` in `src/Dao/UserDao.php` prüft heute, ob eine Zeile in `person_role` besteht. Neu hat ein Konto, wer `password_hash` oder `external_id` gesetzt hat — unabhängig von den Rollen. Das Entziehen der letzten Rolle darf diese Spalten nicht mehr leeren.
- **Rolle «Spielerin»:** Nach Möglichkeit aus der Teamzugehörigkeit ableiten (siehe [Story] Mitglied_einem_Team_zuordnen), statt doppelt zu pflegen.
- **Rolle «Helferkoordinatorin»:** Eine clubweite Funktionsrolle ohne Team- oder Personenbezug. Admin und Geschäftsstelle haben dieselben Rechte; die Prüfung lautet deshalb «Admin **oder** Geschäftsstelle **oder** Helferkoordinatorin». Die Rolle ist unabhängig von der Gruppe «Funktionärin» (Gruppen steuern keine Berechtigungen).
- **Einladung statt gesetztem Passwort:** Neu erfasste Personen erhalten einen Einladungslink (48 Stunden gültig) und legen ihr Passwort selbst an. Ein Passwort ohne Rolle genügt zur Anmeldung (Basiszugang, Szenario 12 in Benutzer_authentifizieren): `HAS_ACCOUNT` in `UserDao` prüft `password_hash` oder `external_id` unabhängig von den Rollen (geprüft 17.12.2026).
- **Eskalationsschutz:** Nur Admins sehen und ändern Rollen. Der letzte aktive Admin kann nicht entfernt, herabgestuft oder gesperrt werden.
- **Eltern/Kinder:** «Für ein Kind handeln» ist keine Rolle, sondern eine Prüfung auf Basis der Erziehungsberechtigung (siehe [Story] Benutzer_authentifizieren).
- **API (Stand Sprint 2):**
  - `GET /persons/{id}/account`: Konto und Rollen der Person sowie die verfügbaren Rollen (nur Admin)
  - `PUT /persons/{id}/account`: Body `roles` (Liste aus `admin`, `office`, `coach`; **leer = keine Rolle, das Konto bleibt** mit Basiszugang), `active`, `password` (leer = unverändert), `unlinkMicrosoft` (nur Admin); später zusätzlich `player`, `helper`, `helper_coordinator`
  - `GET /persons?rolle=` (nur Admin; Szenario 9)
- **Audit:** Rollenzuweisung und -entzug in `audit_log` protokollieren (wer, wann, welche Person, welche Rolle), gemeinsam mit dem Anmeldeprotokoll aus Benutzer_authentifizieren (Szenario 14). Aufbewahrung 90 Tage.

## ❓ Offene Fragen

- [x] Darf die Geschäftsstelle Rollen zuweisen? → Nur «Coach» und «Helferkoordinatorin» (Entscheid 26.12.2026).
- [x] Kann eine Person mehrere Rollen haben? → Ja (Tabelle `person_role`).
- [x] Sollen Coach-Rollen automatisch mit Saisonende ablaufen? → **Nein, die Rolle bleibt.** Die Teamrechte ergeben sich aus der Coach-Zuordnung in der aktuellen Saison; ohne sie hat die Person keine Teamrechte (wie umgesetzt).
- [x] Soll die Rolle «Spielerin» automatisch aus der Teamzugehörigkeit abgeleitet werden? → **Ja, abgeleitet, es gibt keine Rolle `player` in `person_role`.** Wer in der aktuellen Saison einem Team als Spieler/in zugeordnet ist, hat die Spielerrechte (wie bei «Meine Termine»). Die Rolle «Spielerin» wird also nirgends zugewiesen; im Rollenüberblick und im Tab «Rollen» erscheint sie nicht.
- [x] Wie wird die Beziehung Eltern ↔ Kind bei mehreren Kindern oder getrennten Eltern abgebildet? → **In der eigenen Story [Eltern_und_Kinder_verknüpfen](Eltern_und_Kinder_verknüpfen.md).** Szenario 4 ist entfallen (Eltern sind keine Rolle).
- [x] Braucht es einen Co-Coach oder Assistenz-Coach mit eingeschränkten Rechten? → **Nein.** Es gibt nur die Rolle Coach; mehrere Coaches pro Team haben dieselben Rechte.
- [x] Darf die Helferkoordinatorin auch Personendaten (z. B. Telefonnummern aller Spielerinnen) sehen, oder nur die Kontaktangaben der angemeldeten Helfer? → **Ja, die Kontaktangaben aller Mitglieder** (Name, E-Mail, Telefon) **und zusätzlich das Alter**, weil es für einige Helfereinsätze relevant ist. Alle weiteren Personalien (Adresse, Geburtsdatum, Personennummer, AHV- und J+S-Nummer, Notiz, Einwilligung Foto) bleiben ihr verborgen. Das Alter wird berechnet und angezeigt, das Geburtsdatum nicht.
- [x] Wird die zugewiesene Person über die neue Rolle benachrichtigt? → **Nein, vorerst nicht.** Die Rolle gilt ab der nächsten Anfrage. Eine Mitteilung kann mit den Benachrichtigungen (späterer Sprint) folgen.
- [x] Welche Rechte hat ein Trainer über das Erfassen von Personen hinaus (nur eigene Teams, welche Felder)? → **Nur eigene Teams.** Trainer sehen und ändern **Name, Kontaktangaben (E-Mail, Telefon, Adresse), Geburtsdatum und Teamzuordnung** der Personen ihrer Teams sowie Termine und Teilnahmen ihrer Teams. **Nicht** zugänglich sind Personennummer, AHV- und J+S-Nummer, Notiz, Einwilligung Foto und die Rollen (nur Admin). Noch nicht umgesetzt.
- [x] Darf ein Coach eine Person erfassen, die (noch) keinem seiner Teams zugeordnet ist? → **Ja, aber nur mit Zuordnung zu einem seiner Teams.** Beim Erfassen ordnet der Coach die Person einem seiner Teams zu; eine Person ganz ohne Team kann er nicht anlegen. Danach gehört sie zu seinem Zuständigkeitsbereich (siehe Rechte oben).
