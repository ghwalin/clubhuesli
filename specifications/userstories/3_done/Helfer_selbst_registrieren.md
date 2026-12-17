---
name: Helfer selbst registrieren
about: Helfer, die keine Vereinsmitglieder sind, registrieren sich selbst und können danach Helfereinsätze übernehmen
title: "[Story] Helfer_selbst_registrieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (17.12.2026):** Abgeschlossen. Die Datenschutzerklärung liegt vor (`public/views/privacy.html`, PDF unter `public/docs/`); der Anhang für Helferinnen und Helfer (Daten, Cookie, Protokoll 90 Tage, Aufbewahrung 24 Monate mit Warnung, Rechte) ist ein Vorschlag und braucht die Freigabe des Vorstands. Änderungen am Text erhöhen `registration.consent_version`.
>
> **Status (Sprint 4):** Umgesetzt (Backend `RegistrationController`, `RegistrationService`, `RegistrationDao`; Oberfläche `#/registrieren`, Bestätigungsseite und «Meine Termine» mit den Helfereinsätzen; Tests `tests/unit/RegistrationApiTest.php`, `tests/behat/features/helfer_registrierung.feature`, `tests/behat/features/helfer_registrierung_einsaetze.feature`, `tests/behat/ui/helfer_registrierung.feature`).  Szenarien 1 bis 12 sind umgesetzt (Szenario 11: Zuordnung zu einer Gruppe; zu einem Team nur, wenn die Person vorher zum Teammitglied gemacht wird). Datenbank: `database/migrate_registration.sql`.

## 📖 User Story

**Als** Helfer ohne Mitgliedschaft im Verein (z. B. Freund, Partner, Verwandter oder Bekannter einer Spielerin)
**möchte ich** mich selbst mit Name, Mobilnummer und E-Mail-Adresse registrieren,
**damit** ich Helfereinsätze übernehmen kann, ohne dass die Geschäftsstelle mich zuerst erfassen und einladen muss.

## 🧭 Kontext & Hintergrund

Heute entstehen Konten nur, wenn jemand mit dem Recht «Personen erfassen» (Admin, Geschäftsstelle, Coach) die Person erfasst; sie aktiviert ihr Konto dann über den Einladungslink ([Konto per Einladung aktivieren](Konto_per_Einladung_aktivieren.md)). Für Helfer, die nirgends Mitglied sind, ist dieser Umweg zu aufwendig. Sie sollen sich selbst registrieren können, und zwar mit möglichst wenig Angaben und mit eingeschränkten Rechten.

- Epic: [Helfereinsätze verwalten](../2_doing/Helfereinsaetze_verwalten.md)
- Verwandte Stories:
  - [Für Einsatz anmelden](Fuer_Einsatz_anmelden.md) (Anmeldung, Gutschrift, Gruppenvoraussetzung, Mindestalter und Vertretung gelten unverändert)
  - [Konto per Einladung aktivieren](Konto_per_Einladung_aktivieren.md) (Passwort setzen, Passkey-Angebot)
  - [Passkey und Passwort verwalten](Passkey_und_Passwort_verwalten.md) («Zugang vergessen» gilt auch für diese Konten)
  - [Geschäftsstelle über neue Person informieren](Geschaeftsstelle_ueber_neue_Person_informieren.md)
  - [Natürliche Personen verwalten](Natürliche_Personen_verwalten.md)
- Eine selbst registrierte Person ist eine **natürliche Person ohne Gruppen- und Teamzugehörigkeit** und ohne Rolle. Sie hat also nur den **Basiszugang**, hier aber noch weiter eingeschränkt (siehe Szenarien 6 bis 8).
- Die Registrierung braucht keine Anmeldung. Damit niemand Fremde mit Mails überhäuft oder Konten auf fremde Adressen anlegt, wird die E-Mail-Adresse **bestätigt**, bevor das Konto entsteht (Szenario 2).
- Die Gutschrift für eine Spielerin funktioniert wie bei jedem anderen Benutzer: Sie darf **einer beliebigen Spielerin** zugewiesen werden, nicht nur einer bestimmten.

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Selbst registrieren
    - **Gegeben** ich bin nicht angemeldet und öffne die Seite «Als Helfer registrieren»
    - **Wenn** ich Vorname, Nachname, Mobilnummer und E-Mail-Adresse eingebe, der Datenverarbeitung zustimme und absende
    - **Dann** sehe ich den Hinweis, dass ich eine Mail mit einem Bestätigungslink erhalte; es ist noch kein Konto aktiv

- [x] **Szenario 2:** E-Mail-Adresse bestätigen und Passwort festlegen
    - **Gegeben** ich habe die Bestätigungsmail erhalten
    - **Wenn** ich den Link öffne und ein Passwort festlege, das die Regeln erfüllt
    - **Dann** sind meine Person und mein Konto angelegt, ich bin angemeldet und mir wird angeboten, einen Passkey einzurichten

- [x] **Szenario 3:** Bestätigungslink ungültig
    - **Gegeben** der Link ist älter als 48 Stunden oder wurde bereits verwendet
    - **Wenn** ich ihn öffne
    - **Dann** wird die Bestätigung abgelehnt und ich erhalte den Hinweis, mich erneut zu registrieren

- [x] **Szenario 4:** Pflichtangaben und Format
    - **Gegeben** ich fülle das Formular aus
    - **Wenn** ein Pflichtfeld fehlt, die E-Mail-Adresse ungültig ist oder die Mobilnummer kein gültiges Format hat
    - **Dann** wird nichts gesendet und die Fehler stehen bei den Feldern

- [x] **Szenario 5:** E-Mail-Adresse und Name gehören bereits zu einem Konto
    - **Gegeben** es gibt bereits ein Konto mit derselben E-Mail-Adresse und demselben Namen
    - **Wenn** ich mich mit diesen Angaben registriere
    - **Dann** sehe ich im Browser **dieselbe Antwort wie in Szenario 1** und nichts deutet darauf hin, dass die Angaben bekannt sind; es wird kein neues Konto angelegt und kein Bestätigungslink verschickt, stattdessen erhält die Adresse eine Mail mit dem Hinweis, dass dazu schon ein Konto besteht, und dem Verweis auf die Anmeldung und «Zugang vergessen»
    - **Und** die Antwortzeit und der Inhalt der Antwort unterscheiden sich nicht von Szenario 1 (kein Rückschluss auf bestehende Konten)

- [x] **Szenario 5a:** Bekannte E-Mail-Adresse mit unbekanntem Namen
    - **Gegeben** die E-Mail-Adresse gehört schon zu einem Konto, aber zu einer Person mit anderem Namen (z. B. Familienadresse)
    - **Wenn** ich mich mit dieser Adresse und meinem Namen registriere
    - **Dann** läuft die Registrierung wie in Szenario 1 und 2: Der Bestätigungslink geht an die Adresse, und nach der Bestätigung entsteht ein **neues Konto** mit eigener Person; die Kombination aus Adresse und Name ist dann eindeutig, wie bei jedem anderen Konto
    - **Und** der Browser zeigt dieselbe Antwort wie sonst

- [x] **Szenario 5b:** Erfasste Person ohne Konto
    - **Gegeben** die Geschäftsstelle oder ein Coach hat eine Person mit derselben Adresse und demselben Namen erfasst, sie hat ihr Konto aber noch nicht aktiviert (Einladung offen oder abgelaufen)
    - **Wenn** ich mich mit diesen Angaben registriere
    - **Dann** sehe ich im Browser dieselbe Antwort wie in Szenario 1; es entsteht keine zweite Person, und die Adresse erhält eine Mail mit dem Hinweis auf die Einladung bzw. auf die Geschäftsstelle, die einen neuen Link erzeugen kann (kein Link in dieser Mail)

- [x] **Szenario 6:** Profil ansehen und bearbeiten
    - **Gegeben** ich bin als selbst registrierter Helfer angemeldet
    - **Wenn** ich mein Profil öffne
    - **Dann** sehe ich meine Angaben (Name, Mobilnummer, E-Mail-Adresse) und meine Anmeldemethoden und kann sie wie jeder andere Benutzer bearbeiten ([Eigenes Profil bearbeiten](Eigenes_Profil_bearbeiten.md)): Personalien, E-Mail-Adresse, Passwort und Passkeys

- [x] **Szenario 7:** Helfereinsätze übernehmen, inklusive Gutschrift
    - **Gegeben** ich bin als selbst registrierter Helfer angemeldet und ein Einsatz ist offen
    - **Wenn** ich mich dafür anmelde und als Gutschrift eine Spielerin wähle
    - **Dann** ist der Einsatz mir zugewiesen und der Spielerin als Pflichteinsatz angerechnet; die Regeln aus [Für Einsatz anmelden](Fuer_Einsatz_anmelden.md) gelten (Gruppenvoraussetzung als harter Block, Mindestalter mit Vertretung, Zurückziehen bis 10 Tage vor Schichtbeginn)

- [x] **Szenario 8:** Nichts anderes ist sichtbar
    - **Gegeben** ich bin als selbst registrierter Helfer angemeldet
    - **Wenn** ich Seiten oder Funktionen aufrufe, die für mich nicht vorgesehen sind (Personen, Gruppen, Rollen, Lizenzen, Statistiken, Helferverwaltung)
    - **Dann** werden sie nicht angeboten und die Server-Aufrufe werden mit `403` abgewiesen

- [x] **Szenario 12:** Meine Termine zeigt nur Helfereinsätze
    - **Gegeben** ich bin als selbst registrierter Helfer angemeldet und gehöre keinem Team an
    - **Wenn** ich «Meine Termine» öffne
    - **Dann** sehe ich meine zugesagten Helfereinsätze und die offenen Einsätze mit einem Link zur Anmeldung; Kalender, Trainings, Matches und «Für einen Zeitraum abmelden» erscheinen nicht, und die Terminliste des Servers ist leer

- [x] **Szenario 9:** Missbrauchsschutz
    - **Gegeben** jemand sendet das Registrierformular wiederholt ab
    - **Wenn** eine IP-Adresse oder eine E-Mail-Adresse die Grenze pro Stunde überschreitet
    - **Dann** werden keine weiteren Mails verschickt; die Antwort verrät nicht, ob eine Adresse bereits bekannt ist

- [x] **Szenario 10:** Geschäftsstelle erfährt von der Registrierung
    - **Gegeben** ein Helfer hat seine E-Mail-Adresse bestätigt
    - **Wenn** das Konto angelegt wird
    - **Dann** erhält die Geschäftsstelle wie bei jeder von anderen erfassten Person die Benachrichtigung; in der Personenliste ist erkennbar, dass die Person sich selbst registriert hat

- [x] **Szenario 11:** Konto in eine Mitgliedschaft überführen
    - **Gegeben** ein selbst registrierter Helfer wird später Mitglied
    - **Wenn** die Geschäftsstelle ihn einer Gruppe oder einem Team zuordnet
    - **Dann** ist er weiterhin dieselbe Person mit demselben Konto und denselben Einsätzen, und er hat die Rechte, die seine neue Zuordnung mit sich bringt

- [x] **Szenario 13:** Zustimmung nachweisen *(Entscheid 17.12.2026; umgesetzt und getestet: `tests/behat/features/helfer_datenschutz.feature`; Version über `registration.consent_version`)*
    - **Gegeben** ich registriere mich als Helfer,
    - **Wenn** ich die Zustimmung zur Datenverarbeitung setze und die Registrierung bestätige,
    - **Dann** werden Zeitpunkt und Version des Zustimmungstextes bei meinem Konto gespeichert,
    - **Und** der Text der Checkbox verweist auf die Datenschutzerklärung des Clubs (Ansicht `#/datenschutz`, ohne Anmeldung erreichbar; Original-PDF des Clubs als Download).

- [x] **Szenario 14:** Inaktive Helfer werden anonymisiert *(Entscheid 17.12.2026; umgesetzt und getestet: `HelperRetentionService`, Cron `bin/notify.php`, `tests/behat/features/helfer_datenschutz.feature`)*
    - **Gegeben** ich bin als Helfer selbst registriert, in keiner Gruppe Mitglied, und habe seit 24 Monaten weder einen Einsatz übernommen oder geleistet noch mich angemeldet,
    - **Wenn** die Frist näher rückt,
    - **Dann** erhalte ich 30 Tage vorher eine E-Mail: «Dein Konto läuft ab, melde dich an, wenn du bleiben möchtest»; eine Anmeldung verlängert die Frist,
    - **Und** nach Ablauf werden meine persönlichen Daten (Name, E-Mail-Adresse, Mobilnummer, Zugangsdaten) gelöscht bzw. anonymisiert; geleistete Einsätze bleiben ohne Namen für die Statistik,
    - **Und** Personen, die Mitglied einer Gruppe sind oder offene Einsätze haben, sind nie betroffen,
    - **Und** wer die Löschung früher will, wendet sich an die Geschäftsstelle (Funktion «Person löschen»).

## 🗂️ Datenanforderungen / Attribute

Verwendet die natürliche Person (Tabelle `person`) und die Kontoangaben aus [Benutzer authentifizieren](Benutzer_authentifizieren.md). Zusätzlich braucht es eine Tabelle für die noch unbestätigten Registrierungen oder, einfacher, einen `account_token` mit dem Zweck `registrierung`, der die Angaben bis zur Bestätigung trägt.

| Attribut | Typ | Pflicht | Validierung / Regeln | Beispiel |
|---|---|---|---|---|
| Vorname | Text | ✅ | max. 50 Zeichen | Anna |
| Nachname | Text | ✅ | max. 50 Zeichen | Muster |
| Mobilnummer | Text | ✅ | gleiche Prüfung wie `phone` bei den Personen (national oder international) | 079 123 45 67 |
| E-Mail-Adresse | E-Mail | ✅ | gültiges Format; Kombination aus Adresse und Name ist eindeutig | anna@example.ch |
| Zustimmung Datenverarbeitung | Boolean | ✅ | muss gesetzt sein | ja |
| Zustimmung am / Version | Datum/Zeit, Text | automatisch | UTC; Version des Zustimmungstextes, z. B. `2027-01` (Szenario 13) | 2026-12-16 10:15, 2027-01 |
| Registrierungsart | Enum | automatisch | `selbst` bei Selbstregistrierung, sonst `erfasst` | selbst |
| Registriert am | Datum/Zeit | automatisch | UTC | 2026-12-16 10:15 |

Die Registrierung erfasst **weder Geburtsdatum noch Adresse**. Ohne Geburtsdatum gilt die Person bei einem Mindestalter immer als zu jung und muss eine Vertretung nennen (siehe [Für Einsatz anmelden](Fuer_Einsatz_anmelden.md)). Das Geburtsdatum kann die Geschäftsstelle nachtragen.

## 🛠️ Technische Hinweise

- **Bestätigung:** Token wie bei der Einladung (256 Bit, nur der Hash gespeichert, einmalig, 48 Stunden); die Person wird erst beim Einlösen angelegt. So entstehen keine Karteileichen aus Tippfehlern oder fremden Adressen.
- **Rechte:** Die Einschränkung auf Profil und Helfereinsätze ist **keine neue Rolle**, sondern ergibt sich aus «Basiszugang ohne Gruppe». Zu prüfen ist, welche Funktionen des Basiszugangs (z. B. «Meine Termine», Abwesenheiten) für Personen ohne Team schon heute leer bleiben oder explizit gesperrt werden müssen.
- **Kein Rückschluss auf Konten (Szenario 5):** `POST /auth/registration` antwortet immer gleich. Die Mail (Bestätigungslink oder Hinweis) geht über die Mail-Warteschlange, nicht im Request-Ablauf, damit sich die Antwortzeit nicht unterscheidet. Auch Fehlermeldungen nennen nie, dass eine Adresse bekannt ist.
- **Rate-Limiting** und Missbrauchsschutz analog zu «Zugang vergessen» (`RecoveryRequestDao`), zusätzlich ein verstecktes Honeypot-Feld; ein Captcha nur, wenn das nicht genügt.
- **Passwortregeln** und das Passkey-Angebot wie bei der Einladung.
- **Benachrichtigung der Geschäftsstelle:** bestehenden `OfficeNotifier` wiederverwenden (`PersonNotificationDao`).
- **API (Vorschlag):**
  - `POST /auth/registration` (Angaben, immer dieselbe Antwort)
  - `POST /auth/registration/check` und `POST /auth/registration/complete` (Link prüfen, Passwort setzen, anmelden)
  - Frontend: Ansicht `#/registrieren`, Link auf der Anmeldeseite

- **Aufbewahrung (Szenario 14):** `bin/notify.php` (Cron) sucht selbst registrierte Personen ohne Gruppenmitgliedschaft, deren letzte Anmeldung und letzter Einsatz länger als 24 Monate zurückliegen. 30 Tage vorher geht die Warnmail über die Mail-Warteschlange; die Anonymisierung ersetzt die Personendaten und entfernt Konto, Passkeys und Tokens. Die Dauer ist konfigurierbar (`registration.retention_months`, Standard 24).

## ❓ Offene Fragen

- [x] **Profil:** Selbst registrierte Helfer **dürfen ihr Profil bearbeiten**, wie jeder andere Benutzer (Szenario 6).
- [x] **Freischaltung:** Das Konto wird **über einen Link in einer E-Mail bestätigt**; die Geschäftsstelle gibt nichts frei und wird nur informiert (Szenarien 2 und 10).
- [x] **Adresse gehört schon zu einem Konto:** Die Adresse erhält eine **Mail mit dem entsprechenden Hinweis**. Im Browser gibt es **keinen Hinweis**, dass die Adresse schon registriert ist, damit niemand bestehende Konten ausforschen kann (Szenario 5).
- [x] **Familienadressen:** Eine bekannte E-Mail-Adresse in Kombination mit einem **unbekannten Namen** kann ein neues Konto registrieren (Szenario 5a). Nur dieselbe Kombination aus Adresse und Name gilt als bekannt (Szenario 5).
- [x] **Person ohne Konto:** Wird wie ein bestehendes Konto behandelt: keine zweite Person, die Mail verweist auf die Einladung bzw. die Geschäftsstelle (Szenario 5b).
- [x] **Einsätze mit Gruppenvoraussetzung** (z. B. «Spielsekretärin»): Der harte Block bleibt wie bei jedem Benutzer; die Einsätze werden mit Hinweis angezeigt, nicht ausgeblendet (Szenario 7).
- [x] **Gutschrift:** Die Auswahl der Spielerin funktioniert wie bei jedem anderen Benutzer (alle Spielerinnen der aktuellen Saison, siehe [Für Einsatz anmelden](Fuer_Einsatz_anmelden.md)); es gibt keine Sonderregel für selbst registrierte Helfer.
- [x] **Kontakt:** Die Mobilnummer sieht nur die Helferkoordinatorin (und der Admin), wie die Kontaktangaben der Helfer heute. Sie dient der Koordinatorin, um Helfer bei Änderungen zu erreichen; es gibt keinen SMS-Versand.
- [x] **Datenschutz:** Text der Zustimmung und Aufbewahrung der Daten von Helfern? → **Text liefert der Club** (geliefert am 17.12.2026: Datenschutzerklärung Stand 1. Mai 2026, übernommen als Seite `#/datenschutz`, dazu ein von uns vorgeschlagener Anhang für Helferinnen und Helfer, den der Vorstand noch freigeben muss; `registration.consent_version` = `2026-12-17`). Zustimmung wird mit Zeitpunkt und Version gespeichert (Szenario 13). **Aufbewahrung 24 Monate** ohne Einsatz und Anmeldung, danach Anonymisierung nach Warnung 30 Tage vorher (Szenario 14). Das Löschen auf Wunsch läuft über die Geschäftsstelle.

## 🚫 Nicht im Umfang (Out of Scope)

- Selbstregistrierung von Spielerinnen, Eltern oder anderen Mitgliedern (sie werden weiter erfasst und eingeladen)
- Registrierung mit Passkey oder Chilis-Konto statt Passwort
- SMS-Bestätigung der Mobilnummer (es gibt keinen SMS-Versand)
- Eigene Rolle «Helfer» mit Rechten ausserhalb von Profil und Einsätzen
- Selbstständige Löschung des Kontos durch den Helfer

## 📏 Schätzung & Priorität

| Feld | Wert |
|---|---|
| Story Points | 8 |
| Priorität | Mittel |
| Sprint | |

## ☑️ Definition of Ready

- [ ] Story ist verständlich und vom Team besprochen
- [ ] Akzeptanzkriterien sind definiert und testbar
- [x] Offene Fragen sind geklärt
- [ ] Story ist geschätzt
- [ ] Story passt in einen Sprint

## 🏁 Definition of Done

- [x] Code implementiert (Review steht aus)
- [x] Alle Akzeptanzkriterien erfüllt
- [x] Unit- und Integrationstests geschrieben und grün
- [x] Dokumentation aktualisiert (`documentation/api.md`, `setup.md`)
- [ ] Vom Product Owner abgenommen
