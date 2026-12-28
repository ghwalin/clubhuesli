---
name: J+S Anmeldung
about: Ein J+S-Angebot mit Kursen, Leitenden und Teilnehmenden vorbereiten und anmelden
title: "[Story] JS_Anmeldung"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Umgesetzt und getestet (`tests/unit/JsApiTest.php`, `tests/behat/ui/js_anmeldung.feature`). Datenbank: `database/migrations/2026-12-28_2_js_offer.sql`. Ergänzend zur Story lassen sich Angebote bearbeiten und, solange sie in Vorbereitung sind, löschen. Als fehlende Angaben gelten J+S-Nummer, AHV-Nummer, Geburtsdatum und Adresse, bis die NDS-Pflichtfelder geklärt sind.

## 📖 User Story

**Als** J+S Koordination oder Administrator
**möchte ich** das J+S-Angebot einer Saison mit seinen Kursen (Teams), Leitenden und Teilnehmenden zusammenstellen und als angemeldet festhalten,
**damit** die Anmeldung in der Nationalen Datenbank Sport (NDS) rechtzeitig und vollständig erfolgt und später abgerechnet werden kann.

## 🧭 Kontext & Hintergrund

- Epic: J+S-Abrechnung (Anmeldung → [Anwesenheitskontrolle](JS_Anwesenheitskontrolle.md) → [Abschluss](JS_Abschluss.md))
- Die Anmeldung selbst geschieht in der NDS; Clubhüsli liefert die Daten und hält den Stand fest. Eine direkte Schnittstelle zur NDS ist nicht vorgesehen.
- Rolle: «J+S Koordination» (`js_coordinator`, angelegt; nur Admins vergeben sie).
- Ein Angebot ist vor Beginn anzumelden (in der Praxis mindestens 30 Tage vorher; Frist mit der kantonalen Sportfachstelle prüfen).

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Angebot anlegen
    - **Gegeben** ich bin als J+S Koordination oder Administrator angemeldet
    - **Wenn** ich für eine Saison ein Angebot mit Bezeichnung, Zeitraum und Nutzergruppe erfasse und Teams als Kurse zuordne
    - **Dann** wird es mit dem Status «in Vorbereitung» gespeichert
- [x] **Szenario 2:** Personen übernehmen
    - **Gegeben** ein Kurs ist einem Team zugeordnet
    - **Wenn** ich den Kurs öffne
    - **Dann** sehe ich die Coaches des Teams als Leitende und die Spielerinnen als Teilnehmende und kann einzelne Personen abwählen
- [x] **Szenario 3:** Fehlende Angaben
    - **Gegeben** bei Personen fehlen Angaben, die die NDS verlangt (z. B. J+S-Nummer, AHV-Nummer, Geburtsdatum, Adresse)
    - **Wenn** ich den Kurs öffne
    - **Dann** sind diese Personen markiert und die fehlenden Angaben genannt
- [x] **Szenario 3a:** AHV-Nummer erfassen
    - **Gegeben** ich bin als J+S Koordination oder Administrator angemeldet
    - **Wenn** ich bei einer Person des Angebots die AHV-Nummer erfasse oder korrigiere und speichere
    - **Dann** wird sie geprüft, gespeichert und mir angezeigt; Coaches sehen sie nicht
- [x] **Szenario 3b:** Sichtbare Personendaten
    - **Gegeben** ich habe nur die Rolle J+S Koordination
    - **Wenn** ich eine Person eines J+S-Angebots oder seiner Teams öffne
    - **Dann** sehe ich Name, Geburtsdatum, Adresse, Kontaktangaben, AHV- und J+S-Nummer und kann nur die AHV- und J+S-Nummer ändern
    - **Und** Notiz, Foto-Einwilligung, Erziehungsberechtigte und Rollen sind mir nicht zugänglich, ebenso wenig alle übrigen Personen
- [x] **Szenario 4:** Als angemeldet markieren
    - **Gegeben** das Angebot ist in Vorbereitung
    - **Wenn** ich es als angemeldet markiere und die Angebotsnummer der NDS erfasse
    - **Dann** werden Status, Datum und bearbeitende Person festgehalten
- [x] **Szenario 5:** Erinnerung an die Frist
    - **Gegeben** ein Angebot ist noch nicht angemeldet
    - **Wenn** sein Beginn weniger als 30 Tage entfernt ist
    - **Dann** wird es in der Übersicht als dringend hervorgehoben
- [x] **Szenario 6:** Keine Berechtigung
    - **Gegeben** ich habe weder die Rolle J+S Koordination noch Admin
    - **Wenn** ich die Anmeldung aufrufe
    - **Dann** wird der Zugriff abgelehnt (`403 Forbidden`)

## 🗂️ Datenanforderungen / Attribute

| Attribut        | Typ   | Pflicht | Validierung / Regeln                                  | Beispiel       |
|-----------------|-------|---------|-------------------------------------------------------|----------------|
| Bezeichnung     | Text  | ✅      | max. 100 Zeichen                                      | Unihockey 2026/27 |
| Saison          | Ref.  | ✅      | bestehende Saison                                     | 2026/27        |
| Beginn, Ende    | Datum | ✅      | Ende nach Beginn                                      | 01.08.2026     |
| Nutzergruppe    | Enum  | ✅      | gemäss NDS                                            | NG 1           |
| Angebotsnummer  | Text  | ❌      | von der NDS vergeben                                  |                |
| Status          | Enum  | ✅      | in Vorbereitung / angemeldet / abgeschlossen          | angemeldet     |

## 🛠️ Technische Hinweise

- Neue Tabellen für Angebot, Kurs (→ Team) und Kurspersonen; Migration mit `USE clubhuesli;`.
- Die J+S-Nummer (`team_member.js_number`) ist vorhanden. Es ist zu prüfen, ob sie der Personennummer der NDS entspricht.

## 🚫 Nicht im Umfang (Out of Scope)

- Automatische Übermittlung an die NDS.

## ❓ Offene Fragen

- [x] Ist mit «Anmeldung» die Anmeldung des Angebots gemeint oder die Anmeldung einzelner Personen? → **Die Anmeldung des J+S-Angebots.**
- [x] Darf die J+S Koordination die AHV-Nummer sehen und erfassen? → **Ja.**
- [x] Welche Personendaten darf die J+S Koordination sonst sehen und ändern? → **Nur Personen aus J+S-Angeboten und deren Teams:** sehen darf sie Name, Geburtsdatum, Adresse, Kontaktangaben, AHV- und J+S-Nummer; ändern nur AHV- und J+S-Nummer (Szenario 3b).
- [x] Welche Anmeldeanforderungen gelten für die Rolle? → **Wie für Admin und Geschäftsstelle** (Passkey oder Microsoft; das Passwort nur 14 Tage ab der Rollenzuweisung; umgesetzt).
- [ ] Welche Angaben verlangt die NDS pro Person? *(zurückgestellt)*
- [ ] In welche Nutzergruppe fallen die Teams? *(zurückgestellt)*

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
