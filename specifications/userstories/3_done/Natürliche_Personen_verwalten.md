---
name: 📘 Natürliche Personen verwalten
about: Mitglieder und Erziehungsberechtigte als natürliche Personen anlegen und verwalten
title: "[Story] Natürliche Personen verwalten"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Umgesetzt und getestet in `tests/behat/features/natuerliche_personen.feature` und `personen_austritt.feature`. Die Szenarien 3a und 3b (Helfer) gehören zu [Für Einsatz anmelden](Fuer_Einsatz_anmelden.md); Szenario 13 (Einladungslink beim Erfassen) und der Trainer als Erfasser sind in [Konto per Einladung aktivieren](Konto_per_Einladung_aktivieren.md) umgesetzt.
>
> Die früher zurückgestellten Szenarien 3a und 3b (Helfer: Geburtsdatum und Mindestalter) sind neu formuliert: Das Geburtsdatum ist für Helfer **nicht** Pflicht, und ein zu junger Helfer wird nicht abgewiesen, sondern erfasst eine Vertretung. Die Prüfung selbst gehört zu [Für einen Einsatz anmelden](../3_done/Fuer_Einsatz_anmelden.md) (Epic [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md)).

## 📖 User Story

**Als** Geschäftsführer
**möchte ich** natürliche Personen (Teammitglieder, Mitglieder, Erziehungsberechtigte, Helfer, …) erfassen und verwalten,
**damit** wir sie den passenden Gruppen zuordnen und sie kontaktieren können.

## 🧭 Kontext & Hintergrund

- Epic: Stammdaten verwalten
- **Jede natürliche Person ist ein potenzieller Benutzer:** Mit mindestens einer Rolle (Tab «Rollen», nur für Admins) wird die Person zum Benutzer; ein eigenes Benutzerkonto gibt es nicht (siehe [Story] Benutzerrollen_zuweisen und [Story] Benutzer_authentifizieren). Die E-Mail-Adresse bleibt **nicht eindeutig**; bei einer gemeinsamen Adresse bestimmt die Person beim Login ihr Profil.
- **Einladungslink (Sprint 2):** Beim Erfassen einer neuen natürlichen Person entsteht automatisch ein Einladungslink, mit dem die Person ihr Passwort selbst anlegt. Er ist **48 Stunden** gültig; danach wird ein neuer Link erzeugt. Wer die Person erfasst, sieht den Link (Szenarien 13 und 14, Details in [Story] [Konto_per_Einladung_aktivieren](Konto_per_Einladung_aktivieren.md)).
- **Trainer dürfen Personen erfassen (Sprint 2):** Neben Admin und Geschäftsstelle legt auch ein Trainer Personen an und sieht deren Einladungslink. Dafür gibt es neu die Rolle **Coach** (siehe [Story] Benutzerrollen_zuweisen, Szenarien 3 und 3a).
- **Die Person pflegt ihre Personalien selbst (Sprint 2):** Wer ein Konto hat, bearbeitet Name, Adresse, Telefon und E-Mail-Adresse im eigenen Profil — auch ohne Rolle. Gruppenzuordnungen sieht sie nur lesend (siehe [Story] [Eigenes_Profil_bearbeiten](Eigenes_Profil_bearbeiten.md)).
- Verwandte Stories: Adressen verwalten, Juristische Personen verwalten, Mitglied einem Team zuordnen
- Grundlage: `../../models/people.md`. Die natürliche Person implementiert die Allgemeine Person (Personenart, E-Mail, Telefon, Adresse (optional), Notiz). Ob jemand Aktiv-, Passiv- oder Ehrenmitglied, Spielerin, Coach oder Funktionärin ist, ergibt sich aus den **Gruppen** (es gibt keine Mitgliederart). Natürliche Personen sind z. B. Spielerinnen, Coaches, Erziehungsberechtigte, Helfer und Funktionärinnen.
- Spielerinnen und Coaches sind **Teammitglieder** (Spezialisierung der natürlichen Person) mit AHV-Nummer, Geschlecht, Nationalität, Muttersprache, J+S-Nummer und Einwilligung Foto (nur Minderjährige). Die «Anzahl Helfereinsätze pro Saison» ist kein Attribut der Person: Die Pflichteinsätze gelten pro Saison und Team und können pro Spielerin überschrieben werden (siehe [Pflichteinsätze festlegen](../3_done/Pflichteinsaetze_festlegen.md)).
  - Ist eine Person Spielerin **und** Coach, gibt es nur **einen** Datensatz; die Rolle (Spielerin/Coach) wird pro Gruppenmitgliedschaft festgelegt (siehe «Mitglied einem Team zuordnen»).
  - Die Shirtnummer gehört zur Teammitgliedschaft, nicht zur Person.
- Eintritts- und Austrittsdatum gibt es bei der Person nicht mehr. Die Zugehörigkeit zum Verein ergibt sich aus den Gruppenmitgliedschaften pro Saison (siehe `../../models/groups.md`). Ein Austritt während der Saison wird an der Gruppenmitgliedschaft mit dem Attribut «Ausgetreten» erfasst.
- Das **Geburtsdatum** ist ein Attribut der natürlichen Person. Es ist Pflicht für **Teammitglieder**, für alle anderen Personen optional — auch für Helfer. Fehlt es, gilt die Person bei einem Einsatz mit Mindestalter als «zu jung» und muss eine Vertretung erfassen (siehe [Für einen Einsatz anmelden](../3_done/Fuer_Einsatz_anmelden.md) und `../../models/helpers.md`).
- **Austritt aus dem Verein:** Alle Gruppenmitgliedschaften der Person enden auf Ende der aktuellen Saison.
- Minderjährig sein können nur Teammitglieder und einzelne Helfer (z. B. Geschwister, die mithelfen). Erziehungsberechtigte werden nur bei **minderjährigen Teammitgliedern** erfasst (n:n – ein Kind kann mehrere Erziehungsberechtigte haben, ein Elternteil mehrere Kinder). Bei minderjährigen Helfern wird das Geburtsdatum erfasst, sofern es bekannt ist, aber keine Erziehungsberechtigten.
- Die Einwilligung Foto wird nur bei minderjährigen Teammitgliedern erfasst; bei Helfern ist sie nicht relevant.
- Jede Person hat eine **ID** (UUIDv7, wird von der Anwendung erzeugt, nicht erfasst) und optional eine **Personennummer**, die später mit der bestehenden Buchhaltung abgeglichen wird (siehe `../../Clubadmin.md`, Datenbank).

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Teammitglied anlegen
    - **Gegeben** ich bin mit der Rolle Admin oder Geschäftsstelle angemeldet (ab Sprint 2 auch als Trainer, siehe Szenario 14)
    - **Wenn** ich eine Person mit Vorname, Nachname und Geburtsdatum als Teammitglied erfasse und speichere
    - **Dann** ist die Person als Teammitglied gespeichert, erscheint in der Personenliste und kann einem Team als Spielerin oder Coach zugeordnet werden
- [x] **Szenario 2:** Teammitglied ohne Geburtsdatum
    - **Gegeben** ich erfasse ein Teammitglied
    - **Wenn** ich ohne Geburtsdatum speichere
    - **Dann** wird nicht gespeichert und ich sehe die Meldung «Geburtsdatum ist für Teammitglieder erforderlich»
- [x] **Szenario 3:** Natürliche Person (kein Teammitglied) anlegen
    - **Gegeben** ich erfasse eine natürliche Person, die kein Teammitglied ist (z. B. Passivmitglied, Ehrenmitglied oder Erziehungsberechtigte)
    - **Wenn** ich ohne Geburtsdatum, AHV- und J+S-Nummer speichere
    - **Dann** wird die Person gespeichert; das Geburtsdatum ist optional, die Felder AHV-Nummer, J+S-Nummer und Einwilligung Foto werden bei diesen Personen nicht angeboten
- [x] **Szenario 3a:** Helfer ohne Geburtsdatum
    - **Gegeben** Tom Muster (Bruder einer Spielerin) ist eine natürliche Person und kein Teammitglied
    - **Wenn** ich ihn ohne Geburtsdatum erfasse und speichere
    - **Dann** wird er gespeichert; das Geburtsdatum ist auch für Helfer optional (gleiche Behandlung wie Szenario 3). Bei einem Einsatz mit Mindestalter gilt er als «zu jung» und muss eine Vertretung namentlich erfassen (siehe [Für einen Einsatz anmelden](../3_done/Fuer_Einsatz_anmelden.md))
- [x] **Szenario 3b:** Mindestalter für Helfer *(Prüfung gehört zu [Für einen Einsatz anmelden](../3_done/Fuer_Einsatz_anmelden.md))*
    - **Gegeben** die Einsatzart «Spielsekretär» verlangt ein Mindestalter von 16 Jahren und Tom Muster ist am Datum des Anlasses 14 Jahre alt
    - **Wenn** er sich für einen Einsatz dieser Art anmeldet
    - **Dann** wird die Anmeldung **nicht** abgelehnt: er wird auf das Mindestalter hingewiesen und muss bestätigen, dass eine Person mit dem geforderten Alter den Einsatz übernimmt, und deren Namen erfassen
- [x] **Szenario 3c:** Personennummer erfassen
    - **Gegeben** ich erfasse oder bearbeite eine natürliche Person
    - **Wenn** ich eine Personennummer eingebe und speichere
    - **Dann** wird sie gespeichert und in der Personenliste angezeigt; ohne Personennummer wird ebenfalls gespeichert (Feld optional)
- [x] **Szenario 3d:** Personennummer bereits vergeben
    - **Gegeben** eine andere Person hat die Personennummer «10023»
    - **Wenn** ich dieselbe Nummer bei einer weiteren Person eingebe und speichere
    - **Dann** wird nicht gespeichert und ich sehe die Meldung «Diese Personennummer ist bereits vergeben»
- [x] **Szenario 4:** Ungültige AHV-Nummer
    - **Gegeben** ich erfasse ein Teammitglied
    - **Wenn** ich eine AHV-Nummer mit falschem Format oder falscher Prüfziffer eingebe
    - **Dann** wird nicht gespeichert und ich sehe die Meldung «Bitte gültige AHV-Nummer eingeben (756.XXXX.XXXX.XX)»
- [x] **Szenario 5:** Minderjährige mit Erziehungsberechtigten verknüpfen
    - **Gegeben** eine minderjährige Spielerin und ein Elternteil sind erfasst
    - **Wenn** ich das Elternteil als erziehungsberechtigt mit der Spielerin verknüpfe
    - **Dann** ist die Beziehung bei beiden Personen sichtbar
- [x] **Szenario 6:** Erziehungsberechtigte nur bei Minderjährigen
    - **Gegeben** ein Teammitglied ist laut Geburtsdatum volljährig
    - **Wenn** ich es bearbeite
    - **Dann** kann ich keine Erziehungsberechtigten verknüpfen; dasselbe gilt für Personen, die keine Teammitglieder sind (z. B. Helfer)
- [x] **Szenario 7:** Person bearbeiten
    - **Gegeben** eine Person ist gespeichert
    - **Wenn** ich z. B. Name oder Foto-Einwilligung ändere und speichere
    - **Dann** werden die Änderungen gespeichert und überall angezeigt
- [x] **Szenario 8:** Austritt aus dem Verein
    - **Gegeben** Anna Muster ist in der aktuellen Saison 2026/27 (bis 30.06.2027) Mitglied der Gruppen «U18» und «Passivmitglied»
    - **Wenn** ich «Austritt aus dem Verein» wähle und die Sicherheitsabfrage bestätige
    - **Dann** wird bei allen ihren Mitgliedschaften der aktuellen Saison «Ausgetreten» auf das Saisonende 30.06.2027 gesetzt; sie bleibt bis dahin in ihren Gruppen, gilt ab dem 01.07.2027 als inaktiv und erscheint ab dann nicht mehr als Empfängerin beim E-Mail-Versand; ihre Daten und Mitgliedschaften bleiben erhalten
- [x] **Szenario 8a:** Austritt aus dem Verein mit bereits erfasstem Teamaustritt
    - **Gegeben** bei Anna Muster ist im Team «U18» bereits «Ausgetreten» mit dem Datum 31.12.2026 erfasst
    - **Wenn** ich «Austritt aus dem Verein» wähle
    - **Dann** bleibt das frühere Datum 31.12.2026 bei dieser Mitgliedschaft erhalten; nur die übrigen Mitgliedschaften enden auf Saisonende
- [x] **Szenario 8b:** Austritt aus dem Verein mit Mitgliedschaften in künftigen Saisons
    - **Gegeben** Anna Muster ist bereits für die Saison 2027/28 dem Team «U18» zugeordnet
    - **Wenn** ich «Austritt aus dem Verein» wähle
    - **Dann** werden die Mitgliedschaften in künftigen Saisons entfernt
- [x] **Szenario 9:** Person löschen
    - **Gegeben** eine Person ist gespeichert
    - **Wenn** ich sie lösche und die Sicherheitsabfrage bestätige
    - **Dann** werden die Person sowie ihre Beziehungen, Gruppenmitgliedschaften, Teilnahmen und Helfereinsätze entfernt
- [x] **Szenario 10:** Notiz erfassen
    - **Gegeben** ich bearbeite eine Person
    - **Wenn** ich im Notizfeld einen Text eingebe und speichere
    - **Dann** wird die Notiz gespeichert und bei der Person angezeigt
- [x] **Szenario 11:** Spielerin und Coach in einem Datensatz
    - **Gegeben** Lea Meier ist als Teammitglied erfasst
    - **Wenn** sie im Team «U18» als Spielerin und im Team «U12» als Coach zugeordnet wird
    - **Dann** gibt es für Lea Meier weiterhin nur einen Personen-Datensatz; Adress- und Kontaktänderungen gelten für beide Rollen
- [x] **Szenario 12:** Einwilligung Foto nur bei minderjährigen Teammitgliedern
    - **Gegeben** ein Teammitglied ist laut Geburtsdatum minderjährig
    - **Wenn** ich sie bearbeite
    - **Dann** kann ich die Einwilligung Foto (Ja/Nein, Standard: Nein) erfassen; bei volljährigen Teammitgliedern und bei Personen, die keine Teammitglieder sind (z. B. Helfer), wird das Feld nicht angeboten
- [x] **Szenario 13:** Einladungslink beim Erfassen *(Sprint 2, siehe [Konto per Einladung aktivieren](Konto_per_Einladung_aktivieren.md))*
    - **Gegeben** ich bin als Admin, Geschäftsstelle oder Trainer angemeldet
    - **Wenn** ich eine neue natürliche Person erfasse und speichere
    - **Dann** wird automatisch ein Einladungslink erzeugt und mir mit dem Ablaufzeitpunkt angezeigt; die Person legt damit innerhalb von **48 Stunden** ihr Passwort selbst an. Danach erzeuge ich bei Bedarf einen neuen Link; der alte ist ungültig
- [x] **Szenario 14:** Trainer erfasst eine Person *(Sprint 2, mit der neuen Rolle Coach)*
    - **Gegeben** ich bin als Trainer (Coach) angemeldet
    - **Wenn** ich eine neue Person erfasse, einem meiner Teams zuordne und speichere
    - **Dann** wird sie gespeichert und ich sehe ihren Einladungslink
    - **Und** ohne Zuordnung zu einem meiner Teams wird nicht gespeichert (eine Person ganz ohne Team kann ich nicht anlegen); ohne passende Rolle wird das Erfassen abgelehnt (`403 Forbidden`)
    - **Und** ich sehe und ändere nur Name, Kontaktangaben (E-Mail, Telefon, Adresse), Geburtsdatum und Teamzuordnung der Personen meiner Teams; Personennummer, AHV- und J+S-Nummer, Notiz, Einwilligung Foto und Rollen sind mir nicht zugänglich (Ausnahmen: Szenarien 15 bis 17)
- [x] **Szenario 15:** Trainer erfasst die Erziehungsberechtigten mit
    - **Gegeben** ich bin als Coach angemeldet und erfasse eine minderjährige Spielerin für eines meiner Teams
    - **Wenn** ich im selben Formular Vorname, Nachname und E-Mail (optional Telefon) der Erziehungsberechtigten eingebe und speichere
    - **Dann** werden die Spielerin und die Erziehungsberechtigten gespeichert und verknüpft; die Spielerin braucht keine eigene E-Mail-Adresse, und ich sehe je einen Einladungslink
    - **Und** ist eine erwachsene Person mit gleichem Namen und gleicher E-Mail schon erfasst (z. B. wegen eines Geschwisters), wird sie verknüpft statt doppelt erfasst; die Personenliste sehe ich nicht
    - **Und** bei fehlenden oder ungültigen Angaben wird nichts gespeichert
- [x] **Szenario 16:** Trainer ergänzt Erziehungsberechtigte bei einer bestehenden Spielerin
    - **Gegeben** ich bin als Coach angemeldet und eine minderjährige Spielerin ist in einem meiner Teams
    - **Wenn** ich sie bearbeite, Erziehungsberechtigte eingebe und speichere
    - **Dann** werden sie zusätzlich verknüpft und ich sehe die Einladungslinks der neu erfassten Personen
    - **Und** von den bereits verknüpften sehe ich nur die Namen; entfernen oder ändern kann ich sie nicht
- [x] **Szenario 17:** Trainer erfasst die AHV-Nummer
    - **Gegeben** ich bin als Coach angemeldet
    - **Wenn** ich eine neue Spielerin (minder- oder volljährig) mit AHV-Nummer erfasse
    - **Dann** wird die Nummer geprüft (Szenario 4) und gespeichert
    - **Und** nach dem Speichern sehe und ändere ich sie nicht mehr

## 🗂️ Datenanforderungen / Attribute

### Natürliche Person (inkl. Allgemeine Person)

| Attribut              | Typ                        | Pflicht | Validierung / Regeln                                             | Beispiel          |
|-----------------------|----------------------------|---------|------------------------------------------------------------------|-------------------|
| Vorname               | Text                       | ✅      | 2 – 50 Zeichen                                                   | Anna              |
| Nachname              | Text                       | ✅      | 2 – 50 Zeichen                                                   | Muster            |
| Personenart           | Auswahl                    | ✅      | natürliche Person (fest; juristische Personen siehe eigene Story) | natürliche Person |
| ID                    | UUIDv7                     | automatisch | wird von der Anwendung erzeugt, nicht änderbar               | 018f4c7e-3b1a-7c2d-9e4f-0123456789ab |
| Personennummer        | Text                       | ❌      | max. 20 Zeichen (Buchstaben, Ziffern, `.`, `/`, `-`); eindeutig  | 10023             |
| Geburtsdatum          | Datum                      | bedingt | Pflicht für Teammitglieder, sonst optional; nicht in der Zukunft | 12.05.2002        |
| Kinder                | Verknüpfung (Gegenrichtung) | ❌     | ergibt sich aus «Erziehungsberechtigte» der Teammitglieder       | Anna Muster       |
| Adresse, E-Mail, Telefon | siehe «Adressen verwalten» | –     | Adresse optional                                                 | –                 |
| Notiz                 | Text                       | ❌      | Freitext                                                         | Allergie: Nüsse   |

### Zusätzlich bei Teammitgliedern (Spielerinnen und Coaches)

| Attribut                      | Typ     | Pflicht | Validierung / Regeln                                              | Beispiel          |
|-------------------------------|---------|---------|-------------------------------------------------------------------|-------------------|
| AHV-Nummer                    | Text    | ❌      | Format 756.XXXX.XXXX.XX, Prüfziffer (EAN-13)                      | 756.1234.5678.97  |
| Geschlecht                    | Auswahl | ❌      | männlich, weiblich; Sichtbarkeit und Erfassung wie AHV-Nummer     | weiblich          |
| Nationalität                  | Auswahl | ❌      | Schweiz, Liechtenstein, Andere (Werte der NDS); wie AHV-Nummer    | Schweiz           |
| Muttersprache                 | Auswahl | ❌      | Deutsch, Französisch, Italienisch, Andere (NDS); wie AHV-Nummer   | Deutsch           |
| J+S-Nummer                    | Text    | ❌      | max. 30 Zeichen                                                   | 1234567           |
| Einwilligung Foto             | Ja/Nein | bedingt | nur bei Minderjährigen; Standard: Nein                            | Ja                |
| Erziehungsberechtigte         | Verknüpfung (n:n) | ❌ | nur bei Minderjährigen; nur mit natürlichen Personen; nicht mit sich selbst | Peter Muster |

**Abgeleitet:** Minderjährig ergibt sich aus dem Geburtsdatum. Die Person gilt als aktives Vereinsmitglied, wenn sie in der aktuellen Saison Mitglied mindestens einer Gruppe ist und dort «Ausgetreten» leer oder noch nicht erreicht ist.

## 🛠️ Technische Hinweise

- Klassen gemäss `../../models/people.md`: `AbstractPerson` (abstrakt), `NaturalPerson` und `TeamMember` (erbt von `NaturalPerson`). Die bisherigen Klassen `ActivePlayer` und `Coach` entfallen.
- Die ID ist eine UUIDv7 (`Uuid::generate()`), in der Datenbank `BINARY(16)`, in Anwendung und API UUID-Text. Die Personennummer ist ein Attribut von `AbstractPerson`; die Eindeutigkeit prüft der `PersonController` vor dem Speichern.
- Das Geburtsdatum ist ein Attribut von `NaturalPerson`; die Pflicht wird in `TeamMember` geprüft. Für Helfer gibt es **keine** Pflicht: Ein fehlendes Geburtsdatum führt bei der Anmeldung für einen Einsatz mit Mindestalter zum gleichen Pfad wie «zu jung».
- Die Einwilligung Foto ist ein Attribut von `TeamMember`.
- Die Beziehung Erziehungsberechtigte ↔ Kinder ist eine n:n-Beziehung zwischen `TeamMember` (Kind) und `NaturalPerson` (erziehungsberechtigte Person).
- Validierung (Pflichtfelder je Personenart, AHV-Prüfziffer, Minderjährigkeit) erfolgt in den Settern.

## ❓ Offene Fragen

- [x] Ist bei minderjährigen Teammitgliedern mindestens ein Erziehungsberechtigter Pflicht? → **Nein, keine Pflicht** (wie umgesetzt). Wer keine eigene E-Mail-Adresse und keinen erreichbaren Erziehungsberechtigten hat, erscheint bei einer Ausschreibung als «nicht erreichbar».
- [x] Darf ein Trainer jede Person erfassen oder nur Teammitglieder seiner eigenen Teams, und welche Daten darf er danach sehen und ändern? → **Nur Personen, die er einem seiner Teams zuordnet**; er sieht Name, Kontaktangaben, Geburtsdatum und Teamzuordnung der Personen seiner Teams (siehe [Konto per Einladung aktivieren](Konto_per_Einladung_aktivieren.md), Szenario 7).
- [x] Soll der Einladungslink auch bei einer **bestehenden** Person erzeugt werden können (Nachtrag für alle, die vor Sprint 2 erfasst wurden)? → **Ja**, über «Neuen Einladungslink erzeugen» (siehe [Konto per Einladung aktivieren](Konto_per_Einladung_aktivieren.md), Szenario 6).

## 🔒 Nicht-funktionale Anforderungen

- Geschlecht, Nationalität und Muttersprache werden in Erfassung und Anzeige wie die AHV-Nummer behandelt.
- Die AHV-Nummer ist besonders sensibel: Nur Admin, Geschäftsstelle und J+S Koordination dürfen sie sehen (Coaches dürfen sie beim Erfassen nur eingeben); sie erscheint nicht in Listen oder Exporten für Coaches.
- Fotos von minderjährigen Teammitgliedern dürfen nur mit «Einwilligung Foto = Ja» veröffentlicht werden.
