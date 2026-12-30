---
name: CashCtrl abgleichen
about: Anpassungen pro Person bestätigt nach CashCtrl übertragen (neu, geändert, inaktiv)
title: "[Story] CashCtrl_Abgleich"
labels: ["user-story", "needs-refinement"]
assignees: []
---

## 📖 User Story

**Als** Finanzverantwortliche Person (Rolle «Finanzen»)
**möchte ich** pro Mitglied sehen, was sich gegenüber CashCtrl geändert hat, und die Anpassungen bestätigen,
**damit** die Buchhaltung aktuelle Adressen für Rechnungen hat und ich keine Personendaten von Hand nachführen muss.

> **Stand 2026-12-27:** umgesetzt und mit einem nachgebildeten CashCtrl getestet. **Noch nicht gegen ein echtes CashCtrl geprüft**
> (siehe [Setup](../../../documentation/setup.md), «Abgleich mit CashCtrl»). Offen: Code-Review, Datenschutzerklärung, Abnahme.

## 🧭 Kontext & Hintergrund

- Clubhüsli ist die **führende Quelle** für die Personenstammdaten. Der Abgleich läuft **nur in eine Richtung** (Clubhüsli → CashCtrl) und **nie automatisch**: Geschrieben wird nur, was pro Person bestätigt wurde. Änderungen, die in CashCtrl an abgeglichenen Feldern gemacht werden, erscheinen wieder als Anpassung.
- Heute werden Personen in beiden Systemen von Hand gepflegt. Das führt zu veralteten Adressen und doppelten Kontakten.
- Epic: Schnittstellen (siehe [Schnittstellen](../../Schnittstellen.md), «Buchhaltung»)
- Verwandte Stories:
  - [Story] [Rolle Finanzen](../3_done/Rolle_Finanzen.md) (**Voraussetzung**)
  - [Story] [Natürliche Personen verwalten](../3_done/Natürliche_Personen_verwalten.md) (Personennummer, Austritt aus dem Verein)
  - [Story] [Juristische Personen verwalten](../3_done/Juristische_Personen_verwalten.md)
  - [Story] [Saisonwechsel durchführen](../3_done/Saisonwechsel_durchfuehren.md) (Austritt)

### Begriffe

| Begriff | Bedeutung |
|---|---|
| **Aktiv** | Die Person gehört in der **aktuellen Saison** zu mindestens einer Gruppe (Mitgliedschaft ohne Austritt oder mit Austrittsdatum, das noch nicht vorbei ist) |
| **Inaktiv** | Die Person gehört in der aktuellen Saison zu keiner Gruppe |
| **Abzugleichende Person** | Aktive Person oder Person mit bestehender Verknüpfung zu CashCtrl |
| **Verknüpfung** | In Clubhüsli gespeicherte Zuordnung Person ↔ CashCtrl-Kontakt-ID |

Erziehungsberechtigte ohne eigene Gruppenzuordnung werden **nicht** übertragen.

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Anpassungen anzeigen
    - **Gegeben** ich bin als Finanzen oder Admin angemeldet,
    - **Wenn** ich die Ansicht «CashCtrl» öffne,
    - **Dann** sehe ich pro Mitglied mit Abweichungen eine Zeile mit der Art (neu, geändert, inaktiv, wieder aktiv) und je Feld «alt → neu»,
    - **Und** Personen ohne Abweichung erscheinen nicht,
    - **Und** in CashCtrl wird noch nichts verändert.

- [x] **Szenario 2:** Pro Person bestätigen
    - **Gegeben** die Ansicht zeigt Anpassungen für mehrere Personen,
    - **Wenn** ich die Anpassungen einer Person bestätige,
    - **Dann** wird nur dieser Kontakt in CashCtrl geschrieben und die Zeile verschwindet,
    - **Und** nicht bestätigte Anpassungen bleiben unverändert stehen.

- [x] **Szenario 3:** Erstabgleich ohne Duplikate
    - **Gegeben** in CashCtrl gibt es bereits Kontakte und eine Person hat noch keine Verknüpfung,
    - **Wenn** ich die Ansicht öffne,
    - **Dann** wird bei Übereinstimmung von Personennummer, E-Mail oder Name (bzw. Firmenname) der passende Kontakt vorgeschlagen,
    - **Und** ich wähle pro Person «verknüpfen» oder «neu erstellen»; ohne Entscheid wird nichts erstellt oder geändert,
    - **Und** beim Verknüpfen wird die Nummer des CashCtrl-Kontakts als Personennummer in Clubhüsli gespeichert; eine abweichende bisherige Nummer wird ersetzt und vorher als «alt → neu» angezeigt.

- [x] **Szenario 4:** Neue Person erstellen
    - **Gegeben** eine aktive Person hat weder eine Verknüpfung noch einen passenden Kontakt in CashCtrl,
    - **Wenn** ich eine Kategorie aus der Liste von CashCtrl wähle und die Anpassung «neu» bestätige,
    - **Dann** wird der Kontakt in dieser Kategorie erstellt und die Verknüpfung gespeichert,
    - **Und** die Personennummer des Kontakts wird in Clubhüsli gespeichert,
    - **Und** ohne gewählte Kategorie kann ich nicht bestätigen.

- [x] **Szenario 4a:** Personennummer bereits vergeben
    - **Gegeben** die Nummer des CashCtrl-Kontakts ist in Clubhüsli schon bei einer anderen Person erfasst,
    - **Wenn** ich «verknüpfen» bestätige,
    - **Dann** wird nicht verknüpft, und ich sehe, welche Person die Nummer hat.

- [x] **Szenario 5:** Änderungen nachführen
    - **Gegeben** bei einer verknüpften Person weichen Vorname, Nachname, Firmenname, Kontaktperson, Adresse oder E-Mail vom Kontakt in CashCtrl ab,
    - **Wenn** ich die Anpassung bestätige,
    - **Dann** wird der Kontakt in CashCtrl aktualisiert,
    - **Und** alle übrigen Angaben in CashCtrl (z. B. Kategorie, Bankverbindung, weitere Adressen und Kontaktwege, Notizen, Zusatzfelder) bleiben unverändert.

- [x] **Szenario 6:** Inaktiv setzen
    - **Gegeben** eine verknüpfte Person ist inaktiv (siehe Begriffe), ihr Kontakt in CashCtrl aber aktiv,
    - **Wenn** ich die Anpassung «inaktiv» bestätige,
    - **Dann** wird der Kontakt in CashCtrl als inaktiv markiert, **nicht gelöscht**.

- [x] **Szenario 7:** Wieder aktiv
    - **Gegeben** eine in CashCtrl inaktive, verknüpfte Person gehört in der aktuellen Saison wieder zu einer Gruppe,
    - **Wenn** ich die Anpassung «wieder aktiv» bestätige,
    - **Dann** wird derselbe Kontakt aktiv gesetzt und aktualisiert; es entsteht kein zweiter Kontakt.

- [x] **Szenario 8:** In Clubhüsli gelöschte Person
    - **Gegeben** eine verknüpfte Person wurde in Clubhüsli gelöscht,
    - **Wenn** ich die Ansicht öffne,
    - **Dann** wird für ihren Kontakt die Anpassung «inaktiv» vorgeschlagen (nicht löschen, wegen bestehender Belege).

- [x] **Szenario 9:** Erziehungsberechtigte
    - **Gegeben** eine erziehungsberechtigte Person ohne eigene Gruppenzuordnung und ohne Verknüpfung,
    - **Wenn** ich die Ansicht öffne,
    - **Dann** erscheint sie nicht.

- [x] **Szenario 10:** Fehlerbehandlung
    - **Gegeben** CashCtrl ist nicht erreichbar oder lehnt einen Kontakt ab,
    - **Wenn** ich die Ansicht öffne oder eine Anpassung bestätige,
    - **Dann** sehe ich eine verständliche Meldung, und die Anpassung bleibt offen.

- [x] **Szenario 11:** Berechtigung
    - **Gegeben** ich habe weder die Rolle Finanzen noch Admin,
    - **Wenn** ich die Ansicht «CashCtrl» oder die zugehörige API aufrufe,
    - **Dann** erhalte ich keinen Zugriff (`401` ohne Anmeldung, sonst `403`).

## 🗂️ Datenanforderungen / Attribute

### Abgleich der Felder

| Clubhüsli | CashCtrl | Regel |
|---|---|---|
| Vorname, Nachname | `firstName`, `lastName` | natürliche Person, max. 50 Zeichen |
| Name (juristische Person) | `company` | in CashCtrl max. 100 Zeichen, in Clubhüsli 200: kürzen und Warnung anzeigen |
| Kontaktperson | `firstName`, `lastName` | juristische Person |
| Adresse, PLZ, Ort, Land | `addresses`, Typ `MAIN` | mehrzeilige Adresse bleibt mehrzeilig; Land von ISO-2 (`CH`) auf ISO-3 (`CHE`) umwandeln; ohne vollständige Adresse wird keine übertragen und keine vorhandene entfernt |
| E-Mail | `contacts`, Typ `EMAIL_INVOICE` | Haupt-E-Mail (`email`), nicht die Kontakt-E-Mail; leere E-Mail entfernt keine vorhandene |
| Personennummer | `nr` | beim Erstellen mitgeben, wenn vorhanden, sonst vergibt CashCtrl die Nummer; beim Erstellen und Verknüpfen wird die Nummer aus CashCtrl in Clubhüsli gespeichert |
| Aktiv/Inaktiv (abgeleitet) | `isInactive` | `true` bei inaktiven und gelöschten Personen |

### Neue Daten in Clubhüsli

| Attribut | Typ | Beschreibung |
|---|---|---|
| `person_id` | BINARY(16), eindeutig | verknüpfte Person; die Verknüpfung bleibt beim Löschen der Person erhalten, bis «inaktiv» bestätigt ist |
| `cashctrl_id` | INT, eindeutig | ID des Kontakts in CashCtrl |
| `synced_at` | DATETIME | letzte bestätigte Übertragung |

## 🎨 Design / Mockups

Neue Ansicht «CashCtrl» (nur Finanzen und Admin): eine Zeile pro Mitglied mit Art und Abweichungen «alt → neu» und Schaltfläche «Bestätigen», beim Erstabgleich «Verknüpfen» bzw. «Neu erstellen». Bei neuen Personen ist vor dem Bestätigen die Kategorie auszuwählen; die Auswahlliste zeigt die Kategorien als Baum (Unterkategorien eingerückt). Jede Zeile zeigt die Gruppen der Person aus Clubhüsli (nur Anzeige, sie werden nicht übertragen).

## 🛠️ Technische Hinweise

- **API:** [CashCtrl REST API](https://app.cashctrl.com/static/help/en/api/index.html), Basis `https://<organisation>.cashctrl.com/api/v1`, HTTP Basic Auth (API-Key als Benutzername, leeres Passwort). Die API setzt ein PRO-Abo voraus.
- **Endpunkte:** `GET person/list.json` (seitenweise mit `start`/`limit`), `GET person/read.json`, `POST person/create.json`, `POST person/update.json`. `person/delete.json` wird nie verwendet.
- **Vergleich:** Die Abweichungen werden beim Öffnen der Ansicht gegen den aktuellen Stand in CashCtrl berechnet. Zu prüfen ist, ob `person/list.json` Adressen und Kontaktwege liefert; sonst braucht es `person/read.json` pro Kontakt.
- **Update ersetzt den ganzen Datensatz:** Nicht mitgeschickte Felder werden geleert. Vor jedem Update den Kontakt lesen, nur die Felder der Tabelle oben ersetzen und alles andere zurückschicken. Das gilt auch für das reine Inaktiv-Setzen.
- **Fehler:** Validierungsfehler kommen mit HTTP 200 und `"success": false`; deshalb immer den Inhalt prüfen. Bei `429` mit Wartezeit wiederholen (ein Limit ist nicht dokumentiert).
- **Nummernkreis:** Beim Erstellen ohne Personennummer ist zu prüfen, ob `sequenceNumberId` nötig ist; die vergebene Nummer danach mit `person/read.json` lesen. `nr` darf in CashCtrl 50 Zeichen lang sein, die Personennummer nur 20 (Buchstaben, Ziffern, `.`, `/`, `-`): unpassende Nummern melden, nicht kürzen.
- **Kategorien:** Auswahlliste über `GET person/category/list.json`.
- **Konfiguration:** Organisation und API-Key in `config/config.php`; der Key erscheint weder im Frontend noch in Protokollen.
- **Umsetzung:** kein Cron-Job; Logik in einem Service mit austauschbarem HTTP-Client, damit die Tests ohne CashCtrl laufen. Migration mit `USE clubhuesli;`.
- **Datenschutz:** Mit dem Abgleich gehen Personendaten an einen externen Dienst. Datenschutzerklärung prüfen.

## 🚫 Nicht im Umfang (Out of Scope)

- Rückimport von Änderungen aus CashCtrl
- Automatischer Abgleich und Sammelbestätigung für mehrere Personen
- Erziehungsberechtigte ohne eigene Gruppenzuordnung
- Telefonnummer (in [Schnittstellen](../../Schnittstellen.md) erwähnt)
- Übertragung der Gruppen oder Teams nach CashCtrl (in [Schnittstellen](../../Schnittstellen.md) erwähnt; eigene Story)
- Rechnungen, Mitgliederbeiträge, Zahlungen
- Löschen oder Zusammenführen von Kontakten in CashCtrl

## ❓ Offene Fragen

- [x] Welche E-Mail wird übertragen? → **Die Haupt-E-Mail** (`email`).
- [x] Wird die Nummer aus CashCtrl als Personennummer übernommen? → **Ja.** Viele Personen existieren schon in CashCtrl; ihre Nummer wird für künftige Abgleiche in Clubhüsli gespeichert, ebenso die Nummer neu erstellter Kontakte.
- [x] Welche Kategorie erhalten neue Kontakte? → **Sie wird beim Bestätigen gewählt.**

## 📏 Schätzung & Priorität

| Feld         | Wert                         |
|--------------|------------------------------|
| Story Points | 8                            |
| Priorität    | Mittel                       |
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
- [x] Unit- und Integrationstests geschrieben und grün
- [x] Dokumentation aktualisiert
- [ ] Vom Product Owner abgenommen
