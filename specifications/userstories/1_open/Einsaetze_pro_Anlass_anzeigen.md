---
name: 📘 Einsätze pro Anlass anzeigen
about: Jeder Benutzer sieht die offenen und abgedeckten Einsätze pro Anlass; die Koordinatorin zusätzlich die Statistik
title: "[Story] Einsätze pro Anlass anzeigen"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Offen.

## 📖 User Story

**Als** angemeldeter Benutzer
**möchte ich** pro Anlass sehen, welche Einsätze offen und welche abgedeckt sind,
**damit** ich erkenne, wo noch Hilfe gebraucht wird, und mich direkt anmelden kann.

**Als** Helferkoordinatorin
**möchte ich** zusätzlich die Statistik der vorgegebenen und der angemeldeten Einsätze pro Anlass sehen,
**damit** ich weiss, wo ich nachfassen muss, bevor der Anlass stattfindet.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Grundlage: `../../models/helpers.md`; die Einsätze entstehen in [Anlass erfassen und Einsätze generieren](Anlass_erfassen_und_Einsaetze_generieren.md), die Anmeldung in [Für einen Einsatz anmelden](Fuer_Einsatz_anmelden.md)
- **Vorgegeben** = Anzahl der generierten Einsätze (Soll). **Angemeldet / abgedeckt** = Einsätze mit zugewiesenem Helfer (Ist). **Offen** = Soll − Ist.
- Diese Ansicht ist der Einstieg in die Anmeldung: Was offen ist, ist anmeldbar.
- Die Statistik bezieht sich auf den **Anlass** (Soll/Ist der Einsätze). Der Stand pro Spielerin (Pflichteinsätze) ist Thema von [Pflichteinsätze festlegen](Pflichteinsaetze_festlegen.md).

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Anlassliste
    - **Gegeben** ich bin als Benutzer angemeldet
    - **Wenn** ich die Helfereinsätze öffne
    - **Dann** sehe ich die künftigen aktiven Anlässe mit Bezeichnung, Datum, Zeit und dem Stand der Einsätze (z. B. «5 von 9 abgedeckt»)
- [ ] **Szenario 2:** Einsätze eines Anlasses
    - **Gegeben** der Anlass «Jun-D-Turnier» hat 3 Schichten mit je 3 Einsätzen
    - **Wenn** ich den Anlass öffne
    - **Dann** sehe ich die Einsätze **nach Schicht gruppiert**, je mit Bezeichnung, Start- und Endzeit und dem Zustand «offen» oder «abgedeckt»
- [ ] **Szenario 3:** Namen der Helfer sichtbar
    - **Gegeben** ein Einsatz ist von Peter Muster übernommen
    - **Wenn** ich den Anlass öffne
    - **Dann** sehe ich beim Einsatz den Namen des Helfers; weitere Personendaten (Telefon, E-Mail, Geburtsdatum) werden nicht angezeigt
- [ ] **Szenario 4:** Nur offene Einsätze filtern
    - **Gegeben** ich öffne einen Anlass mit 9 Einsätzen, davon 5 abgedeckt
    - **Wenn** ich den Filter «nur offene» setze
    - **Dann** sehe ich die 4 offenen Einsätze
- [ ] **Szenario 5:** Nicht anmeldbare Einsätze erkennbar
    - **Gegeben** ein offener Einsatz verlangt die Gruppe «Spielsekretärin» und ich bin nicht Mitglied dieser Gruppe
    - **Wenn** ich den Anlass öffne
    - **Dann** sehe ich den Einsatz als offen, aber mit dem Hinweis «Gruppe «Spielsekretärin» erforderlich» und ohne Schaltfläche zum Anmelden
- [ ] **Szenario 6:** Hinweis auf das Mindestalter
    - **Gegeben** ein offener Einsatz verlangt ein Mindestalter von 16 Jahren und ich bin 14 Jahre alt (oder habe kein Geburtsdatum)
    - **Wenn** ich den Anlass öffne
    - **Dann** ist der Einsatz anmeldbar und mit dem Hinweis «Mindestalter 16 Jahre – Vertretung erforderlich» gekennzeichnet
- [ ] **Szenario 7:** Eigene Einsätze hervorgehoben
    - **Gegeben** ich habe in diesem Anlass einen Einsatz übernommen
    - **Wenn** ich den Anlass öffne
    - **Dann** ist mein Einsatz hervorgehoben und ich kann die Anmeldung von dort zurückziehen
- [ ] **Szenario 8:** Meine Einsätze über alle Anlässe
    - **Gegeben** ich habe Einsätze an verschiedenen Anlässen übernommen
    - **Wenn** ich «Meine Einsätze» öffne
    - **Dann** sehe ich meine künftigen Einsätze chronologisch mit Anlass, Datum, Zeit, Aufgabe und Gutschrift
- [ ] **Szenario 9:** Statistik pro Anlass
    - **Gegeben** ich bin als Helferkoordinatorin angemeldet und der Anlass «Jun-D-Turnier» hat 9 vorgegebene Einsätze, davon 5 angemeldet
    - **Wenn** ich die Statistik des Anlasses öffne
    - **Dann** sehe ich «vorgegeben 9 / angemeldet 5 / offen 4» und die Abdeckung in Prozent
- [ ] **Szenario 10:** Statistik nach Einsatzart und Schicht
    - **Gegeben** der Anlass hat 3 Schichten und 3 Einsatzarten
    - **Wenn** ich die Statistik öffne
    - **Dann** sehe ich die Werte vorgegeben/angemeldet/offen auch **pro Einsatzart** und **pro Schicht**, damit ich die Lücke genau lokalisieren kann
- [ ] **Szenario 11:** Statistik über mehrere Anlässe
    - **Gegeben** in der Saison 2026/27 sind 20 Anlässe erfasst
    - **Wenn** ich die Statistikübersicht der Saison öffne
    - **Dann** sehe ich pro Anlass eine Zeile mit vorgegeben/angemeldet/offen und kann nach Anlässen mit offenen Einsätzen filtern
- [ ] **Szenario 12:** Vertretungen in der Statistik
    - **Gegeben** zwei Einsätze sind von zu jungen Helfern mit namentlicher Vertretung übernommen
    - **Wenn** ich die Statistik der Koordinatorin öffne
    - **Dann** zählen diese Einsätze als abgedeckt und werden zusätzlich als «davon 2 mit Vertretung» ausgewiesen
- [ ] **Szenario 13:** Abgesagte Anlässe
    - **Gegeben** ein Anlass hat den Status «inaktiv»
    - **Wenn** ich die Anlassliste öffne
    - **Dann** erscheint er nicht in der Standardliste; mit dem Filter «abgesagte anzeigen» sehe ich ihn als abgesagt gekennzeichnet
- [ ] **Szenario 14:** Vergangene Anlässe
    - **Gegeben** es gibt Anlässe aus der laufenden und aus früheren Saisons
    - **Wenn** ich die Anlassliste öffne
    - **Dann** sehe ich standardmässig nur künftige Anlässe und kann über einen Filter nach Saison oder Zeitraum auch vergangene anzeigen
- [ ] **Szenario 15:** Kontaktangaben nur für Berechtigte
    - **Gegeben** ich bin als Spielerin oder Helfer angemeldet
    - **Wenn** ich einen Anlass öffne
    - **Dann** sehe ich keine Telefonnummern oder E-Mail-Adressen der anderen Helfer; Helferkoordinatorin, Admin und Geschäftsstelle sehen sie
- [ ] **Szenario 16:** Nicht angemeldete Person
    - **Gegeben** ich bin nicht angemeldet
    - **Wenn** ich die Anlassliste aufrufe
    - **Dann** werde ich zur Anmeldung geleitet und sehe keine Einsätze

## 🗂️ Datenanforderungen / Attribute

Diese Story speichert keine eigenen Daten; sie zeigt an und rechnet aus:

| Kennzahl                | Berechnung                                                        | Ebene                                 |
|-------------------------|-------------------------------------------------------------------|---------------------------------------|
| Vorgegeben (Soll)       | Anzahl generierter Einsätze                                       | Anlass, Schicht, Einsatzart           |
| Angemeldet (Ist)        | Anzahl Einsätze mit zugewiesenem Helfer                           | Anlass, Schicht, Einsatzart           |
| Offen                   | Vorgegeben − Angemeldet                                           | Anlass, Schicht, Einsatzart           |
| Abdeckung               | Angemeldet / Vorgegeben in Prozent                                | Anlass, Schicht, Einsatzart           |
| davon mit Vertretung    | Anzahl Einsätze mit erfasster Vertretung                          | Anlass (nur Helferkoordinatorin)      |
| Anmeldbar für mich      | offen **und** Gruppenvoraussetzung erfüllt                        | Einsatz                               |

## 🛠️ Technische Hinweise

- API (Vorschlag): `GET /helper/events?from=&to=&season=&status=` (Liste mit Soll/Ist), `GET /helper/events/{id}` (Einsätze nach Schicht gruppiert, je mit `openForMe`-Flag und Begründung), `GET /helper/events/{id}/statistics`, `GET /helper/me/assignments`.
- Soll/Ist als Aggregat in der Datenbank rechnen (`COUNT`, `COUNT(helper_id)`), nicht in PHP über alle Einsätze iterieren.
- Das Flag `openForMe` wird **im Backend** aus der Gruppenzugehörigkeit der aktuellen Person abgeleitet; das Frontend blendet nur aus, was das Backend ohnehin ablehnen würde.
- Sichtbarkeit: Der **Name** des Helfers ist für alle angemeldeten Benutzer sichtbar (Grundregel 9), **Kontaktangaben** nur für Helferkoordinatorin, Admin und Geschäftsstelle. Bemerkungen der Helfer sind nur für diese Rollen sichtbar.
- Die Statistik der Koordinatorin und die öffentliche Ansicht nutzen dieselbe Berechnung; sie unterscheiden sich nur im Detaillierungsgrad und in den sichtbaren Feldern.

## 🚫 Nicht im Umfang (Out of Scope)

- Export der Listen (CSV, PDF) und Druckansicht für den Anlass
- Statistik pro Spielerin / Pflichteinsätze (siehe [Pflichteinsätze festlegen](Pflichteinsaetze_festlegen.md))
- Kalenderansicht oder iCal-Abo der eigenen Einsätze
- Historische Auswertungen über mehrere Saisons

## ❓ Offene Fragen

- Soll die Anlassliste auf Anlässe eingeschränkt werden, die die eigenen Teams betreffen, oder sieht jeder alle Anlässe?
- Braucht die Koordinatorin eine Druck- oder Exportansicht pro Anlass für den Einsatztag (Out of Scope dieser Story)?
