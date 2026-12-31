---
name: Jährlicher Datencheck
about: Kontaktdaten inaktiver Personen bestätigen oder löschen lassen
title: "[Story] Jaehrlicher_Datencheck"
labels: ["user-story"]
assignees: []
---
> **Status:** Umgesetzt (31.12.2026): Seite «Datencheck» (`#/data-check`), `DataCheckController`, `DataCheckService`, `PersonAnonymizer`, Migration `database/migrations/2026-12-31_3_data_check.sql`, Tests in `tests/behat/features/datencheck.feature` und `tests/behat/ui/datencheck.feature`. Code-Review und Abnahme offen.

## 📖 User Story

**Als** Geschäftsstelle
**möchte ich** Personen ohne aktive Gruppenzuordnung jährlich fragen, ob ihre Kontaktdaten noch stimmen oder gelöscht werden sollen,
**damit** der Verein den Datenschutz einhält und keine veralteten Daten aufbewahrt.

## 🧭 Kontext & Hintergrund

- Vorhanden und wiederverwendbar: Warteschlange (`mail_queue`, `bin/send_mails.php`), Links ohne Anmeldung, die Markierung ungültiger Adressen ([Rolle Kommunikation](Rolle_Kommunikation.md)) und die Anonymisierung selbst registrierter Helfer (`HelperRetentionService`, [Helfer selbst registrieren](Helfer_selbst_registrieren.md)).
- Für selbst registrierte Helfer gilt weiterhin deren eigene Regel; sie sind hier ausgenommen.

## 👥 Betroffene Personen

Natürliche Personen ohne aktive Gruppenzuordnung in der aktuellen Saison, **ausser**:

- Erziehungsberechtigte eines Kindes mit aktiver Gruppenzuordnung
- Personen mit einer Benutzerrolle
- Personen mit einem künftigen Helfereinsatz
- Personen mit offenen Bussen oder Forderungen
- selbst registrierte Helfer (eigene Regel)
- bereits anonymisierte Personen

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Liste der betroffenen Personen
    - **Gegeben** ich bin als Admin oder Geschäftsstelle angemeldet
    - **Wenn** ich den Datencheck öffne
    - **Dann** sehe ich die betroffenen Personen gemäss «Betroffene Personen» mit ihrem Stand (offen, angeschrieben, erinnert, bestätigt, Änderung per E-Mail, Löschung gewünscht, keine Antwort, nicht erreichbar)

- [x] **Szenario 2:** Datencheck starten
    - **Gegeben** die Liste zeigt betroffene Personen
    - **Wenn** ich den Datencheck für dieses Jahr starte
    - **Dann** erhält jede Person eine eigene Mail mit persönlichem, befristetem Link
    - **Und** bei Minderjährigen geht die Mail an die Erziehungsberechtigten
    - **Und** pro Person und Jahr wird nur einmal angeschrieben

- [x] **Szenario 3:** Daten ansehen und bestätigen
    - **Gegeben** ich habe den Link erhalten
    - **Wenn** ich ihn ohne Anmeldung öffne
    - **Dann** sehe ich nur meinen Namen, meine Adresse, Telefonnummer und E-Mail-Adressen
    - **Und** kann ich sie nicht direkt ändern, sondern werde gebeten, Anpassungen per E-Mail an die Geschäftsstelle zu senden
    - **Und** kann ich die Angaben bestätigen oder melden, dass ich Änderungen sende; die Antwort wird mit Datum festgehalten

- [x] **Szenario 4:** Löschung wünschen
    - **Gegeben** ich habe den Link geöffnet
    - **Wenn** ich «Bitte löschen» wähle und bestätige
    - **Dann** wird der Wunsch festgehalten, noch nichts gelöscht und die Geschäftsstelle informiert

- [x] **Szenario 5:** Löschung ausführen
    - **Gegeben** eine Person wünscht die Löschung
    - **Wenn** die Geschäftsstelle sie bestätigt
    - **Dann** wird die Person anonymisiert (siehe «Anonymisierung») und erhält eine letzte Bestätigung an ihre bisherige Adresse
    - **Und** lehnt die Geschäftsstelle ab (z. B. falsche Person), bleiben die Daten unverändert

- [x] **Szenario 6:** Erinnerung
    - **Gegeben** eine angeschriebene Person hat nach 30 Tagen nicht geantwortet
    - **Wenn** der tägliche Cron-Job läuft
    - **Dann** erhält sie genau eine Erinnerung
    - **Und** 30 Tage danach gilt der Datencheck dieses Jahres als unbeantwortet

- [x] **Szenario 7:** Zwei unbeantwortete Jahre
    - **Gegeben** eine Person hat die Datenchecks zweier aufeinanderfolgender Jahre nicht beantwortet
    - **Wenn** der Cron-Job läuft
    - **Dann** erhält sie eine Ankündigung, dass ihre Daten frühestens in 30 Tagen anonymisiert werden
    - **Und** ohne Reaktion steht sie nach diesen 30 Tagen auf der Liste «Zur Anonymisierung»
    - **Und** anonymisiert wird sie erst, wenn die Geschäftsstelle bestätigt; lehnt diese ab, bleiben die Daten unverändert

- [x] **Szenario 8:** Reaktion unterbricht die Frist
    - **Gegeben** eine Person hat ein Jahr nicht geantwortet oder die Ankündigung erhalten
    - **Wenn** sie antwortet, sich anmeldet oder wieder unter «Betroffene Personen» ausgenommen ist
    - **Dann** beginnt die Zählung von vorne und sie verschwindet von der Liste «Zur Anonymisierung»

- [x] **Szenario 9:** Liste der nicht erreichbaren Personen
    - **Gegeben** eine Person hat keine E-Mail-Adresse, eine als ungültig markierte oder die Mail an sie ist fehlgeschlagen
    - **Wenn** ich als Admin oder Geschäftsstelle den Datencheck öffne
    - **Dann** sehe ich eine eigene Liste «Nicht erreichbar» mit Name, Grund, den vorhandenen Kontaktangaben (Adresse, E-Mail, Telefon) und einem Link zur Person
    - **Und** bei Minderjährigen erscheinen auch die Kontaktangaben der Erziehungsberechtigten
    - **Und** ist die Adresse korrigiert, kann ich die Person erneut anschreiben
    - **Und** nicht erreichbare Personen kommen nicht wegen fehlender Antwort auf die Liste «Zur Anonymisierung»

- [x] **Szenario 10:** Nachweis
    - **Gegeben** ein Datencheck wurde durchgeführt
    - **Wenn** ich eine Person oder das Protokoll ansehe
    - **Dann** sehe ich, wann sie angeschrieben wurde, was sie geantwortet hat und wann durch wen die Anonymisierung bestätigt wurde

## 🧹 Anonymisierung

- Entfernt: Name (ersetzt durch «Gelöscht»), Geburtsdatum, Adresse, E-Mail-Adressen, Telefon, AHV-Nummer, Lizenz- und J+S-Angaben, Notiz, Konto, Passkeys, Kalender-Abo und Verknüpfungen zu Erziehungsberechtigten.
- Behalten ohne Namen: Gruppenzuordnungen, Einsätze und Teilnahmen für Statistiken.
- Behalten, solange eine Aufbewahrungspflicht besteht: Buchhaltungsbelege (in der Regel 10 Jahre).
- Nicht automatisch erfasst: CashCtrl, Exporte, Listen ausserhalb des Clubhüslis und Backups. Die Geschäftsstelle erhält dazu einen Hinweis.

## 🛠️ Technische Hinweise

- Neue Tabelle für den Datencheck je Person und Jahr (angeschrieben, erinnert, Antwort, Zeitpunkte); Migration unter `database/migrations/`.
- Token nur als Hash speichern, mit Ablaufdatum; Link wirkt nur für diese eine Person.
- Cron: Erweiterung von `bin/notify.php`.
- Anonymisierung aus `HelperRetentionService` in einen gemeinsam genutzten Service herauslösen.
- Tests: Behat-Szenarien zu jedem Akzeptanzkriterium.

## ❓ Offene Fragen

- [x] Was passiert ohne Antwort? → Nach zwei unbeantworteten Jahren zur Anonymisierung vorgemerkt, mit Ankündigung 30 Tage vorher (Entscheid 31.12.2026).
- [x] Wird automatisch anonymisiert? → Nein, immer erst nach Bestätigung durch die Geschäftsstelle (Entscheid 31.12.2026).
- [ ] Wann im Jahr startet der Datencheck? Umgesetzt ist der Start von Hand durch die Geschäftsstelle (Annahme).
- [ ] Müssen Angaben wegen J+S oder Swiss Unihockey länger aufbewahrt werden?
- [ ] Wie werden juristische Personen (Sponsoren, Lieferanten) behandelt? Annahme: nicht Teil dieser Story.
- [ ] Muss die Datenschutzerklärung ergänzt werden (Aufbewahrungsdauer, jährlicher Datencheck)?

## Stand der Umsetzung

- Über den Link wird nichts geändert (Entscheid 31.12.2026). Änderungen gehen an `data_check.contact` (Standard: geschaeftsstelle@chilis.ch); die Geschäftsstelle erfasst sie bei der Person.
- Ohne aktuelle Saison schreibt und ändert der Datencheck nichts.
- Das Protokoll (Szenario 10) steht auf der Seite «Datencheck», nicht bei der einzelnen Person.
- Die Anonymisierung bereinigt `mail_queue` und das Anmeldeprotokoll nicht sofort: versendete Mails werden nach 30 Tagen gelöscht, fehlgeschlagene nach 90 Tagen.
