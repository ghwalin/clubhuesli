---
name: Teamkasse
about: Strafen eines Teams erfassen und deren Bezahlung verfolgen
title: "[Story] Teamkasse_Strafen"
labels: ["user-story", "needs-refinement"]
assignees: []
---
## 📖 User Story

**Als** Kassenwart/in eines Teams
**möchte ich** Strafen in der internen Vereinsapplikation vergeben und verbuchen, wer sie bezahlt hat,
**damit** jederzeit klar ist, wie viel Geld in der Teamkasse ist und wer noch offene Strafen hat.

**Als** Spieler/in
**möchte ich** meine Strafen und meinen offenen Betrag in der Vereinsapplikation sehen,
**damit** ich weiss, was ich noch bezahlen muss, und nachvollziehen kann, wofür.

## 🧭 Kontext & Hintergrund

Heute führen die Teams ihre Strafen in der SpielerPlus-App: Strafenkatalog, vergebene Strafen und Zahlungen.

Die Teamkasse wird ausschliesslich über Strafen gefüllt (z. B. Zuspätkommen, vergessene Ausrüstung, kurzfristige Abmeldung). Der Funktionsumfang soll mindestens abdecken, was die Teams heute in SpielerPlus nutzen. Beiträge, Ausgaben und andere Einnahmen sind nicht Teil dieser Story. Es fliesst kein echtes Geld über die App, Zahlungen werden von der Kassenwart/in manuell verbucht.

Die Kasse unterscheidet zwei Sichten:
- **Teamkasse:** Summe aller bezahlten Strafen (Kassenstand) und Summe aller offenen Strafen.
- **Spielerkonto:** pro Spieler/in die vergebenen Strafen und Zahlungen, daraus ergibt sich der offene Betrag.

- Epic: Teamkasse
- Verwandte Stories:


## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Rolle Kassenwart/in
    - **Gegeben** ich bin Coach eines Teams,
    - **Wenn** ich einem Teammitglied die Rolle «Kassenwart/in» gebe,
    - **Dann** kann diese Person Strafen und Zahlungen verwalten,
    - **Und** Spieler/innen ohne diese Rolle sehen nur ihr eigenes Spielerkonto, den Kassenstand und den Strafenkatalog.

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
    - **Und** ich sehe alle Strafen und Zahlungen chronologisch und kann nach Person, Strafe und Zeitraum filtern.

- [ ] **Szenario 9:** Eigenes Spielerkonto ansehen
    - **Gegeben** ich bin als Spieler/in angemeldet,
    - **Wenn** ich die Teamkasse öffne,
    - **Dann** sehe ich meinen offenen Betrag und alle meine Strafen und Zahlungen mit Datum und Grund,
    - **Und** ich sehe die Strafen anderer Spieler/innen nicht.

- [ ] **Szenario 10:** Strafe oder Zahlung stornieren
    - **Gegeben** ich bin als Kassenwart/in angemeldet und eine Strafe oder Zahlung wurde falsch erfasst,
    - **Wenn** ich sie storniere und einen Grund angebe,
    - **Dann** bleibt der Eintrag sichtbar, wird aber als storniert markiert,
    - **Und** Kassenstand und offene Beträge werden neu berechnet,
    - **Und** die betroffene Person wird benachrichtigt.

- [ ] **Szenario 11:** Zahlungserinnerung
    - **Gegeben** ich bin als Kassenwart/in angemeldet und eine Person hat offene Strafen,
    - **Wenn** ich auf «Erinnern» klicke (einzeln oder für alle mit offenen Beträgen),
    - **Dann** erhalten diese Personen eine Benachrichtigung mit dem offenen Betrag und den Zahlungsinfos des Teams.


## 🗂️ Datenanforderungen / Attribute

**Teamkasse (pro Team)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | UUID | ja | Eindeutige ID |
| `teamId` | UUID | ja | Referenz auf das Team |
| `waehrung` | String (ISO 4217) | ja | Default: `CHF` |
| `zahlungsinfos` | Text | nein | z. B. IBAN, TWINT-Nummer der Kasse |
| `anfangsbestand` | Decimal | ja | Kassenstand aus SpielerPlus am Stichtag, Default `0.00` |
| `stichtagMigration` | Date
