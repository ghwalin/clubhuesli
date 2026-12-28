---
name: J+S Abschluss
about: Anwesenheitskontrolle prüfen, für die NDS exportieren und das Angebot abschliessen
title: "[Story] JS_Abschluss"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Umgesetzt und getestet (`tests/unit/JsApiTest.php`, `tests/behat/ui/js_abschluss.feature`). Datenbank: `database/migrations/2026-12-28_4_js_settlement.sql`. Die Dateien sind noch **nicht in der NDS erprobt**.

## 📖 User Story

**Als** J+S Koordination oder Administrator
**möchte ich** die Anwesenheitskontrollen eines Angebots prüfen, für die NDS exportieren und das Angebot abschliessen,
**damit** der Verein die J+S-Beiträge fristgerecht erhält.

## 🧭 Kontext & Hintergrund

- Epic: J+S-Abrechnung ([Anmeldung](JS_Anmeldung.md) → [Anwesenheitskontrolle](JS_Anwesenheitskontrolle.md) → Abschluss)
- Der Abschluss erfolgt in der NDS; Clubhüsli liefert die CSV-Datei und hält den Stand fest.
- Die Abrechnung ist in der Praxis innert 30 Tagen nach Ende des Angebots einzureichen (Frist mit der kantonalen Sportfachstelle prüfen).

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Prüfung
    - **Gegeben** ich bin als J+S Koordination oder Administrator angemeldet
    - **Wenn** ich den Abschluss eines Angebots öffne
    - **Dann** sehe ich pro Kurs fehlende Kontrollen, Personen ohne Personennummer und ungültige Angaben (z. B. unzulässige Dauer)
- [x] **Szenario 2:** Export
    - **Gegeben** ein Kurs hat vollständige Kontrollen
    - **Wenn** ich ihn exportiere
    - **Dann** erhalte ich eine CSV-Datei mit der Kopfzeile und den Spalten `PERSONENNUMMER`, `FUNKTION`, `DATUM`, `AKTIVITAETSTYP`, `ZEIT`, `DAUER`, `ORT` in dieser Reihenfolge
- [x] **Szenario 2a:** Aktivitätenexport
    - **Gegeben** ein Kurs hat vollständige Kontrollen
    - **Wenn** ich die Aktivitäten exportiere
    - **Dann** erhalte ich eine CSV-Datei mit den Spalten `AKTIVITAETSTYP`, `DATUM`, `ZEIT`, `DAUER`, `ORT`, `FOKUS` und einer Zeile je Aktivität mit Anwesenden; `FOKUS` bleibt leer
- [x] **Szenario 3:** Unvollständiger Export
    - **Gegeben** bei Personen mit Anwesenheit fehlt die Personennummer
    - **Wenn** ich exportiere
    - **Dann** werde ich darauf hingewiesen und die Datei wird nicht erzeugt
- [x] **Szenario 3a:** Personenexport
    - **Gegeben** ein Kurs hat Leitende und Teilnehmende
    - **Wenn** ich die Personen exportiere
    - **Dann** erhalte ich eine CSV-Datei für den Personenimport der NDS (Spalten gemäss Importvorlage der NDS)
- [x] **Szenario 4:** Abschliessen
    - **Gegeben** die Daten sind in der NDS importiert und abgeschlossen
    - **Wenn** ich das Angebot in Clubhüsli als abgeschlossen markiere
    - **Dann** werden Datum und Person festgehalten und die Kontrollen schreibgeschützt
- [x] **Szenario 5:** Wieder öffnen
    - **Gegeben** ein Angebot wurde zu früh abgeschlossen
    - **Wenn** die J+S Koordination oder ein Administrator es wieder öffnet
    - **Dann** sind die Kontrollen wieder änderbar und der Vorgang wird protokolliert
- [x] **Szenario 6:** Keine Berechtigung
    - **Gegeben** ich bin Coach ohne weitere Rolle
    - **Wenn** ich den Abschluss aufrufe
    - **Dann** wird der Zugriff abgelehnt (`403 Forbidden`)

## 🛠️ Technische Hinweise

- Der Import in der NDS setzt voraus, dass Leitende, Teilnehmende und Aktivitäten im Kurs bereits vorhanden sind; dafür braucht es allenfalls eigene Exporte.
- Trennzeichen und Zeichenkodierung nennt das Merkblatt nicht: erzeugt wird «CSV UTF-8» (mit BOM) mit Semikolon; mit einem Probelauf in der NDS prüfen.
- Spalten und zulässige Dauer nach den BASPO-Merkblättern «Personenimport Jugendausbildung» (26.07.2024) und «Import der Anwesenheitskontrolle» (11.09.2023). Angenommen wird eine Hauptsportart nach Art. 1 Abs. 1 J+S-V-BASPO; für NG 3 nennt das Merkblatt nichts, dort gelten die Werte von NG 1.
- Geschlecht, Nationalität und Muttersprache sind Daten des Teammitglieds und werden in Erfassung und Anzeige wie die AHV-Nummer behandelt. PEID wird nicht erfasst: ohne AHV-Nummer ist kein Personenexport möglich.
- Datumsformat `TT.MM.JJJJ`, Zeit `HH:MM`.

## 🔌 Automatisches Hochladen in die NDS (geprüft am 28.12.2026)

- **Nicht möglich.** Die [Standard-Schnittstelle (API)](https://www.jugendundsport.ch/dam/de/sd-web/V6We-4cu5GWa/220520_dokumentation_standardschnittstelle_DE.pdf) (V 2.0, 2022) ist nur lesend, liefert nur Kurse der Kaderbildung und steht nur Partnern des BASPO offen.
- Für die Jugendausbildung gibt es [CSV-Importe in der NDS](https://www.jugendundsport.ch/de/datenimport) für Personen, Aktivitäten und AWK, in dieser Reihenfolge. Für Angebote und Kurse ist kein Import aufgeführt; sie werden in der NDS erfasst.
- Ein Import überschreibt, was im Kurs schon erfasst ist. BASPO empfiehlt, erst nach Kursende zu importieren.
- Clubhüsli erzeugt alle drei Dateien. Die Aktivitäten folgen dem BASPO-Merkblatt «Import der Aktivitäten» (Stand in der Datei: 28.03.2023).

## 🚫 Nicht im Umfang (Out of Scope)

- Verbuchen und Verteilen der J+S-Beiträge.

## ❓ Offene Fragen

- [x] Braucht es einen Personenexport? → **Ja** (Szenario 3a).
- [ ] Braucht es einen Export der Aktivitäten? → Zuerst mit einem Probelauf in der NDS klären.
- [x] Darf die J+S Koordination ein abgeschlossenes Angebot wieder öffnen? → **Ja**, mit Eintrag im Protokoll.

## 📏 Schätzung & Priorität

| Feld         | Wert                         |
|--------------|------------------------------|
| Story Points | <!-- 1, 2, 3, 5, 8, 13 -->   |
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
