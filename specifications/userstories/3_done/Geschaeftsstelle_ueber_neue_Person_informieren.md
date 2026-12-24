---
name: Geschäftsstelle über neue Person informieren
about: Die Geschäftsstelle erhält eine E-Mail, wenn jemand anderes eine Person erfasst, inklusive der Angabe zur Lizenz
title: "[Story] Geschaeftsstelle_ueber_neue_Person_informieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---
> **Status (Sprint 3):** Umgesetzt und getestet (`tests/behat/features/lizenz.feature`): alle Szenarien 1 bis 10. Der Versand läuft über die Warteschlange `person_notification` und den Cron-Job `php bin/notify.php` (z. B. alle 5 Minuten); Versand mit PHP `mail()` und `mail_from` aus der Konfiguration (`src/Mail/PhpMailTransport.php`), austauschbar über `MailTransport`. Datenbank: `database/migrate_license.sql`. API: `GET /lizenzen?offen=1|0`, `POST /persons/{id}/lizenz/beantragt`; im Erfassen-Formular `teamRole` (Spielerin/Coach) und `lizenz`. Ohne `teamRole` (ältere Clients, Import) wird keine Lizenz verlangt; ein Coach erfasst immer Spielerinnen, also immer mit Lizenz. Die Oberfläche (Formularfelder, Ansicht «Offene Lizenzen») ist im Browser umgesetzt, aber nicht automatisch geprüft.

## 📖 User Story

**Als** Mitarbeitende/r der Geschäftsstelle
**möchte ich** per E-Mail informiert werden, wenn jemand anderes (z. B. ein Coach) eine neue Person erfasst, samt der Angabe, welche Lizenz die Person braucht,
**damit** ich die Person prüfen und ergänzen sowie die Lizenz (Neue Lizenz, Transfer, Doppelte Spielberechtigung) rechtzeitig beim Verband beantragen kann.

## 🧭 Kontext & Hintergrund

Seit Sprint 2 dürfen auch Coaches Personen erfassen und einladen (siehe [Story] Natürliche_Personen_verwalten, Szenario 14). Die Geschäftsstelle erfährt davon heute nur zufällig und weiss nicht, ob für die Person eine Lizenz beantragt werden muss. Mit dieser Story entstehen zwei Dinge:

1. **Information:** Erfasst jemand ausser der Geschäftsstelle eine Person, erhält die Geschäftsstelle eine E-Mail.
2. **Lizenzangabe:** Wird eine Person als Spielerin erfasst, gibt es die zusätzliche Pflichtoption «Lizenz» mit den Werten «Neue Lizenz», «Transfer», «Doppelte Spielberechtigung» und «Keine Lizenz». Die Angabe wird in der Mail an die Geschäftsstelle übermittelt und an der Person gespeichert.

Die Story braucht den **E-Mail-Versand** (Sprint 3 stellt Benachrichtigungen zurück). Er wird mit der Story «Terminerinnerungen_per_Mail» eingeführt; bis dahin lässt sich nur die Lizenzangabe erfassen und anzeigen.

- Epic: Stammdaten verwalten
- Verwandte Stories:
  - [Story] Natürliche_Personen_verwalten (Erfassen, Szenario 14 Trainer)
  - [Story] Konto_per_Einladung_aktivieren (Erfassen durch Coach, Einladungslink)
  - [Story] Benutzerrollen_zuweisen (Rollen Admin, Geschäftsstelle, Coach)
  - [Story] Terminerinnerungen_per_Mail (E-Mail-Versand, Cron, Protokoll)

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Geschäftsstelle wird informiert
    - **Gegeben** ich bin als Coach oder Admin (ohne Rolle Geschäftsstelle) angemeldet,
    - **Wenn** ich eine neue Person erfasse und speichere,
    - **Dann** erhalten alle Personen mit der Rolle Geschäftsstelle eine E-Mail mit Name, Team, erfassender Person, Zeitpunkt, Lizenzangabe (bei Spielerinnen) und einem Link zur Person; das Geburtsdatum steht nicht in der Mail.

- [x] **Szenario 2:** Erfasst die Geschäftsstelle selbst
    - **Gegeben** ich habe die Rolle Geschäftsstelle (auch zusammen mit der Rolle Admin),
    - **Wenn** ich eine neue Person erfasse,
    - **Dann** wird keine E-Mail verschickt.

- [x] **Szenario 3:** Lizenz wählen (Pflicht, ohne Vorauswahl)
    - **Gegeben** ich erfasse eine neue Person und wähle «Teammitglied», danach «Spielerin» (statt «Coach»),
    - **Wenn** ich das Formular ausfülle,
    - **Dann** erscheint die Option «Lizenz» mit «Neue Lizenz», «Transfer», «Doppelte Spielberechtigung» und «Keine Lizenz», ohne Vorauswahl,
    - **Und** ohne Auswahl wird nicht gespeichert und die fehlende Angabe wird markiert.

- [x] **Szenario 4:** Lizenz in der Mail
    - **Gegeben** ich habe bei der Spielerin «Transfer» gewählt,
    - **Wenn** die Person gespeichert wird,
    - **Dann** steht in der E-Mail «Lizenz: Transfer» (analog für die anderen Werte),
    - **Und** die Angabe ist an der Person gespeichert und für Admin und Geschäftsstelle sichtbar.

- [x] **Szenario 5:** Lizenz nur für Spielerinnen
    - **Gegeben** ich erfasse eine Person, die kein Teammitglied ist (Erziehungsberechtigte, Helfer, Passiv- oder Ehrenmitglied) oder als Teammitglied «Coach» wähle,
    - **Wenn** ich das Formular ausfülle,
    - **Dann** wird die Option «Lizenz» nicht angezeigt,
    - **Und** die Mail an die Geschäftsstelle enthält keine Lizenzangabe.

- [x] **Szenario 6:** E-Mail kann nicht verschickt werden
    - **Gegeben** der E-Mail-Versand ist gestört, niemand hat die Rolle Geschäftsstelle oder keine Empfängerin hat eine E-Mail-Adresse,
    - **Wenn** eine Person erfasst wird,
    - **Dann** wird die Person trotzdem gespeichert,
    - **Und** der Fehler wird protokolliert und der Versand später wiederholt (die Benachrichtigung geht nicht verloren).

- [x] **Szenario 7:** Keine doppelte Mail
    - **Gegeben** für eine Person wurde die Geschäftsstelle bereits informiert,
    - **Wenn** die Person später bearbeitet wird oder der Versand erneut läuft,
    - **Dann** wird dieselbe Mail nicht noch einmal verschickt.

- [x] **Szenario 8:** Lizenz nach dem Erfassen ändern oder nachtragen
    - **Gegeben** eine Spielerin ist erfasst (auch eine, die vor dieser Story erfasst wurde und noch «nicht angegeben» hat),
    - **Wenn** Admin oder Geschäftsstelle die Lizenzangabe ändern oder nachtragen,
    - **Dann** wird sie gespeichert; die erfassende Person (Coach) kann sie nach dem Speichern nicht mehr ändern,
    - **Und** es wird keine Mail verschickt.

- [x] **Szenario 9:** Mail enthält keine sensiblen Daten
    - **Gegeben** eine Person wird erfasst,
    - **Wenn** die Mail erzeugt wird,
    - **Dann** enthält sie weder Geburtsdatum noch AHV-Nummer, interne Notiz oder Einladungslink; die Details sieht die Geschäftsstelle in der Anwendung.

- [x] **Szenario 10:** Ansicht «Offene Lizenzen» mit Erledigt-Markierung
    - **Gegeben** ich bin als Admin oder Geschäftsstelle angemeldet,
    - **Wenn** ich die Ansicht «Offene Lizenzen» öffne,
    - **Dann** sehe ich die Spielerinnen mit Lizenz «Neue Lizenz», «Transfer» oder «Doppelte Spielberechtigung», die noch nicht erledigt sind (mit Name, Team, Lizenzart, erfassender Person, Datum),
    - **Und** ich kann eine Spielerin als «beantragt» markieren; sie verschwindet dann aus der offenen Liste und bleibt mit Datum und bearbeitender Person nachvollziehbar,
    - **Und** «Keine Lizenz» und «nicht angegeben» erscheinen nicht in der offenen Liste,
    - **Und** Coaches sehen diese Ansicht nicht.

- [x] **Szenario 11:** Lizenz erteilt
    - **Gegeben** eine Lizenz ist als «beantragt» markiert,
    - **Wenn** Admin oder Geschäftsstelle bei «Bereits beantragt» auf «Lizenz erteilt» klickt,
    - **Dann** hat die Spielerin den Status «Lizenz aktiv» und erscheint nicht mehr in der Ansicht.
    - «Lizenz aktiv» lässt sich auch beim Bearbeiten einer Person wählen; wird danach wieder eine antragspflichtige Lizenz gewählt, ist sie erneut offen.

## 🗂️ Datenanforderungen / Attribute

**Erweiterung Person (nur Spielerinnen)**

| Attribut | Typ | Pflicht | Validierung / Regeln | Beispiel |
|---|---|---|---|---|
| `lizenz` | Enum (`neue_lizenz`, `transfer`, `doppelte_spielberechtigung`, `keine_lizenz`, `lizenz_aktiv`), NULL erlaubt | beim Erfassen einer Spielerin ja | keine Vorauswahl, kein Standardwert; bei bestehenden Spielerinnen leer («nicht angegeben»); Änderung nach dem Erfassen nur durch Admin und Geschäftsstelle | Transfer |
| `lizenz_beantragt_am` | DateTime | nein | gesetzt, wenn als «beantragt» markiert (Szenario 10); leer = offen | 2026-12-15 10:30 |
| `lizenz_bearbeitet_von` | UUID | nein | Person, die als «beantragt» markiert hat | – |

Anzeige: «Neue Lizenz», «Transfer», «Doppelte Spielberechtigung», «Keine Lizenz», «Lizenz aktiv» (nicht beim Erfassen), «nicht angegeben».

**Empfänger:** Alle Personen mit der Rolle Geschäftsstelle (`person_role.role = 'office'`), an ihre E-Mail-Adresse bzw. Kontakt-E-Mail. Es gibt keine Sammeladresse und keine eigene Einstellung.

**Protokoll (Erweiterung `event_notification` oder eigene Tabelle)**: pro erfasster Person ein Eintrag mit `person_id`, `kind = 'PERSON_CREATED'`, `sent_at`, damit nichts doppelt verschickt wird (Szenario 7).

## 🛠️ Technische Hinweise

- **Auslösung:** Im `PersonController` (bzw. `PersonService`) nach dem erfolgreichen Speichern, aber ausserhalb der Transaktion. Fehler beim Versand dürfen das Erfassen nie verhindern (Szenario 6).
- **Asynchron:** Die Mail über eine Warteschlange bzw. den Cron-Job (`bin/notify.php`) versenden, damit das Erfassen schnell bleibt und fehlgeschlagene Mails wiederholt werden können.
- **Versand:** Gemeinsame Versandfunktion mit der Story «Terminerinnerungen_per_Mail» (`symfony/mailer` oder PHPMailer, SPF/DKIM/DMARC).
- **Rolle der erfassenden Person:** Die Mail wird für alle Rollen ausser Geschäftsstelle ausgelöst. Ist die erfassende Person Admin **und** Geschäftsstelle, gilt sie als Geschäftsstelle (keine Mail).
- **Datenschutz:** Nur Name, Geburtsdatum, Team, Lizenz und erfassende Person in der Mail, keine AHV-Nummer, keine Notiz, kein Einladungslink (Szenario 9).
- **Sichtbarkeit:** `lizenz` und die Ansicht «Offene Lizenzen» sehen nur Admin und Geschäftsstelle (die erfassende Person sieht die Auswahl beim Erfassen); die Angabe erscheint nicht in Coach-Listen oder Exporten.
- **Ansicht «Offene Lizenzen»:** `GET /lizenzen?offen=1` und `POST /persons/{id}/lizenz/beantragt` (Admin und Geschäftsstelle, Prüfung im Backend).
- **Empfängerkreis:** Alle Personen mit der Rolle `office`; die Liste wird beim Versand gelesen, damit Rollenwechsel sofort wirken.
- **Validierung:** Backend prüft den Enum-Wert; fehlt die Angabe beim Erfassen einer Spielerin, wird nicht gespeichert (kein Default).
- **Formular:** Im Personenformular (`person-form.html`) kommt beim Kästchen «Teammitglied» die Auswahl «Spielerin» / «Coach» dazu (Pflicht, sobald «Teammitglied» gewählt ist). Nur bei «Spielerin» wird die Auswahl «Lizenz» angezeigt und im Backend verlangt. Das Feld «Spielerin/Coach» ist eine Vorabangabe; die eigentliche Rolle bleibt an der Gruppenmitgliedschaft (siehe [Story] Natürliche_Personen_verwalten). Weicht die spätere Zuordnung ab (z. B. als Coach statt Spielerin), bleibt die Lizenzangabe bestehen und Admin oder Geschäftsstelle korrigieren sie.
- **Tests:** Behat-Feature für Auslösung, keine Mail bei Geschäftsstelle, Lizenzwahl und Pflicht; Unit-Test für die Mail-Erzeugung (Inhalt, keine sensiblen Daten).

## 🚫 Nicht im Umfang (Out of Scope)

- Der Lizenzantrag beim Verband selbst und eine Statusverfolgung über «beantragt» hinaus (z. B. «bewilligt», «abgelehnt»).
- Lizenzgebühren und Abrechnung.
- Weitere Benachrichtigungen an die Geschäftsstelle (Austritt, Teamwechsel, Datenänderungen).
- Benachrichtigung der erfassten Person (die Einladung ist eine eigene Story).

## ❓ Offene Fragen

- [x] Gilt «Lizenz» nur für Teammitglieder (Spielerinnen) oder für jede neue Person? → **Nur für Spielerinnen.** Die Option erscheint nur, wenn die Person als Spielerin einem Team zugeordnet wird; bei Coaches, Erziehungsberechtigten, Helfern, Passiv- und Ehrenmitgliedern gibt es sie nicht und die Mail enthält keine Lizenzangabe.
- [x] Soll auch eine Mail kommen, wenn ein **Admin** (ohne Rolle Geschäftsstelle) eine Person erfasst? → **Ja, wie bei Coaches.** Nur wer die Rolle Geschäftsstelle hat, löst keine Mail aus (auch nicht zusammen mit der Rolle Admin).
- [x] An welche Adresse geht die Mail (Sammeladresse der Geschäftsstelle, alle Personen mit der Rolle Geschäftsstelle)? → **An alle Personen mit der Rolle Geschäftsstelle**, einzeln an ihre E-Mail-Adresse (bei hinterlegter Kontakt-E-Mail an diese). Es gibt keine Sammeladresse und keine Einstellung `office_notification_email`; der Empfängerkreis folgt der Rollenzuweisung. Hat niemand die Rolle oder keine Adresse, wird der Fehler protokolliert (Szenario 6).
- [x] Ist die Lizenzangabe Pflicht, und was ist der Standard? → **Pflicht, ohne Vorauswahl** (bei Spielerinnen). Wer erfasst, muss bewusst eine der vier Optionen wählen; ohne Auswahl wird nicht gespeichert. Es gibt keinen Standardwert `keine_lizenz`. Szenario 3 und die Datenanforderungen sind anzupassen.
- [x] Soll die Lizenzangabe auch bei bestehenden Personen nachgetragen werden können (alle vor dieser Story erfassten)? → **Ja, durch Admin und Geschäftsstelle.** Bei bestehenden Spielerinnen ist die Lizenz zunächst leer («nicht angegeben»); sie kann nachgetragen werden, ohne dass eine Mail verschickt wird. Die Pflicht gilt nur beim Erfassen. Die Datenspalte `lizenz` muss deshalb leer (NULL) sein dürfen.
- [x] Soll die Mail Name und Geburtsdatum enthalten, oder nur einen Link zur Person in der Anwendung? → **Name, Team, erfassende Person, Zeitpunkt, Lizenz und Link zur Person; das Geburtsdatum nicht.** Das Geburtsdatum sieht die Geschäftsstelle in der Anwendung. Szenario 1 ist entsprechend anzupassen.
- [x] Soll die Geschäftsstelle in der Anwendung eine Liste «Neu erfasste Personen mit offener Lizenz» sehen? → **Ja, als eigene Ansicht mit Erledigt-Markierung.** Admin und Geschäftsstelle sehen die Spielerinnen mit Lizenzbedarf und können sie als «beantragt» abhaken (Szenario 10). Das ist ein einfacher Bearbeitungsstand, kein vollständiger Lizenz-Workflow beim Verband.
- [x] Wie wird die Option «Lizenz» beim Erfassen angezeigt, wenn die Teamzuordnung als Spielerin erst nach dem Speichern der Person erfolgt (Reihenfolge im Erfassen-Formular)? → **Neues Feld «Spielerin» im Erfassen-Formular.** Wird das Kästchen «Teammitglied» angeklickt, fragt das Formular, ob die Person Spielerin oder Coach ist. Nur bei «Spielerin» erscheint die Pflichtoption «Lizenz», und die Mail geht beim Speichern raus. Die Rolle wird später pro Gruppenmitgliedschaft im Tab «Gruppen» festgelegt; das Feld im Formular ist nur die Vorabangabe für die Lizenz.

## 📏 Schätzung & Priorität

| Feld         | Wert                         |
|--------------|------------------------------|
| Story Points | <!-- 1, 2, 3, 5, 8, 13 -->   |
| Priorität    | <!-- Hoch / Mittel / Tief --> |
| Sprint       |                              |

## ☑️ Definition of Ready

- [ ] Story ist verständlich und vom Team besprochen
- [ ] Akzeptanzkriterien sind definiert und testbar
- [ ] Abhängigkeiten sind geklärt (E-Mail-Versand)
- [ ] Story ist geschätzt
- [ ] Story passt in einen Sprint

## 🏁 Definition of Done

- [ ] Code implementiert und reviewed
- [ ] Alle Akzeptanzkriterien erfüllt
- [ ] Unit- und Integrationstests geschrieben und grün
- [ ] Dokumentation aktualisiert
- [ ] Vom Product Owner abgenommen
