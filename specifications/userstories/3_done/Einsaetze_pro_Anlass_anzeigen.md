---
name: 📘 Einsätze pro Anlass anzeigen
about: Jeder Benutzer sieht die offenen und abgedeckten Einsätze pro Anlass; die Koordinatorin zusätzlich die Statistik
title: "[Story] Einsätze pro Anlass anzeigen"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (Sprint 4):** Umgesetzt und getestet (`HelperOverviewController`, `HelperStatistics`; Oberfläche `#/einsaetze` für alle, `#/helper/statistics` und `#/helper/print/{id}` für Koordinatorin/Admin; Tests `tests/behat/features/einsaetze_anzeigen.feature`, `tests/behat/ui/einsaetze_anzeigen.feature`, `HelperStatisticsTest`). Abweichung: Soll/Ist werden in PHP über die geladenen Anlässe gezählt, nicht per SQL-Aggregat. Geleistet/nicht erschienen erscheinen erst, wenn der Status über «Helfereinsätze verwalten» gesetzt wird.

## 📖 User Story

**Als** angemeldeter Benutzer
**möchte ich** pro Anlass sehen, welche Einsätze offen und welche abgedeckt sind,
**damit** ich erkenne, wo noch Hilfe gebraucht wird, und mich direkt anmelden kann.

**Als** Helferkoordinatorin
**möchte ich** zusätzlich die Statistik der vorgegebenen und der angemeldeten Einsätze pro Anlass sehen,
**damit** ich weiss, wo ich nachfassen muss, bevor der Anlass stattfindet.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Grundlage: `../../models/helpers.md`; die Einsätze entstehen in [Anlass erfassen und Einsätze generieren](../3_done/Anlass_erfassen_und_Einsaetze_generieren.md), die Anmeldung in [Für einen Einsatz anmelden](Fuer_Einsatz_anmelden.md)
- **Vorgegeben** = Anzahl der generierten Einsätze (Soll). **Angemeldet / abgedeckt** = Einsätze mit zugewiesenem Helfer (Ist). **Offen** = Soll − Ist.
- Diese Ansicht ist der Einstieg in die Anmeldung: Was offen ist, ist anmeldbar.
- Entscheid Sichtbarkeit: Jeder angemeldete Benutzer sieht **alle künftigen Anlässe, die nicht mit einem eigenen Spiel oder Training kollidieren**. Die Kollision folgt der Regel der [Ausschreibung](../3_done/Helfereinsaetze_ausschreiben.md): Spiele und Trainings aller eigenen Teams (bei Eltern auch der Kinder), Teilnahmestatus «Zusage» oder «keine Antwort»; eine «Absage» ist keine Kollision; geprüft wird nur das Datum. Helferkoordinatorin und Admin sehen immer alle Anlässe; die Geschäftsstelle wird wie ein normaler Benutzer behandelt.
- Entscheid Namen: **Nur Helferkoordinatorin und Admin** sehen die **Namen** der Helfer. Alle anderen sehen ihre **eigenen Einsätze** und pro Einsatz nur «offen» oder «abgedeckt».
- Entscheid Druck: Die Koordinatorin und der Admin haben pro Anlass eine **Druckansicht**; ein Datei-Export (CSV, PDF) ist nicht im Umfang.
- Der Einsatz-Status (offen / angemeldet / geleistet / nicht erschienen) und die Regeln 11–16 stehen im [Epic](Helfereinsaetze_verwalten.md).
- Die Statistik bezieht sich auf den **Anlass** (Soll/Ist der Einsätze). Der Stand pro Spielerin (Pflichteinsätze) ist Thema von [Pflichteinsätze festlegen](Pflichteinsaetze_festlegen.md).

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Anlassliste
    - **Gegeben** ich bin als Benutzer angemeldet
    - **Wenn** ich die Helfereinsätze öffne
    - **Dann** sehe ich die künftigen, nicht abgesagten Anlässe, die nicht mit einem eigenen Spiel oder Training kollidieren, mit Bezeichnung, Datum, Zeit und dem Stand der Einsätze (z. B. «5 von 9 abgedeckt»); eine bereits laufende Schicht gilt noch als anmeldbar
- [x] **Szenario 1a:** Kollidierende Anlässe ausgeblendet
    - **Gegeben** ich habe am 14.03.2027 ein Training (zugesagt oder ohne Antwort) und der Anlass «Heimspiel NLB» findet am selben Tag statt
    - **Wenn** ich die Anlassliste öffne
    - **Dann** erscheint der Anlass nicht; hat meine Tochter (Elternteil) am Tag ein Spiel, gilt dasselbe. Hatte ich für das Training abgesagt, erscheint er
- [x] **Szenario 1b:** Kollidierende Anlässe einblenden
    - **Gegeben** Anlässe sind wegen Kollision ausgeblendet
    - **Wenn** ich «auch kollidierende Anlässe anzeigen» wähle
    - **Dann** sehe ich sie mit Hinweis auf die Kollision; melde ich mich trotzdem an, erscheint nur die Warnung bei Überlappung
- [x] **Szenario 1c:** Koordinatorin und Admin sehen alle
    - **Gegeben** ich bin Helferkoordinatorin oder Admin
    - **Wenn** ich die Anlassliste öffne
    - **Dann** werden keine Anlässe wegen Kollision ausgeblendet
- [x] **Szenario 2:** Einsätze eines Anlasses
    - **Gegeben** der Anlass «Jun-D-Turnier» hat 3 Schichten mit je 3 Einsätzen
    - **Wenn** ich den Anlass öffne
    - **Dann** sehe ich die Einsätze **nach Schicht gruppiert**, je mit Bezeichnung, Start- und Endzeit und dem Zustand «offen» oder «abgedeckt»
- [x] **Szenario 3:** Namen nur für Koordinatorin und Admin
    - **Gegeben** ein Einsatz ist von Peter Muster übernommen
    - **Wenn** ich als Helferkoordinatorin oder Admin den Anlass öffne
    - **Dann** sehe ich beim Einsatz den Namen des Helfers (und der Vertretung); Telefon, E-Mail und Geburtsdatum werden in der Liste nicht angezeigt
- [x] **Szenario 3a:** Andere Benutzer sehen keine Namen
    - **Gegeben** ich bin als normaler Benutzer (Spielerin, Elternteil, Freund, Coach oder Geschäftsstelle) angemeldet
    - **Wenn** ich den Anlass öffne
    - **Dann** sehe ich pro Einsatz nur «offen» oder «abgedeckt», nicht den Namen des Helfers; meine eigenen Einsätze sehe ich mit meinem Namen
- [x] **Szenario 4:** Nur offene Einsätze filtern
    - **Gegeben** ich öffne einen Anlass mit 9 Einsätzen, davon 5 abgedeckt
    - **Wenn** ich den Filter «nur offene» setze
    - **Dann** sehe ich die 4 offenen Einsätze
- [x] **Szenario 5:** Nicht anmeldbare Einsätze erkennbar
    - **Gegeben** ein offener Einsatz verlangt die Gruppe «Spielsekretärin» und ich bin nicht Mitglied dieser Gruppe
    - **Wenn** ich den Anlass öffne
    - **Dann** sehe ich den Einsatz als offen, aber mit dem Hinweis «Gruppe «Spielsekretärin» erforderlich» (bei mehreren Gruppen: «eine der Gruppen …») und ohne Schaltfläche zum Anmelden
- [x] **Szenario 6:** Hinweis auf das Mindestalter
    - **Gegeben** ein offener Einsatz verlangt ein Mindestalter von 16 Jahren und ich bin 14 Jahre alt (oder habe kein Geburtsdatum)
    - **Wenn** ich den Anlass öffne
    - **Dann** ist der Einsatz anmeldbar und mit dem Hinweis «Mindestalter 16 Jahre – nur mit Vertretung» gekennzeichnet; bei der Anmeldung erscheint die Warnung «Für diesen Einsatz musst du mindestens 16 Jahre alt sein. Akzeptiere nur, wenn ein Freund oder Familienmitglied den Einsatz für dich übernimmt»
- [x] **Szenario 6a:** Mindestalter erreicht
    - **Gegeben** ein offener Einsatz verlangt ein Mindestalter von 16 Jahren und ich bin am Anlass mindestens 16 Jahre alt
    - **Wenn** ich den Anlass öffne
    - **Dann** steht beim Einsatz nur «Mindestalter 16 Jahre», ohne den Hinweis auf eine Vertretung
- [x] **Szenario 7:** Eigene Einsätze hervorgehoben
    - **Gegeben** ich habe in diesem Anlass einen Einsatz übernommen
    - **Wenn** ich den Anlass öffne
    - **Dann** ist mein Einsatz hervorgehoben und ich kann die Anmeldung von dort zurückziehen, solange die Schicht in mehr als 10 Tagen beginnt; danach erscheint der Hinweis, die Helferkoordinatorin zu kontaktieren
- [x] **Szenario 8:** Meine Einsätze über alle Anlässe
    - **Gegeben** ich habe Einsätze an verschiedenen Anlässen übernommen
    - **Wenn** ich «Meine Einsätze» öffne
    - **Dann** sehe ich meine künftigen Einsätze chronologisch mit Anlass, Datum, Zeit, Aufgabe, Gutschrift und Status (angemeldet / geleistet / nicht erschienen); überlappende Einsätze sind mit einer Warnung gekennzeichnet
- [x] **Szenario 9:** Statistik pro Anlass
    - **Gegeben** ich bin als Helferkoordinatorin angemeldet und der Anlass «Jun-D-Turnier» hat 9 vorgegebene Einsätze, davon 5 angemeldet
    - **Wenn** ich die Statistik des Anlasses öffne
    - **Dann** sehe ich «vorgegeben 9 / angemeldet 5 / offen 4» und die Abdeckung in Prozent; bei vergangenen Anlässen zusätzlich «geleistet» und «nicht erschienen»
- [x] **Szenario 10:** Statistik nach Einsatzart und Schicht
    - **Gegeben** der Anlass hat 3 Schichten und 3 Einsatzarten
    - **Wenn** ich die Statistik öffne
    - **Dann** sehe ich die Werte vorgegeben/angemeldet/offen auch **pro Einsatzart** und **pro Schicht**, damit ich die Lücke genau lokalisieren kann
- [x] **Szenario 11:** Statistik über mehrere Anlässe
    - **Gegeben** in der Saison 2026/27 sind 20 Anlässe erfasst
    - **Wenn** ich die Statistikübersicht der Saison öffne
    - **Dann** sehe ich pro Anlass eine Zeile mit vorgegeben/angemeldet/offen und kann nach Anlässen mit offenen Einsätzen filtern
- [x] **Szenario 12:** Vertretungen in der Statistik
    - **Gegeben** zwei Einsätze sind von zu jungen Helfern mit namentlicher Vertretung übernommen
    - **Wenn** ich die Statistik der Koordinatorin öffne
    - **Dann** zählen diese Einsätze als abgedeckt und werden zusätzlich als «davon 2 mit Vertretung» ausgewiesen
- [x] **Szenario 12a:** Einsätze ohne Gutschrift
    - **Gegeben** Funktionäre haben 3 Einsätze ohne Gutschrift übernommen
    - **Wenn** ich als Helferkoordinatorin die Statistik öffne
    - **Dann** zählen sie als abgedeckt und werden zusätzlich als «davon 3 ohne Gutschrift» ausgewiesen
- [x] **Szenario 13:** Abgesagte Anlässe
    - **Gegeben** ein Anlass hat den Status «abgesagt»
    - **Wenn** ich die Anlassliste öffne
    - **Dann** erscheint er nicht in der Standardliste; mit dem Filter «abgesagte anzeigen» sehe ich ihn als abgesagt gekennzeichnet
- [x] **Szenario 14:** Vergangene Anlässe
    - **Gegeben** es gibt Anlässe aus der laufenden und aus früheren Saisons
    - **Wenn** ich die Anlassliste öffne
    - **Dann** sehe ich standardmässig nur künftige Anlässe und kann über einen Filter nach Saison oder Zeitraum auch vergangene anzeigen
- [x] **Szenario 15:** Kontaktangaben nur für Koordinatorin und Admin
    - **Gegeben** ich bin als normaler Benutzer (Spielerin, Elternteil, Freund, Coach oder Geschäftsstelle) angemeldet
    - **Wenn** ich einen Anlass öffne
    - **Dann** sehe ich weder Namen noch Telefonnummern oder E-Mail-Adressen der anderen Helfer; nur Helferkoordinatorin und Admin sehen sie
- [x] **Szenario 15a:** Druckansicht pro Anlass
    - **Gegeben** ich bin Helferkoordinatorin oder Admin und öffne einen Anlass
    - **Wenn** ich die Druckansicht wähle
    - **Dann** sehe ich eine druckfreundliche Seite mit Anlass, Datum und Ort und nach Schicht gruppiert allen Einsätzen mit Zeit, Aufgabe, Name des Helfers und der Vertretung, einer Spalte für Bemerkungen und «offen» bei freien Einsätzen; sie wird über den Druckdialog des Browsers gedruckt
- [x] **Szenario 15b:** Druckansicht nicht für andere
    - **Gegeben** ich bin nicht Helferkoordinatorin oder Admin
    - **Wenn** ich die Druckansicht aufrufen will
    - **Dann** wird sie nicht angeboten bzw. mit «Keine Berechtigung» abgewiesen
- [x] **Szenario 16:** Nicht angemeldete Person
    - **Gegeben** ich bin nicht angemeldet
    - **Wenn** ich die Anlassliste aufrufe
    - **Dann** werde ich zur Anmeldung geleitet und sehe keine Einsätze

## 🗂️ Datenanforderungen / Attribute

Diese Story speichert keine eigenen Daten; sie zeigt an und rechnet aus:

| Kennzahl                | Berechnung                                                        | Ebene                                 |
|-------------------------|-------------------------------------------------------------------|---------------------------------------|
| Vorgegeben (Soll)       | Anzahl generierter Einsätze                                       | Anlass, Schicht, Einsatzart           |
| Angemeldet (Ist)        | Anzahl Einsätze mit zugewiesenem Helfer                           | Anlass, Schicht, Einsatzart           |
| Geleistet / nicht erschienen | Anzahl Einsätze im jeweiligen Status (vergangene Anlässe)    | Anlass (nur Helferkoordinatorin)      |
| davon ohne Gutschrift   | Anzahl Einsätze ohne Gutschrift                                   | Anlass (nur Helferkoordinatorin)      |
| Offen                   | Vorgegeben − Angemeldet                                           | Anlass, Schicht, Einsatzart           |
| Abdeckung               | Angemeldet / Vorgegeben in Prozent                                | Anlass, Schicht, Einsatzart           |
| davon mit Vertretung    | Anzahl Einsätze mit erfasster Vertretung                          | Anlass (nur Helferkoordinatorin)      |
| Anmeldbar für mich      | offen **und** mindestens eine geforderte Gruppe erfüllt           | Einsatz                               |
| Kollidiert mit eigenem Spiel/Training | Datum eines eigenen Spiels/Trainings (Zusage oder keine Antwort) gleich Anlassdatum | Anlass, pro Person |

## 🛠️ Technische Hinweise

- API: `GET /helper/available?from=&to=&seasonId=&onlyOpen=&includeCancelled=&includeConflicts=` (Liste mit Soll/Ist und Einsätzen nach Schicht), `GET /helper/statistics`, `GET /helper/events/{id}/statistics`, `GET /helper/events/{id}/print` (nur Koordinatorin/Admin), `GET /helper/my-assignments`.
- Soll/Ist als Aggregat in der Datenbank rechnen (`COUNT`, `COUNT(helper_id)`), nicht in PHP über alle Einsätze iterieren.
- Das Flag `openForMe` wird **im Backend** aus der Gruppenzugehörigkeit der aktuellen Person abgeleitet; das Frontend blendet nur aus, was das Backend ohnehin ablehnen würde.
- Sichtbarkeit: **Namen, Vertretungen, Kontaktangaben und Bemerkungen** der Helfer sind nur für Helferkoordinatorin und Admin sichtbar. Alle anderen erhalten vom Backend nur den Zustand «offen/abgedeckt» und ihre **eigenen** Einsätze; die Namen anderer Helfer werden gar nicht ausgeliefert (nicht nur im Frontend ausgeblendet). Grundregel 9 (offen/abgedeckt für alle) bleibt gültig.
- Die **Kollisionsprüfung** nutzt dieselbe Funktion wie die Konfliktprüfung der Ausschreibung (Teams der Person und ihrer Kinder, Teilnahmestatus, Datum); sie existiert nur einmal.
- Die **Druckansicht** ist eine druckfreundliche HTML-Seite (`@media print`), kein PDF-Generator.
- Die Statistik der Koordinatorin und die öffentliche Ansicht nutzen dieselbe Berechnung; sie unterscheiden sich nur im Detaillierungsgrad und in den sichtbaren Feldern.

## 🚫 Nicht im Umfang (Out of Scope)

- Export der Listen als Datei (CSV, PDF); nur die einfache Druckansicht für Koordinatorin und Admin ist im Umfang
- Statistik pro Spielerin / Pflichteinsätze (siehe [Pflichteinsätze festlegen](Pflichteinsaetze_festlegen.md))
- Kalenderansicht oder iCal-Abo der eigenen Einsätze
- Historische Auswertungen über mehrere Saisons

## ❓ Offene Fragen

Keine.
