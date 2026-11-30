# Import der Mitglieder aus Admidio

`bin/import_admidio.php` liest ein SQL-Backup der alten Admidio-Datenbank direkt ein (keine
zweite Datenbank nötig) und legt Personen, Gruppen und Gruppenzuordnungen **mit Verlauf** pro
Saison in Clubadmin an. Die Regeln stehen in `specifications/admidio.md`. Voraussetzung:
Schema geladen (siehe `setup.md`) und `config/config.php` vorhanden.

```
# 1. Nur anzeigen, was importiert würde (braucht keine Datenbank)
php bin/import_admidio.php <dump.sql> --plan-only
# 2. Probelauf mit der Datenbank: alles in einer Transaktion, am Ende Rollback
php bin/import_admidio.php <dump.sql> --dry-run
# 3. Import
php bin/import_admidio.php <dump.sql>
```

Optionen: `--date=JJJJ-MM-TT` (Stichtag: bestimmt die aktuelle Saison und wer inaktiv ist, Standard
heute), `--org=1` (Id der Admidio-Organisation). Exit-Code 3 heisst: der Import lief, einzelne
Personen mussten aber übersprungen werden (siehe Ausgabe). Der Import ist wiederholbar: Saisons,
Gruppen, Personen (Name + Geburtsdatum bzw. E-Mail) und Zuordnungen werden erkannt und nicht
doppelt angelegt. Bestehende Saisons mit anderen Daten (z. B. 1.7.–30.6.) überschneiden sich mit
den Saisons des Imports und brechen ihn ab: nichts wird gespeichert.

## Regeln (`src/Import/AdmidioMapper.php`)

* **Saisons:** 2006/07 bis 2026/27, jeweils 1.5. bis 30.4. Angelegt wird nur eine Saison, in der
  Mitgliedschaften vorhanden sind. Eine Mitgliedschaft in Admidio (Beginn/Ende) wird pro
  überlappender Saison zu einer Zuordnung; ein Ende innerhalb der Saison wird zum Austrittsdatum.
  Beginn vor 2006 (z. B. 1900-01-01) zählt ab der ersten Saison.
* **Gruppen** (`src/Import/ChilisGroups.php`): **Teams** (1. Liga KF, 2. Liga KF (inaktiv),
  B-Juniorinnen, C-Juniorinnen, NLB, Starters, E-Juniorinnen (inaktiv), U17B, U21B),
  **Teammitglieder** (Spielerin, Coach), **Mitglieder** (Aktivmitglied mit Ehrenmitglied und
  Freimitglied, Passivmitglied mit Freimitglied), **Partner** (Sponsor, Persönlicher Sponsor,
  Gemeinde, Alumni), **Leitung** (Vorstand, Funktionärin mit Spielsekretärin) und **Sonstige**.
  Die Überschriften der Beschreibung sind Gruppen (die Überschrift ohne Namen heisst
  «Teammitglieder»), 28 Gruppen insgesamt. Die inaktiven Gruppen werden angelegt, gefüllt und
  danach auf inaktiv gesetzt.
* **Rollen → Gruppen** (`ROLE_GROUPS` im Mapper): z. B. «Funktionäre» → Funktionärin,
  «Spielsekretär:innen» → Spielsekretärin, «Trainer:innen» → Coach, «Ehrenmitglieder» →
  Ehrenmitglied, «Gönner» → Passivmitglied, «Sponsor» → Sponsor, «Persönliche Sponsoren» →
  Persönlicher Sponsor, «Gemeindepräsidenten» → Gemeinde, «Starters / Jun E» → E-Juniorinnen,
  «U17B-Juniorinnen» → U17B. Jede andere Rolle, auch die Systemrollen (Kategorie «COMMON», z. B.
  Administrator), kommt nach **Sonstige**, der Name der Admidio-Rolle steht als Funktion dabei. Das Häkchen «beitragsbefreit» ergibt Freimitglied, die
  Schiedsrichter-Felder ergeben Sonstige («Schiedsrichter KF» usw.).
* **Zuordnungen:** In Teams ist der Leiter Coach, sonst Spielerin; wer in einem Team ist, gehört
  zusätzlich zur Gruppe «Spielerin» bzw. «Coach». Trikot-Nr., Funktionen von Vorstand/Funktionärin
  und die Häkchen (Freimitglied, Schiedsrichter) kennt Admidio ohne Datum: sie gelten für die
  aktuelle Saison.
* **Inaktive Personen:** Wer in der aktuellen Saison keine aktive Zuordnung hat (Austrittsdatum
  leer oder noch nicht erreicht), gilt als inaktiv. Das wird aus den Zuordnungen abgeleitet und
  nicht gespeichert; die Ausgabe nennt die Anzahl. Archivierte Personen werden importiert, ihre
  Zuordnungen enden am Archivierungsdatum, sie gelten also als inaktiv, und die Notiz hält
  «Archiviert am …» fest.
* **Personen:** Mitglieder von «Sponsor», «Persönliche Sponsoren» und «Gemeindepräsidenten» sind
  **immer** juristische Personen (Name = Firma bzw. Sponsorenname, sonst der Name der Person;
  Kontaktperson = das Admidio-Profil; keine Teamzuordnung); auch ein «Gönner» mit Firma wird
  juristische Person. Alle anderen sind natürliche Personen; wer in einem Team oder in
  «Aktivmitglied» ist und ein Geburtsdatum hat, wird Teammitglied. Nicht gültige Konten werden
  übersprungen. Personen ohne E-Mail-Adresse (Pflichtfeld) erhalten den Platzhalter
  `change@me.now` (Minderjährige mit Erziehungsberechtigtem behalten keine eigene Adresse).
* **Eltern:** Bei Minderjährigen wird mit «Vorname Nachname» und E-Mail der Eltern ein
  Erziehungsberechtigter angelegt (Geschwister teilen ihn). Sonst landen die Angaben in der
  Notiz, und die E-Mail der Eltern dient als Kontaktadresse.
* **Ungültige Werte:** Optionale Werte, die die Validierung nicht bestehen (z. B. falsche
  AHV-Nummer), werden verworfen, in der Notiz festgehalten und gemeldet. Fehlende
  E-Mail-Adressen werden durch `change@me.now` ersetzt und gemeldet.
* Nicht übernommen werden Passwörter, Konten, Mitteilungen, Termine und das Änderungsprotokoll.
