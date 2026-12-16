# Helpers: Classes and Attributes

Helfereinsätze werden pro **Anlass** geplant. Ein Anlass entsteht aus einer **Anlassart** (Vorlage), besteht aus 1..n **Schichten** und enthält die konkreten **Einsätze**, die je eine Person übernimmt. Die Vorlage der einzelnen Aufgabe ist die **Einsatzart**.

Die Stories dazu liegen im Epic [Helfereinsätze verwalten](../userstories/2_doing/Helfereinsaetze_verwalten.md).

**Begriffsabgrenzung:** Der «Anlass» in diesem Modell ist ein **Helferanlass**. Der «Anlass» in `teamplan.md` ist ein Spiel oder Training eines Teams. Die beiden sind nicht dasselbe; im Code tragen die Klassen dieses Modells deshalb das Präfix `Helper`.

## Einsatzart
Vorlage einer einzelnen Aufgabe (z.B. Spielsekretär, Kuchenbuffet).
### Attribute
- ID (UUIDv7)
- Bezeichnung (eindeutig)
- Startoffset (in Minuten gegenüber der **Startzeit der Schicht**; negativ = vorher)
- Dauer (Stunden, Dezimalzahl, > 0)
- Beschreibung (Text, optional, max. 500 Zeichen, reiner Text)
- Info-URL (optional)
- Voraussetzung
  - Gruppen (Liste, z.B. Spielsekretär; optional; mindestens eine muss erfüllt sein)
  - Mindestalter (Jahre; optional)
- Status (aktiv, inaktiv)

### Regeln
- Einsatzarten werden **nicht gelöscht**, solange sie in einer Anlassart oder einem Anlass verwendet werden, sondern nur deaktiviert.
- Die Voraussetzung **Gruppen** ist ein **harter Block**: Nur Mitglieder von **mindestens einer** der Gruppen (ODER, transitiv, siehe `groups.md`) können einen solchen Einsatz übernehmen. Ohne Gruppe darf jede Person. Grund sind die Reglemente des Verbands.
- Das **Mindestalter** ist **kein harter Block**: Eine zu junge Person erhält eine Warnung und kann den Einsatz übernehmen, muss aber eine Vertretung namentlich erfassen (siehe «Einsatz»).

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
- Die **Anzahl** einer Position ist die Sollbesetzung; es gibt keine separate Mindestbesetzung.
- Anlassarten sind eigenständig und werden nicht voneinander abgeleitet. Eine neue Art entsteht durch **Duplizieren** (Kopie ohne Verbindung zum Original).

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
- Spiele (0..n Spiele aus dem Teamplan, optional; siehe `teamplan.md`)
- Status (aktiv, abgesagt)

### Regeln
- Beim Zuweisen der Anlassart werden die Einsätze der Anlassart **kopiert** (instanziiert), nicht referenziert. Damit bleibt nachvollziehbar, was an diesem Anlass gefordert war.
- Ist die Anzahl Schichten grösser als 1, wird der Einsatzbestand der Anlassart **pro Schicht** kopiert (3 Einsätze × 3 Schichten = 9 Einsätze).
- Anlass, Schichten und Einsätze werden in einer **Transaktion** gespeichert.
- Ein Anlass wird **abgesagt** (Status abgesagt), nicht gelöscht, sobald Helfer angemeldet sind. Die angemeldeten Helfer und die Personen mit Gutschrift werden informiert; die Einsätze zählen weder als geplant noch als geleistet.
- Ein Spiel gehört zu höchstens einem Helferanlass. Wird ein verknüpftes Spiel verschoben oder abgesagt, erscheint ein Hinweis; Zeiten und Einsätze werden **nicht** automatisch angepasst.
- Es gibt **keinen Anmeldeschluss**: Die Anmeldung ist bis zum Ende der Schicht möglich.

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
- Schichten dürfen sich **überschneiden**.

## Einsatz
Konkreter Platz in einer Schicht, den genau eine Person übernimmt. Der Einsatz ist eine **Kopie** der Einsatzart zum Zeitpunkt der Generierung.
### Attribute
- ID (UUIDv7)
- Schicht (Beziehung)
- Einsatzart (Beziehung; nur Herkunftsnachweis)
- Bezeichnung (Kopie)
- Startzeit (Schichtstart + Startoffset; manuell übersteuerbar)
- Endzeit (Startzeit + Dauer; manuell übersteuerbar)
- Beschreibung und Info-URL (Kopie, optional)
- Mindestalter (Kopie, optional)
- Gruppen (Kopie, Liste, optional)
- Helfer (Beziehung zu natürlicher Person; leer = offener Einsatz)
- Gutschrift (Beziehung zu Teammitglied mit Rolle Spielerin; optional)
- Vertretung (Name, optional Telefon; Pflicht, wenn der Helfer das Mindestalter nicht erfüllt)
- Bestätigung Alter (Ja/Nein; Pflicht = Ja, wenn der Helfer das Mindestalter nicht erfüllt)
- Bestätigung Vertretung (Ja/Nein; Pflicht = Ja bei einer Vertretung, wenn der Einsatz Gruppen oder ein Mindestalter verlangt)
- Status (offen, angemeldet, geleistet, nicht erschienen)
- Bemerkung (optional)

### Regeln
- Ein Einsatz hat **höchstens einen** Helfer. Die Zuweisung erfolgt mit einem bedingten Update, damit zwei gleichzeitige Anmeldungen nicht kollidieren.
- Ein Helfer ist **jeder Benutzer mit Konto**; es gibt dafür keine eigene Rolle. Eine Person meldet sich **nur in eigenem Namen** an (Entscheid in `../sprints/sprint2.md`). Die **Gutschrift** darf **jeder** Spielerin (Teammitglied mit Rolle `PLAYER` in der Saison des Anlasses) zugewiesen werden, nicht nur dem eigenen Kind.
- **Gruppen:** Erfüllt die Person keine der geforderten Gruppen, ist die Anmeldung **nicht möglich** (harter Block, Reglement).
- **Mindestalter:** Erfüllt die Person es nicht, erhält sie die Warnung «Für diesen Einsatz musst du mindestens xx Jahre alt sein. Akzeptiere nur, wenn ein Freund oder Familienmitglied den Einsatz für dich übernimmt» und muss bestätigen, dass eine Person mit dem geforderten Alter den Einsatz übernimmt, **und deren Namen erfassen**. Das Alter wird auf das **Datum des Anlasses** gerechnet.
- **Fehlt das Geburtsdatum**, gilt die Person immer als «zu jung» (siehe `people.md`).
- Die Vertretung ist ein **Freitext**, keine Beziehung auf eine Person: Sie ist oft ein Elternteil oder Bekannter ohne Konto. Ihr Alter und ihre Gruppen kann das System deshalb nicht prüfen; die **Bestätigung** des Helfers ist die Zusicherung. Die Gutschrift bleibt beim Helfer bzw. beim gewählten Teammitglied.
- **Mehrfachanmeldung:** Eine Person darf sich für mehrere Einsätze anmelden, auch für überlappende oder gleichzeitige. Bei Überlappung erscheint eine **Warnung**, keine Sperre (auch nicht für die Koordinatorin). Direkt aufeinanderfolgende Einsätze gelten nicht als Überlappung.
- **Anmeldung** ist bis zum **Ende der Schicht** möglich; die Koordinatorin kann Einträge jederzeit einfügen, ändern und löschen.
- **Zurückziehen:** Der Helfer kann sich bis **10 Tage vor Schichtbeginn** selbst abmelden; danach nur über die Koordinatorin.
- **Gutschrift ändern:** Der Helfer bis zum Anlass, danach nur die Koordinatorin; jede Änderung nach dem Anlass wird mit Datum und Person protokolliert.
- **Status:** Ein Einsatz ist *offen*, *angemeldet*, *geleistet* oder *nicht erschienen*. Er gilt **7 Tage nach dem Anlass automatisch als geleistet**, wenn die Koordinatorin ihn nicht auf *nicht erschienen* setzt.
- **Ohne Gutschrift:** Einsätze von Helfern ohne Gutschrift (Funktionäre, Alumni, …) füllen die Besetzung, zählen aber für keine Bilanz. Sie werden als «Einsätze ohne Gutschrift» pro Saison ausgewiesen.
- **Reduzierte Anzahl:** Wird die Anzahl Schichten oder Plätze reduziert, wählt die Koordinatorin, wessen Anmeldung entfällt (sonst die zuletzt angemeldete); Betroffene werden informiert.

## Pflichteinsätze
Anzahl Helfereinsätze, die eine Spielerin pro Saison leisten muss. Die Pflicht gilt **nur für Spielerinnen und Spieler** (Teammitglieder mit Rolle `PLAYER`), nicht für Coaches und Funktionäre. Vorgabe pro Team, überschreibbar pro Spielerin. Löst die frühere offene Frage «Abgleich mit Anzahl Pflichteinsätze der Teammitglieder» und «Anzahl Helfereinsätze pro Saison» aus `people.md`.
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
- Coaches und Funktionäre haben keine Pflichteinsätze; ihre Einsätze zählen als «ohne Gutschrift» oder werden einer Spielerin gutgeschrieben.
- Ein Einsatz wird **genau einer Person** und ganzzahlig gutgeschrieben (keine halben Einsätze). Für Geschwister o. ä. wird das individuelle Soll gesetzt.

### Abgeleitete Kennzahlen pro Spielerin und Saison
- **Pflicht:** Überschreibung, falls vorhanden; sonst Maximum der Anzahl über alle Teams, in denen sie in dieser Saison Spielerin ist (verhindert Doppelzählung bei mehreren Teams).
- **Geleistet:** Anzahl Einsätze im Status *geleistet* mit Gutschrift auf sie, deren Anlass in dieser Saison liegt.
- **Geplant:** Anzahl Einsätze im Status *angemeldet* (Anlass noch nicht vorbei) mit Gutschrift auf sie.
- **Offen:** max(0, Pflicht − Geleistet); geplante Einsätze zählen nicht ab.

## Ausschreibung
Protokoll einer E-Mail mit den offenen Einsätzen eines Anlasses. Mehrfacher Versand pro Anlass ist zulässig.
### Attribute
- ID (UUIDv7)
- Anlass (Beziehung)
- Empfängermodus
  1. Spielerinnen mit offenen Pflichteinsätzen, ohne Konflikt
  2. Alle Spielerinnen ohne Konflikt
  3. Alle Spielerinnen der aktuellen Saison, ihre Erziehungsberechtigten und alle weiteren Personen mit aktivem Konto (ohne Konfliktprüfung)
- Konflikte einbezogen (Ja/Nein; bei Modus 3 immer Ja)
- Coaches in Kopie (Ja/Nein; Standard Nein)
- Mindestabstand übergangen (Ja/Nein; Standard Nein)
- Begleittext (optional)
- Versendet am / Versendet von
- Empfänger (Person, E-Mail, ausgeschlossen, Ausschlussgrund)

### Regeln
- **Konflikt:** Eine Spielerin hat am Datum des Anlasses in einem ihrer Teams (aktuelle Mitgliedschaft, **alle** Teams) ein Spiel oder Training (`teamplan.md`) mit Teilnahmestatus *Zusage* oder *keine Antwort*. Eine *Absage* ist kein Konflikt. Sie wird in den Modi 1 und 2 standardmässig **ausgeschlossen**; die Koordinatorin kann die Ausgeschlossenen trotzdem anschreiben. Die Prüfung gilt zum Versandzeitpunkt, es gibt keinen Rückruf.
- **Mindestabstand:** Pro Person und Anlass mindestens **24 Stunden** zwischen zwei Ausschreibungen; die Koordinatorin kann ihn mit Bestätigung übergehen. Eine Maximalzahl gibt es nicht.
- **Coaches** der betroffenen Teams erhalten **nur auf Wunsch** eine Kopie.
- Es gibt **keinen automatischen Versand** an Helfer. Die Koordinatorin erhält stattdessen 7 Tage vor dem Anlass **einmalig** eine Erinnerung, wenn noch Einsätze offen sind.
- Bei Spielerinnen sind **immer auch die Erziehungsberechtigten** Empfänger.
- Die Empfänger werden über die E-Mail-Adresse **dedupliziert**, weil die Adresse nicht eindeutig ist (`../sprints/sprint2.md`).

## Beziehungen
- Anlassart 1 — 0..n Anlässe (als Vorlage; die Einsätze werden kopiert)
- Anlassart 1 — 1..n Einsatzarten (mit Anzahl)
- Anlass 1 — 1..n Schichten
- Schicht 1 — 0..n Einsätze
- Einsatzart 1 — 0..n Einsätze (Herkunft)
- Einsatz 0..1 — 1 Helfer (natürliche Person, siehe `people.md`)
- Einsatz 0..1 — 1 Gutschrift (Teammitglied mit Rolle Spielerin)
- Anlass 0..n — 0..n Spiele (Teamplan; ein Spiel gehört zu höchstens einem Anlass)
- Pflichteinsätze: n:n zwischen Saison und Team mit dem Attribut Anzahl; zusätzlich n:n zwischen Saison und Spielerin für die Überschreibung
- Anlass 1 — 0..n Ausschreibungen

## Rollen und Sichtbarkeit
- **Spielerin** ist keine Benutzerrolle: Sie ergibt sich aus der Teammitgliedschaft (`PLAYER`) in der aktuellen Saison. **Eltern, Freunde, Partner und Geschwister** sind keine Rolle, sondern normale Benutzer. Der Basiszugang umfasst Helfereinsätze anzeigen und sich anmelden.
- **Helferkoordinatorin** (`helper_coordinator`) ist eine eigene Rolle für die Verwaltung der Helfereinsätze, clubweit und ohne Bezug. Der **Admin** hat dieselben Rechte; die **Geschäftsstelle** hat bei den Helfereinsätzen keine besonderen Rechte.
- **Namen** der Helfer und der Vertretungen, Kontaktangaben und Bemerkungen sehen nur Helferkoordinatorin und Admin. Alle anderen sehen pro Einsatz nur *offen* oder *abgedeckt* sowie ihre eigenen Einsätze.
- Die **Anlassliste** blendet für normale Benutzer Anlässe aus, die mit einem eigenen Spiel oder Training (bzw. dem der eigenen Kinder) kollidieren; Helferkoordinatorin und Admin sehen alle.

## Offene Fragen
Keine.
