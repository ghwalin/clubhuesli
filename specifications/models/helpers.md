# Helpers: Classes and Attributes

Helfereinsätze werden pro **Anlass** geplant. Ein Anlass entsteht aus einer **Anlassart** (Vorlage), besteht aus 1..n **Schichten** und enthält die konkreten **Einsätze**, die je eine Person übernimmt. Die Vorlage der einzelnen Aufgabe ist die **Einsatzart**.

Die Stories dazu liegen im Epic [Helfereinsätze verwalten](../userstories/1_open/Helfereinsaetze_verwalten.md).

**Begriffsabgrenzung:** Der «Anlass» in diesem Modell ist ein **Helferanlass**. Der «Anlass» in `teamplan.md` ist ein Spiel oder Training eines Teams. Die beiden sind nicht dasselbe; im Code tragen die Klassen dieses Modells deshalb das Präfix `Helper`.

## Einsatzart
Vorlage einer einzelnen Aufgabe (z.B. Spielsekretär, Kuchenbuffet).
### Attribute
- ID (UUIDv7)
- Bezeichnung (eindeutig)
- Startoffset (in Minuten gegenüber der **Startzeit der Schicht**; negativ = vorher)
- Dauer (Stunden, Dezimalzahl, > 0)
- Beschreibung (URL, optional)
- Voraussetzung
  - Gruppe (z.B. Spielsekretär; optional)
  - Mindestalter (Jahre; optional)
- Status (aktiv, inaktiv)

### Regeln
- Einsatzarten werden **nicht gelöscht**, solange sie in einer Anlassart oder einem Anlass verwendet werden, sondern nur deaktiviert.
- Die Voraussetzung **Gruppe** ist ein **harter Block**: Nur Mitglieder dieser Gruppe (transitiv, siehe `groups.md`) können einen solchen Einsatz übernehmen. Grund sind die Reglemente des Verbands.
- Das **Mindestalter** ist **kein harter Block**: Eine zu junge Person kann den Einsatz übernehmen, muss aber eine Vertretung namentlich erfassen (siehe «Einsatz»).

## Anlassart
Vorlage eines Anlasses: welche Einsatzarten in welcher Anzahl nötig sind (z.B. Heimspiel NLB).
### Attribute
- ID (UUIDv7)
- Bezeichnung (eindeutig)
- Status (aktiv, inaktiv)
- Einsätze (mindestens einer)
  - Einsatzart (pro Anlassart höchstens einmal)
  - Anzahl (≥ 1)

### Regeln
- Eine Anlassart braucht mindestens einen Einsatz.
- Änderungen an einer Anlassart wirken **nicht** auf bereits erfasste Anlässe zurück.

## Anlass
Konkreter Termin, für den Helfer gebraucht werden.
### Attribute
- ID (UUIDv7)
- Bezeichnung
- Anlassart (Beziehung; nach dem Generieren der Einsätze nicht mehr änderbar)
- Datum
- Startzeit
- Endzeit (nach der Startzeit)
- Anzahl Schichten (≥ 1, Standard 1)
- Saison (abgeleitet aus dem Datum, siehe `season.md`)
- Ort (optional)
- Bemerkung (optional)
- Status (aktiv, inaktiv/abgesagt)

### Regeln
- Beim Zuweisen der Anlassart werden die Einsätze der Anlassart **kopiert** (instanziiert), nicht referenziert. Damit bleibt nachvollziehbar, was an diesem Anlass gefordert war.
- Ist die Anzahl Schichten grösser als 1, wird der Einsatzbestand der Anlassart **pro Schicht** kopiert (3 Einsätze × 3 Schichten = 9 Einsätze).
- Anlass, Schichten und Einsätze werden in einer **Transaktion** gespeichert.
- Ein Anlass wird **abgesagt** (Status inaktiv), nicht gelöscht, sobald Helfer angemeldet sind.

## Schicht
Zeitabschnitt eines Anlasses. Löst die frühere offene Frage «Anlässe mit mehreren Schichten (Tagesrunde, Trophy, …)».
### Attribute
- ID (UUIDv7)
- Anlass (Beziehung)
- Nummer (1..n, fortlaufend pro Anlass)
- Startzeit
- Endzeit (nach der Startzeit)

### Regeln
- Jede Schicht liegt innerhalb der Zeiten des Anlasses.
- Bei einem Anlass mit einer Schicht übernimmt diese die Start- und Endzeit des Anlasses.
- Bei mehreren Schichten sind Start- und Endzeit **pro Schicht** anzugeben; als Vorschlag wird die Dauer des Anlasses gleichmässig verteilt.

## Einsatz
Konkreter Platz in einer Schicht, den genau eine Person übernimmt. Der Einsatz ist eine **Kopie** der Einsatzart zum Zeitpunkt der Generierung.
### Attribute
- ID (UUIDv7)
- Schicht (Beziehung)
- Einsatzart (Beziehung; nur Herkunftsnachweis)
- Bezeichnung (Kopie)
- Startzeit (Schichtstart + Startoffset; manuell übersteuerbar)
- Endzeit (Startzeit + Dauer; manuell übersteuerbar)
- Beschreibung (Kopie, optional)
- Mindestalter (Kopie, optional)
- Gruppe (Kopie, optional)
- Helfer (Beziehung zu natürlicher Person; leer = offener Einsatz)
- Gutschrift (Beziehung zu Teammitglied; optional)
- Vertretung (Name, optional Telefon; Pflicht, wenn der Helfer das Mindestalter nicht erfüllt)
- Bestätigung Alter (Ja/Nein; Pflicht = Ja, wenn der Helfer das Mindestalter nicht erfüllt)
- Bemerkung (optional)

### Regeln
- Ein Einsatz hat **höchstens einen** Helfer. Die Zuweisung erfolgt mit einem bedingten Update, damit zwei gleichzeitige Anmeldungen nicht kollidieren.
- Eine Person meldet sich **nur in eigenem Namen** an (Entscheid in `../sprints/sprint2.md`). Die **Gutschrift** darf **jeder** Spielerin zugewiesen werden, nicht nur dem eigenen Kind.
- **Gruppe:** Erfüllt die Person die Voraussetzung nicht, ist die Anmeldung **nicht möglich** (harter Block, Reglement).
- **Mindestalter:** Erfüllt die Person es nicht, erhält sie einen Hinweis und muss bestätigen, dass eine Person mit dem geforderten Alter den Einsatz übernimmt, **und deren Namen erfassen**. Das Alter wird auf das **Datum des Anlasses** gerechnet.
- **Fehlt das Geburtsdatum**, gilt die Person immer als «zu jung» (siehe `people.md`).
- Die Vertretung ist ein **Freitext**, keine Beziehung auf eine Person: Sie ist oft ein Elternteil oder Bekannter ohne Konto. Ihr Alter kann deshalb nicht geprüft werden; die Bestätigung des Helfers ist die Zusicherung.

## Pflichteinsätze
Anzahl Helfereinsätze, die eine Spielerin pro Saison leisten muss. Vorgabe pro Team, überschreibbar pro Spielerin. Löst die frühere offene Frage «Abgleich mit Anzahl Pflichteinsätze der Teammitglieder» und «Anzahl Helfereinsätze pro Saison» aus `people.md`.
### Attribute
- Saison (Beziehung, siehe `season.md`)
- Team (Beziehung zu Gruppe der Gruppenart «Team», siehe `groups.md`)
- Anzahl (≥ 0)

### Überschreibung pro Spielerin
- Saison (Beziehung)
- Spielerin (Beziehung zu Teammitglied)
- Anzahl (≥ 0; 0 = Befreiung)
- Grund (optional)

### Regeln
- Eindeutig pro Saison und Team. Die Anzahl gilt für **alle Spielerinnen** des Teams.
- Die Anzahl kann **pro Spielerin überschrieben** werden (eindeutig pro Saison und Spielerin). Die Überschreibung hat **Vorrang** vor der Teamvorgabe, auch wenn diese höher ist.
- Eine Überschreibung mit **0** ist eine Befreiung und von «keine Überschreibung» zu unterscheiden.
- Eine Überschreibung gilt nur für **eine Saison** und wird nicht in die nächste übernommen.
- Ohne Eintrag gelten 0 Pflichteinsätze.
- Coaches haben keine Pflichteinsätze.

### Abgeleitete Kennzahlen pro Spielerin und Saison
- **Pflicht:** Überschreibung, falls vorhanden; sonst Maximum der Anzahl über alle Teams, in denen sie in dieser Saison Spielerin ist (verhindert Doppelzählung bei mehreren Teams).
- **Geleistet:** Anzahl Einsätze mit Gutschrift auf sie, deren Anlass in dieser Saison liegt.
- **Offen:** max(0, Pflicht − Geleistet).

## Ausschreibung
Protokoll einer E-Mail mit den offenen Einsätzen eines Anlasses. Mehrfacher Versand pro Anlass ist zulässig.
### Attribute
- ID (UUIDv7)
- Anlass (Beziehung)
- Empfängermodus
  1. Spielerinnen mit offenen Pflichteinsätzen, ohne Konflikt
  2. Alle Spielerinnen ohne Konflikt
  3. Alle Spielerinnen und Helfer (ohne Konfliktprüfung)
- Konflikte einbezogen (Ja/Nein; bei Modus 3 immer Ja)
- Begleittext (optional)
- Versendet am / Versendet von
- Empfänger (Person, E-Mail, ausgeschlossen, Ausschlussgrund)

### Regeln
- **Konflikt:** Eine Spielerin hat am Datum des Anlasses selbst ein Spiel oder Training (`teamplan.md`). Sie wird in den Modi 1 und 2 standardmässig **ausgeschlossen**; die Koordinatorin kann die Ausgeschlossenen trotzdem anschreiben.
- Bei Spielerinnen sind **immer auch die Erziehungsberechtigten** Empfänger.
- Die Empfänger werden über die E-Mail-Adresse **dedupliziert**, weil die Adresse nicht eindeutig ist (`../sprints/sprint2.md`).

## Beziehungen
- Anlassart 1 — 0..n Anlässe (als Vorlage; die Einsätze werden kopiert)
- Anlassart 1 — 1..n Einsatzarten (mit Anzahl)
- Anlass 1 — 1..n Schichten
- Schicht 1 — 0..n Einsätze
- Einsatzart 1 — 0..n Einsätze (Herkunft)
- Einsatz 0..1 — 1 Helfer (natürliche Person, siehe `people.md`)
- Einsatz 0..1 — 1 Gutschrift (Teammitglied)
- Pflichteinsätze: n:n zwischen Saison und Team mit dem Attribut Anzahl; zusätzlich n:n zwischen Saison und Spielerin für die Überschreibung
- Anlass 1 — 0..n Ausschreibungen

## Offene Fragen
- Zählt ein Einsatz als geleistet, sobald er angemeldet ist, oder erst nach dem Anlass (bzw. nach einer Bestätigung)?
- Dürfen sich Schichten überschneiden (z.B. ein langer Einsatz über zwei kurze Schichten)?
- Darf sich eine Person für mehrere Einsätze derselben Schicht anmelden?
- Gilt ein Konflikt auch dann, wenn die Spielerin für das Spiel/Training abgesagt hat (Teilnahmestatus «Absage»)?
- Muss die Vertretung ihrerseits die Gruppenvoraussetzung erfüllen — und wie liesse sich das prüfen, wenn sie nur als Name erfasst ist?
