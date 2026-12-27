# Grundlagen
## Allgemein
Vollständige PHPDoc in English
Bezeichner und Kommentare in English

## Backend
* PHP-Webapplikation
* RESTful
* MVC-Architektur mit DAO für Datenbankzugriffe
* Alle Attribute sind private, getter/setter erzeugen
* Zugriff auch innerhalb der Klasse über getter/setter
* Validierung der Werte erfolgt im Setter

## Frontend
* HTML, Javascript, CSS

## Datenbank
* MariaDB
* Primary Key bei Personen/Gruppen ist eine UUIDv7 (binäre Form) 
* Personen haben eine Personennummer, die später mit der existierenden Buchhaltung abgeglichen wird. Aktuell optional.

## Authentifikation
* Personen mit Chilis-Konto: OAuth2.0 mit Microsoft Identity Platform (Azure AD B2C)
* Andere Personen: Passkey (primär), E-Mail/Telefon und Passwort (backup)
* JWT statt serverseitiger Session: zustandslose, RESTful-Webapplikation (Entscheid 17.12.2026; umgesetzt, Story [Zustandslose_Authentifizierung_JWT](userstories/3_done/Zustandslose_Authentifizierung_JWT.md))
* Token 2 Minuten gültig, Refresh-Token
* Refresh-Token 30 Tage, als HttpOnly-Cookie (nicht im LocalStorage)

# Berechtigungen / Benutzerrollen

## Admin
- Alle Personendaten bearbeiten
- Gruppen erstellen, bearbeiten
- Alle Daten bearbeiten

## Coach
- Name, Telefon, Email, Geburtsdatum des eigenen Teams sehen
- Spiele und Trainings für sein Team erfassen
- An/Abmeldungen für seine Spielerinnen erfassen
- Telefonnummer / E-Mail lesen
- Zugehörigkeit Spielerinnen zu anderen Teams

## Spielerin *(keine Rolle: ergibt sich aus der Teammitgliedschaft in der aktuellen Saison)*
- Spiele und Trainings anzeigen
- An/Abmeldungen inkl. Bemerkung

## Jeder Benutzer (Basiszugang; auch Eltern, Freunde, Partner, Geschwister)
- Helfereinsätze anzeigen (offen/abgedeckt, eigene Einsätze), sich anmelden und die eigene Anmeldung zurückziehen
- Helfereinsätze zu Gunsten einer beliebigen Spielerin melden (nicht nur für das eigene Kind)
- Die Namen anderer Helfer sieht er nicht

## Geschäftsstelle *(bei den Helfereinsätzen wie ein normaler Benutzer)*
- Alle Personendaten bearbeiten
- Gruppen erstellen, bearbeiten
- Personen zu Gruppen zuordnen

## Helferkoordinatorin *(eigene Rolle, clubweit, ohne Bezug)*
- Einsatzarten und Anlassarten erfassen und bearbeiten
- Anlässe mit Datum, Zeiten und Schichten erfassen, bearbeiten und absagen
- Pflichteinsätze pro Saison und Team festlegen
- Helfer einem Einsatz zuweisen und Anmeldungen korrigieren (z.B. telefonische Meldungen)
- Statistik der vorgegebenen und angemeldeten Einsätze pro Anlass sehen
- E-Mail mit den offenen Einsätzen eines Anlasses versenden (mehrfach)
- Name und Kontaktangaben der angemeldeten Helfer sowie deren Vertretungen sehen

Die Rechte des Admins umfassen die der Helferkoordinatorin; die Geschäftsstelle hat bei den Helfereinsätzen keine besonderen Rechte. Siehe Epic `userstories/3_done/Helfereinsaetze_verwalten.md`.

## Finanzen
- Vorname, Nachname, Firmenname, Kontaktperson, Adresse, E-Mail und Gruppenzuordnungen aller Personen lesen
- Nichts ändern; nur Admins vergeben die Rolle

## Kommunikation
- E-Mail an Gruppen versenden

