---
name: Teamkasse verwalten
about: Strafen eines Teams erfassen, deren Bezahlung verfolgen und Ausgaben der Kasse verbuchen
title: "[Story] Teamkasse_verwalten"
labels: ["user-story", "needs-refinement"]
assignees: []
---
> **Ergänzung 25.12.2026:** Die Kassenwartin sieht die Teamkasse in Reitern: «Strafen» (offene Beträge, Strafe vergeben), «Buchungen» (Zahlung, Ausgaben, alle Buchungen), «Einstellungen» (Strafenkatalog, Übernahme, Zahlungsinfos) und, wer die Rolle vergeben darf, «Rolle». Alle anderen sehen die Teile wie bisher untereinander.

## 📖 User Story

**Als** Kassenwart/in eines Teams
**möchte ich** Strafen in der internen Vereinsapplikation vergeben, verbuchen, wer sie bezahlt hat, und Ausgaben der Kasse erfassen,
**damit** jederzeit klar ist, wie viel Geld in der Teamkasse ist und wer noch offene Strafen hat.

**Als** Spieler/in
**möchte ich** meine Strafen und meinen offenen Betrag in der Vereinsapplikation sehen,
**damit** ich weiss, was ich noch bezahlen muss, und nachvollziehen kann, wofür.

> **Status:** Umgesetzt (24.12.2026), Tests in `tests/behat/features/teamkasse.feature` und `tests/behat/ui/teamkasse.feature`. Code-Review, Sichtprüfung und Abnahme offen. **Datenbank:** `database/migrations/2026-12-24_team_cash.sql`.

## 🧭 Kontext & Hintergrund

Heute führen die Teams ihre Strafen in der SpielerPlus-App: Strafenkatalog, vergebene Strafen und Zahlungen.

Die Teamkasse wird ausschliesslich über Strafen gefüllt (z. B. Zuspätkommen, vergessene Ausrüstung, kurzfristige Abmeldung). Aus der Kasse bezahlt das Team Ausgaben (z. B. Teamanlass, Material, Geschenke). Der Funktionsumfang soll mindestens abdecken, was die Teams heute in SpielerPlus nutzen. Beiträge und andere Einnahmen sind nicht Teil dieser Story. Es fliesst kein echtes Geld über die App, Zahlungen und Ausgaben werden von der Kassenwart/in manuell verbucht.

Die Kasse unterscheidet zwei Sichten:
- **Teamkasse:** Kassenstand (bezahlte Strafen minus Ausgaben), Ausgaben und Summe aller offenen Strafen.
- **Spielerkonto:** pro Spieler/in die vergebenen Strafen und Zahlungen, daraus ergibt sich der offene Betrag.

- Epic: Teamkasse
- Verwandte Stories:
  - [Story] [Stornieren, Erinnern und Übernehmen](Teamkasse_Stornieren_Erinnern_Uebernehmen.md) (Teil 2 des Epics)
  - [Story] [Trainings erstellen](Trainings_erstellen.md) (Bezug einer Strafe zu Training oder Match)
  - [Story] [An- und Abmeldung für Trainings und Matches](An_und_Abmeldung_für_Trainings_und_Matches.md) (kurzfristige Abmeldung)
  - [Story] [Terminerinnerungen per Mail](Terminerinnerungen_per_Mail.md) (E-Mail-Versand)

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Rolle Kassenwart/in
    - **Gegeben** ich bin Coach eines Teams,
    - **Wenn** ich einem Teammitglied die Rolle «Kassenwart/in» gebe,
    - **Dann** kann diese Person Strafen, Zahlungen und Ausgaben verwalten,
    - **Und** Spieler/innen ohne diese Rolle sehen nur ihr eigenes Spielerkonto, den Kassenstand, die Ausgaben und den Strafenkatalog.

- [ ] **Szenario 2:** Strafenkatalog pflegen
    - **Gegeben** ich bin als Kassenwart/in angemeldet,
    - **Wenn** ich im Strafenkatalog eine Strafe mit Bezeichnung und Betrag erfasse (z. B. «Zu spät im Training», CHF 5.–),
    - **Dann** steht diese Strafe zur Auswahl, wenn ich Strafen vergebe,
    - **Und** alle Teammitglieder können den Strafenkatalog einsehen.

- [ ] **Szenario 3:** Strafenkatalog anpassen
    - **Gegeben** ich bin als Kassenwart/in angemeldet und eine Strafe existiert im Katalog,
    - **Wenn** ich den Betrag ändere oder die Strafe deaktiviere,
    - **Dann** gilt die Änderung nur für neu vergebene Strafen,
    - **Und** bereits vergebene Strafen behalten ihren ursprünglichen Betrag.

- [ ] **Szenario 4:** Strafe vergeben
    - **Gegeben** ich bin als Kassenwart/in angemeldet,
    - **Wenn** ich einer oder mehreren Personen eine Strafe aus dem Katalog zuweise (optional mit Bezug zu einem Training oder Match und einem Kommentar),
    - **Dann** wird die Strafe im Spielerkonto der Betroffenen als offen verbucht,
    - **Und** die Betroffenen erhalten eine Benachrichtigung mit Grund und Betrag.

- [ ] **Szenario 5:** Freie Strafe vergeben
    - **Gegeben** ich bin als Kassenwart/in angemeldet,
    - **Wenn** ich eine Strafe vergebe, die nicht im Katalog steht,
    - **Dann** muss ich einen Betrag und einen Grund erfassen,
    - **Und** die Strafe wird wie eine Katalogstrafe verbucht.

- [ ] **Szenario 6:** Zahlung verbuchen
    - **Gegeben** ich bin als Kassenwart/in angemeldet und eine Person hat offene Strafen,
    - **Wenn** ich eine Zahlung mit Betrag, Datum und Zahlungsart (Bar, TWINT, Überweisung) erfasse,
    - **Dann** reduziert sich der offene Betrag im Spielerkonto,
    - **Und** der Kassenstand erhöht sich um den bezahlten Betrag.

- [ ] **Szenario 7:** Alles bezahlt
    - **Gegeben** ich bin als Kassenwart/in angemeldet und eine Person hat offene Strafen,
    - **Wenn** ich auf «Alles bezahlt» klicke und die Zahlungsart wähle,
    - **Dann** wird eine Zahlung über den gesamten offenen Betrag verbucht und der offene Betrag ist CHF 0.–.

- [ ] **Szenario 8:** Übersicht für Kassenwart/in
    - **Gegeben** ich bin als Kassenwart/in angemeldet,
    - **Wenn** ich die Teamkasse öffne,
    - **Dann** sehe ich den Kassenstand, die Summe aller offenen Strafen und eine Liste der Personen mit offenen Beträgen (sortierbar nach Betrag),
    - **Und** ich sehe alle Strafen, Zahlungen und Ausgaben chronologisch und kann nach Art, Person, Strafe und Zeitraum filtern.

- [ ] **Szenario 9:** Eigenes Spielerkonto ansehen
    - **Gegeben** ich bin als Spieler/in angemeldet,
    - **Wenn** ich die Teamkasse öffne,
    - **Dann** sehe ich meinen offenen Betrag und alle meine Strafen und Zahlungen mit Datum und Grund,
    - **Und** ich sehe die Strafen anderer Spieler/innen nicht.

- [ ] **Szenario 10:** Teamkasse einrichten
    - **Gegeben** ich bin als Kassenwart/in angemeldet,
    - **Wenn** ich die Zahlungsinfos der Kasse (z. B. IBAN, TWINT-Nummer) erfasse oder ändere,
    - **Dann** sehen alle Teammitglieder diese Angaben in der Teamkasse.

- [ ] **Szenario 11:** Ungültige Eingaben
    - **Gegeben** ich bin als Kassenwart/in angemeldet,
    - **Wenn** ich einen Betrag von 0 oder weniger oder mit mehr als zwei Nachkommastellen erfasse oder eine freie Strafe ohne Grund vergebe,
    - **Dann** wird nichts gespeichert und ich sehe eine verständliche Meldung.

- [ ] **Szenario 12:** Zugriff
    - **Gegeben** ich bin angemeldet, aber weder Mitglied noch Coach des Teams,
    - **Wenn** ich die Teamkasse des Teams aufrufe (auch direkt über die API),
    - **Dann** wird der Zugriff verweigert.
    - **Ausnahme:** Wer ausgetreten ist, und Erziehungsberechtigte sehen das betreffende Spielerkonto (Szenarien 16 und 17).

- [ ] **Szenario 13:** Ausgabe erfassen
    - **Gegeben** ich bin als Kassenwart/in angemeldet,
    - **Wenn** ich eine Ausgabe mit Betrag, Datum, Zweck und Zahlungsart erfasse (z. B. «Teamessen», CHF 120.–),
    - **Dann** reduziert sich der Kassenstand um diesen Betrag,
    - **Und** die Spielerkonten bleiben unverändert.

- [ ] **Szenario 14:** Ausgaben einsehen
    - **Gegeben** ich bin Mitglied oder Coach des Teams,
    - **Wenn** ich die Teamkasse öffne,
    - **Dann** sehe ich alle Ausgaben mit Datum, Zweck und Betrag.

- [ ] **Szenario 15:** Ausgabe höher als der Kassenstand
    - **Gegeben** ich bin als Kassenwart/in angemeldet,
    - **Wenn** ich eine Ausgabe erfasse, die den Kassenstand übersteigt,
    - **Dann** werde ich gewarnt und kann sie trotzdem speichern (der Kassenstand wird negativ).

- [ ] **Szenario 16:** Austritt mit offenem Betrag
    - **Gegeben** eine Person hat einen offenen Betrag oder ein Guthaben,
    - **Wenn** sie aus dem Team austritt,
    - **Dann** bleibt ihr Konto in der Übersicht der Kassenwart/in, bis es ausgeglichen ist,
    - **Und** die Person sieht ihr Konto weiterhin.

- [ ] **Szenario 17:** Konto des Kindes ansehen
    - **Gegeben** ich bin Erziehungsberechtigte/r eines minderjährigen Teammitglieds,
    - **Wenn** ich die Teamkasse öffne,
    - **Dann** sehe ich das Spielerkonto meines Kindes, kann aber nichts ändern,
    - **Und** ich erhalte die Benachrichtigungen zu seinen Strafen ebenfalls per E-Mail.

## 🗂️ Datenanforderungen / Attribute

Bezeichner englisch, Texte in der Oberfläche deutsch. Beträge sind `DECIMAL(8,2)` in CHF, IDs `BINARY(16)` (UUIDv7).

**`team_cash` (Einstellungen, eine Zeile pro Team)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `team_id` | BINARY(16) | ja | Primärschlüssel, Referenz auf `club_group` (Team) |
| `payment_info` | Text (max. 500) | nein | z. B. IBAN, TWINT-Nummer der Kasse |

**`fine_type` (Strafenkatalog)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | BINARY(16) | ja | |
| `team_id` | BINARY(16) | ja | Jedes Team hat seinen eigenen Katalog |
| `label` | String (max. 100) | ja | Eindeutig pro Team |
| `amount` | Decimal | ja | grösser als 0 |
| `status` | Enum (`active`, `inactive`) | ja | Deaktivierte Strafen können nicht mehr vergeben werden |

**`fine` (vergebene Strafe)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | BINARY(16) | ja | |
| `team_id` | BINARY(16) | ja | |
| `person_id` | BINARY(16) | nein | Bestrafte Person; bei Mehrfachvergabe eine Zeile pro Person. Leer, wenn die Person gelöscht wurde |
| `fine_type_id` | BINARY(16) | nein | Leer bei freier Strafe |
| `reason` | String (max. 100) | ja | Kopie der Bezeichnung bzw. freier Grund |
| `amount` | Decimal | ja | Kopie zum Zeitpunkt der Vergabe (Szenario 3) |
| `fine_date` | Date | ja | Default: heute |
| `event_id` | BINARY(16) | nein | Bezug zu Training oder Match (`team_event`); wird der Termin gelöscht, bleibt die Strafe |
| `comment` | String (max. 250) | nein | |
| `created_by`, `created_at` | | ja | Nachvollziehbarkeit |

**`fine_payment` (Zahlung)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | BINARY(16) | ja | |
| `team_id` | BINARY(16) | ja | |
| `person_id` | BINARY(16) | nein | Leer, wenn die Person gelöscht wurde |
| `amount` | Decimal | ja | grösser als 0 |
| `paid_on` | Date | ja | Default: heute |
| `method` | Enum (`cash`, `twint`, `bank_transfer`) | ja | Bar, TWINT, Überweisung |
| `created_by`, `created_at` | | ja | |

**`cash_expense` (Ausgabe)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | BINARY(16) | ja | |
| `team_id` | BINARY(16) | ja | |
| `purpose` | String (max. 100) | ja | Zweck der Ausgabe |
| `amount` | Decimal | ja | grösser als 0 |
| `spent_on` | Date | ja | Default: heute |
| `method` | Enum (`cash`, `twint`, `bank_transfer`) | ja | wie bei Zahlungen |
| `comment` | String (max. 250) | nein | |
| `created_by`, `created_at` | | ja | |

**Berechnete Werte** (nicht gespeichert)

- Offener Betrag einer Person = Summe ihrer Strafen − Summe ihrer Zahlungen. Ein negativer Wert ist ein Guthaben.
- Kassenstand = Summe aller Zahlungen − Summe aller Ausgaben.
- Summe offen = Summe aller positiven offenen Beträge.

## 🛠️ Technische Hinweise

- **Zahlungen** gelten für das Spielerkonto, nicht für eine einzelne Strafe. Teilzahlungen sind damit ohne Zusatzlogik möglich.
- **Rolle Kassenwart/in:** Zusatzrecht an der Teammitgliedschaft (Spielerin oder Coach), keine eigene Rolle in `membership.role`. Mehrere Personen pro Team sind möglich.
- **Coaches** können wie alle Teammitglieder bestraft werden. Ohne die Rolle Kassenwart/in sehen sie keine fremden Konten; sie vergeben die Rolle (auch an sich selbst).
- **Saisonwechsel:** Kasse, Katalog und Beträge bleiben beim Team. Die Rolle Kassenwart/in wird mit der Mitgliedschaft neu vergeben.
- **Person löschen:** Strafen und Zahlungen bleiben anonymisiert erhalten (`person_id` = `NULL`, `ON DELETE SET NULL`; freie Kommentare leeren). Der Kassenstand ändert sich nicht.
- **Berechtigungen** prüft der Server bei jedem Aufruf, nicht nur die Oberfläche.
- **Benachrichtigungen** (Szenario 4) sind E-Mails über die vorhandene Warteschlange `mail_queue` (Versand durch `bin/send_mails.php`), an die normale E-Mail-Adresse.
- **Migration:** neues Skript unter `database/migrations/`, `database/schema.sql` und `database/schema_behat.sql` nachführen.

## 🔗 Voraussetzung

- Teams, Teammitglieder und die Rolle Coach (umgesetzt).
- Trainings und Matches für den Bezug einer Strafe (umgesetzt, siehe [Trainings erstellen](Trainings_erstellen.md)).
- E-Mail-Versand über `mail_queue` (umgesetzt).

## 🚫 Nicht im Umfang (Out of Scope)

- Beiträge und andere Einnahmen; Auszahlung von Guthaben an Personen.
- Belege (Fotos, PDF) zu Ausgaben und Ausgabenkategorien.
- Online-Bezahlung und Abgleich mit Bank oder TWINT.
- Automatische Strafen (z. B. bei kurzfristiger Abmeldung oder fehlender Antwort).
- Stornieren, Zahlungserinnerung und Übernahme aus SpielerPlus (siehe [Stornieren, Erinnern und Übernehmen](Teamkasse_Stornieren_Erinnern_Uebernehmen.md)).
- Push-Benachrichtigungen.
- Export (CSV/PDF) und eine vereinsweite Übersicht über alle Teamkassen.

## ❓ Offene Fragen

- [ ] Was nutzen die Teams in SpielerPlus sonst noch bei den Strafen (z. B. wiederkehrende Strafen, Sachstrafen wie «Kuchen»)? → **Vorschlag:** mit zwei bis drei Kassenwart/innen prüfen.

**Entschieden am 24.12.2026**

- [x] Gehören Ausgaben dazu? → Ja.
- [x] Sehen alle Teammitglieder die Ausgaben? → Ja.
- [x] Belege oder Kategorien zu Ausgaben? → Vorerst nicht.
- [x] Können Coaches bestraft werden? → Ja, alle Teammitglieder.
- [x] Sieht der Coach ohne die Rolle Kassenwart/in alle Konten? → Nein, er vergibt nur die Rolle.
- [x] Sind Überzahlungen erlaubt? → Ja, als Guthaben, das mit neuen Strafen verrechnet wird.
- [x] Saisonwechsel? → Daten bleiben beim Team, die Rolle wird neu vergeben.
- [x] Austritt mit offenem Betrag? → Das Konto bleibt (Szenario 16).
- [x] Sehen Erziehungsberechtigte das Konto ihres Kindes? → Ja, nur lesend (Szenario 17).
- [x] Gelöschte Personen? → Einträge behalten und anonymisieren.

## 📏 Schätzung & Priorität

| Feld         | Wert                         |
|--------------|------------------------------|
| Story Points | 8 (Vorschlag)               |
| Priorität    | <!-- Hoch / Mittel / Tief --> |
| Sprint       |                              |

## ☑️ Definition of Ready

- [ ] Story ist verständlich und vom Team besprochen
- [ ] Akzeptanzkriterien sind definiert und testbar
- [ ] Abhängigkeiten sind geklärt
- [ ] Story ist geschätzt
- [ ] Story passt in einen Sprint

## 🏁 Definition of Done

- [ ] Code implementiert und reviewed
- [ ] Alle Akzeptanzkriterien erfüllt
- [ ] Unit- und Integrationstests geschrieben und grün
- [ ] Dokumentation aktualisiert
- [ ] Vom Product Owner abgenommen
