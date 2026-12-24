---
name: Teamkasse stornieren, erinnern, übernehmen
about: Falsche Einträge der Teamkasse stornieren, an offene Beträge erinnern und den Stand aus SpielerPlus übernehmen
title: "[Story] Teamkasse_Stornieren_Erinnern_Uebernehmen"
labels: ["user-story", "needs-refinement"]
assignees: []
---
## 📖 User Story

**Als** Kassenwart/in eines Teams
**möchte ich** falsche Einträge stornieren, an offene Beträge erinnern und den Stand aus SpielerPlus übernehmen,
**damit** die Teamkasse stimmt, offene Strafen bezahlt werden und das Team ohne Verlust umsteigen kann.

> **Status:** Umgesetzt (24.12.2026), Tests in `tests/behat/features/teamkasse_stornieren.feature` und `tests/behat/ui/teamkasse.feature`. Code-Review, Sichtprüfung und Abnahme offen. **Datenbank:** `database/migrations/2026-12-24_team_cash_cancel.sql`. **Entscheide bei der Umsetzung:** Beim Stornieren eines Übertrags geht keine Mail raus; Überträge sind mit `carried_over` markiert.

## 🧭 Kontext & Hintergrund

Zweiter Teil der Teamkasse. Er baut auf [Teamkasse verwalten](Teamkasse.md) auf (Rolle Kassenwart/in, Strafenkatalog, Strafen, Zahlungen, Ausgaben, Kontoansichten). Für den Umstieg eines Teams von SpielerPlus braucht es beide Teile.

- Epic: Teamkasse
- Verwandte Stories:
  - [Story] [Teamkasse verwalten](Teamkasse.md) (Teil 1 des Epics)
  - [Story] [Terminerinnerungen per Mail](Terminerinnerungen_per_Mail.md) (E-Mail-Versand)

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Strafe, Zahlung oder Ausgabe stornieren
    - **Gegeben** ich bin als Kassenwart/in angemeldet und eine Strafe, Zahlung oder Ausgabe wurde falsch erfasst,
    - **Wenn** ich sie storniere und einen Grund angebe,
    - **Dann** bleibt der Eintrag sichtbar, wird aber als storniert markiert,
    - **Und** Kassenstand und offene Beträge werden neu berechnet,
    - **Und** bei Strafen und Zahlungen wird die betroffene Person benachrichtigt.

- [ ] **Szenario 2:** Zahlungserinnerung
    - **Gegeben** ich bin als Kassenwart/in angemeldet und eine Person hat offene Strafen,
    - **Wenn** ich auf «Erinnern» klicke (einzeln oder für alle mit offenen Beträgen),
    - **Dann** erhalten diese Personen eine Benachrichtigung mit dem offenen Betrag und den Zahlungsinfos des Teams.

- [ ] **Szenario 3:** Stand aus SpielerPlus übernehmen
    - **Gegeben** ich bin als Kassenwart/in angemeldet und das Team stellt von SpielerPlus um,
    - **Wenn** ich Stichtag, Kassenstand und die offenen Beträge je Person erfasse,
    - **Dann** beginnt der Kassenstand mit diesem Anfangsbestand,
    - **Und** jeder offene Betrag erscheint als Eintrag «Übertrag SpielerPlus» im Spielerkonto,
    - **Und** ein Guthaben erscheint als Zahlung «Übertrag SpielerPlus», ohne den Kassenstand zu erhöhen,
    - **Und** dafür werden keine Benachrichtigungen verschickt,
    - **Und** ich kann die Übernahme korrigieren: Überträge stornieren und neu erfassen, Stichtag und Anfangsbestand ändern.

- [ ] **Szenario 4:** Ungültige Eingaben
    - **Gegeben** ich bin als Kassenwart/in angemeldet,
    - **Wenn** ich ohne Grund storniere oder bei der Übernahme einen Betrag mit mehr als zwei Nachkommastellen erfasse,
    - **Dann** wird nichts gespeichert und ich sehe eine verständliche Meldung.

- [ ] **Szenario 5:** Zugriff
    - **Gegeben** ich bin angemeldet, aber nicht Kassenwart/in des Teams,
    - **Wenn** ich storniere, erinnere oder den Stand übernehme (auch direkt über die API),
    - **Dann** wird der Zugriff verweigert.

## 🗂️ Datenanforderungen / Attribute

Ergänzungen zu den Tabellen aus [Teamkasse verwalten](Teamkasse.md).

| Tabelle | Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|---|
| `team_cash` | `opening_balance` | Decimal | ja | Kassenstand aus SpielerPlus am Stichtag, Default `0.00` |
| `team_cash` | `opening_date` | Date | nein | Stichtag der Übernahme |
| `fine_payment` | `carried_over` | Boolean | ja | Guthaben aus SpielerPlus, Default `false` |
| `fine`, `fine_payment`, `cash_expense` | `cancelled_by`, `cancelled_at`, `cancel_reason` | | nein | Gesetzt bei Stornierung |

**Berechnete Werte:** Stornierte Einträge zählen nicht. Kassenstand = `opening_balance` + Summe aller Zahlungen ohne `carried_over` − Summe aller Ausgaben.

## 🛠️ Technische Hinweise

- **Stornieren statt löschen:** Strafen, Zahlungen und Ausgaben werden nie gelöscht.
- **Übertrag:** Ein offener Betrag aus SpielerPlus ist eine `fine` ohne `fine_type_id` mit dem Grund «Übertrag SpielerPlus».
- **Benachrichtigungen** sind E-Mails über die Warteschlange `mail_queue`. Die Zahlungserinnerung enthält `payment_info`.
- **Migration:** neues Skript unter `database/migrations/`, `database/schema.sql` und `database/schema_behat.sql` nachführen.

## 🔗 Voraussetzung

- [Teamkasse verwalten](Teamkasse.md) ist umgesetzt.

## 🚫 Nicht im Umfang (Out of Scope)

- Automatischer Import aus SpielerPlus (die Übernahme erfolgt von Hand).
- Automatische, zeitgesteuerte Zahlungserinnerungen und Push-Benachrichtigungen.

## ❓ Offene Fragen

**Entschieden am 24.12.2026**

- [x] Wie werden Guthaben aus SpielerPlus übernommen? → Als Zahlung «Übertrag SpielerPlus», ohne den Kassenstand zu erhöhen.
- [x] Kann die Übernahme korrigiert werden? → Ja, Überträge stornieren und neu erfassen; Stichtag und Anfangsbestand sind änderbar.

## 📏 Schätzung & Priorität

| Feld         | Wert                         |
|--------------|------------------------------|
| Story Points | 5 (Vorschlag)               |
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
