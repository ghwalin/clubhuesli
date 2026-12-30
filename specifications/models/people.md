# People: Classes and Attributes
## Allgemeine Person (abstract)
Wird im Datenmodell als Entität abgebildet mit Beziehungen zu den spezialisierten Tabellen.
- ID: UUIDv7, im Datenmodell als `BINARY(16)` gespeichert (siehe `Clubadmin.md`), in der Anwendung und API als UUID-Text. Die Anwendung erzeugt sie beim Speichern.
- Personennummer (optional, max. 20 Zeichen, eindeutig, sofern vorhanden): wird später mit der bestehenden Buchhaltung abgeglichen; aktuell nicht Pflicht.
- Personenart (natürliche Person oder juristische Person). Eine «Mitgliederart» gibt es nicht mehr: ob jemand Aktivmitglied, Passivmitglied, Freimitglied, Sponsor, … ist, ergibt sich aus den **Gruppen** (siehe `groups.md`).
- E-Mail
- Telefonnummer
- Adresse (optional)
  - Strasse, Nr
  - Adresszusatz
  - PLZ
  - Ort
  - Land
- Notizfeld

## Natürliche Person
Implementiert allgemeine Person (Spielerin, Coach, Erziehungsberechtigte, Helfer, Funktionärin, ...; die Zuordnung dazu erfolgt über Gruppen)
- Vorname
- Nachname
- Geburtsdatum (Pflicht für Teammitglieder, sonst optional — auch für Helfer; fehlt es, gilt die Person bei einem Einsatz mit Mindestalter als «zu jung», siehe `helpers.md`)
- Beziehung zu Kindern (optional)

## Juristische Person (Sponsoren, Gemeinden)
Implementiert allgemeine Person
- Name
- Kontaktperson (Vorname, Nachname)
- Unterstützung (Textarea)

## Teammitglieder (bisher: Aktive Spielerin / Coach)
Erbt von natürliche Person
Nur Teammitglieder können Mitglied eines Teams (Gruppenart Team) sein; juristische Personen nie. In allen anderen Gruppen sind natürliche und juristische Personen erlaubt (siehe `groups.md`).
- AHV-Nummer
- J+S-Nummer
- Lizenznummer (optional, max. 30 Zeichen; Nummer der Lizenz bei swiss unihockey, nur für Admin und Geschäftsstelle erfassbar)
- Beziehung zu Erziehungsberechtigten (optional, nur minderjährige)
- Einwilligung Foto (nur minderjährige)

## Geklärt
- **Anzahl Helfereinsätze pro Saison:** kein Attribut der Person. Die Pflichteinsätze werden pro Saison und Team festgelegt und können pro Spielerin überschrieben werden; die geleisteten Einsätze werden über die Gutschrift eines Einsatzes gezählt (siehe `helpers.md`).

## Konto und Rollen (ab Sprint 2)

Jede natürliche Person ist ein potenzieller Benutzer. Das Konto ist Teil der Person: `password_hash`, `active` und `external_id` (Microsoft-`oid`) stehen in der Tabelle `person`, die Rollen in `person_role` (eine Person kann mehrere Rollen haben). Das Konto entsteht mit dem Passwort oder der Microsoft-Verknüpfung; eine Person **ohne Rolle** hat den **Basiszugang** (eigene Personalien, Gruppenzuordnungen lesen, Helfereinsätze anzeigen und anmelden).

**Rollen:** Admin, Geschäftsstelle, Coach, Sportchefin (`sports_manager`, Rechte eines Coaches für alle aktiven Teams ohne Teamzuordnung), Helferkoordinatorin (`helper_coordinator`, ohne Team- oder Personenbezug) und Finanzen (`finance`, liest Kontaktangaben und Gruppen aller Personen). **Spielerin** ist keine Rolle, sondern ergibt sich aus der Teammitgliedschaft (`PLAYER`) in der aktuellen Saison; **Eltern, Freunde, Partner und Geschwister** sind ebenfalls keine Rolle. Wer für ein Kind handeln darf, ergibt sich aus der Erziehungsberechtigung (siehe oben). Juristische Personen haben kein Konto. Siehe `../sprints/sprint2_Modell.md`.
