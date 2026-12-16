---
name: 📘 Pflichteinsätze festlegen
about: Anzahl Pflichteinsätze pro Saison und Team festlegen und den Stand pro Spielerin nachverfolgen
title: "[Story] Pflichteinsätze festlegen"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (Sprint 4):** Umgesetzt und getestet (`HelperQuotaController`, `HelperQuotaService`, `HelperQuotaDao`; Oberfläche Reiter «Pflichteinsätze» und «Mein Stand» unter `#/einsaetze`; Tests `tests/behat/features/pflichteinsaetze.feature`, `tests/behat/ui/pflichteinsaetze.feature`, `HelperQuotaServiceTest`). Abweichungen: «geleistet nach 7 Tagen» wird bei jeder Abfrage berechnet statt durch einen täglichen Job gespeichert; Szenario 12/13 sind durch die Berechnung abgedeckt (nur Anlässe der Saison, nur aktuell gutgeschriebene Anmeldungen), aber nicht einzeln getestet.

## 📖 User Story

**Als** Helferkoordinatorin
**möchte ich** pro Saison und Team festlegen, wie viele Helfereinsätze eine Spielerin leisten muss, diese Anzahl bei Bedarf für einzelne Spielerinnen überschreiben und den Stand pro Spielerin sehen,
**damit** ich erkenne, wer noch offene Einsätze hat, und gezielt nur diese Personen anschreiben kann.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](../2_doing/Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Diese Story beantwortet die offene Frage «Abgleich mit Anzahl Pflichteinsätze der Teammitglieder» aus `../../models/helpers.md` und die Zurückstellung «Anzahl Helfereinsätze pro Saison» aus `../../models/people.md` und `../../sprints/sprint1.md`.
- Die Anzahl wird **pro Saison und Team** festgelegt und gilt für alle Spielerinnen dieses Teams. Ein NLB-Team hat z. B. 3 Pflichteinsätze pro Saison, ein Jun-D-Team 1.
- Die Anzahl kann **pro Spielerin überschrieben** werden (z. B. Verletzung, Auslandaufenthalt, Doppellizenz). Die Überschreibung hat **Vorrang** vor der Teamvorgabe; 0 bedeutet Befreiung.
- **Offene Einsätze einer Spielerin** = Pflichteinsätze ihres Teams − **geleistete** Einsätze mit Gutschrift auf sie. Diese Zahl steuert den Empfängermodus 1 in [Helfereinsätze ausschreiben](../2_doing/Helfereinsaetze_ausschreiben.md).
- Entscheid: Ein Einsatz zählt erst als **geleistet**, wenn der Anlass vorbei ist. Angemeldete Einsätze eines vergangenen Anlasses gelten nach 7 Tagen automatisch als geleistet, ausser die Koordinatorin setzt sie auf «nicht erschienen». Angemeldete, noch nicht geleistete Einsätze werden separat als **geplant** angezeigt (Grundregel 13).
- Entscheid: Pflichteinsätze gelten **nur für Spielerinnen und Spieler**, nicht für Coaches und Funktionäre (diese helfen freiwillig, ihre Einsätze zählen als «ohne Gutschrift» oder können einem Spieler gutgeschrieben werden).
- Entscheid: Ein Einsatz wird **genau einer Person** gutgeschrieben, ganzzahlig (keine halben Einsätze). Für Geschwister o. ä. setzt die Koordinatorin das **individuelle Soll** (z. B. 1 statt 2 pro Kind).
- Gutgeschrieben wird über das Feld **Gutschrift** eines Einsatzes (siehe [Für einen Einsatz anmelden](Fuer_Einsatz_anmelden.md)): Ein Elternteil kann den Einsatz für seine Tochter leisten.

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Pflichteinsätze festlegen
    - **Gegeben** ich bin als Helferkoordinatorin angemeldet und das Team «NLB» existiert in der Saison 2026/27
    - **Wenn** ich für dieses Team und diese Saison 3 Pflichteinsätze erfasse
    - **Dann** gelten für alle Spielerinnen des Teams «NLB» in der Saison 2026/27 3 Pflichteinsätze
- [x] **Szenario 2:** Unterschiedliche Anzahl pro Team
    - **Gegeben** die Saison 2026/27 hat die Teams «NLB» und «Jun D»
    - **Wenn** ich für «NLB» 3 und für «Jun D» 1 Pflichteinsatz erfasse
    - **Dann** gilt für jedes Team die eigene Zahl
- [x] **Szenario 3:** Ohne Vorgabe keine Pflichteinsätze
    - **Gegeben** für das Team «Starters» ist in der Saison 2026/27 keine Anzahl erfasst
    - **Wenn** ich den Stand der Spielerinnen dieses Teams öffne
    - **Dann** werden 0 Pflichteinsätze und keine offenen Einsätze angezeigt
- [x] **Szenario 4:** Ungültige Anzahl
    - **Gegeben** ich erfasse die Pflichteinsätze eines Teams
    - **Wenn** ich einen negativen Wert oder keine ganze Zahl eingebe
    - **Dann** wird mit der Meldung «Die Anzahl muss eine ganze Zahl ≥ 0 sein» abgelehnt
- [x] **Szenario 5:** Nur ein Wert pro Saison und Team
    - **Gegeben** für «NLB» in der Saison 2026/27 sind 3 Pflichteinsätze erfasst
    - **Wenn** ich für dieselbe Kombination einen zweiten Wert erfassen will
    - **Dann** wird der bestehende Wert geändert statt ein zweiter erfasst
- [x] **Szenario 6:** Anzahl nachträglich ändern
    - **Gegeben** für «NLB» sind 3 Pflichteinsätze erfasst und einige Einsätze sind bereits geleistet
    - **Wenn** ich die Anzahl auf 2 reduziere
    - **Dann** wird der Stand aller Spielerinnen neu berechnet; bereits geleistete Einsätze bleiben gutgeschrieben
- [x] **Szenario 7:** Nur aktive Teams
    - **Gegeben** die Gruppe «Materialverantwortliche» hat die Gruppenart «Funktionäre» und das Team «U10» ist inaktiv
    - **Wenn** ich Pflichteinsätze erfassen will
    - **Dann** werden nur aktive Gruppen der Gruppenart **Team** zur Auswahl angeboten
- [x] **Szenario 7a:** Anzahl für eine Spielerin überschreiben
    - **Gegeben** das Team «NLB» hat in der Saison 2026/27 3 Pflichteinsätze und Anna Muster ist Spielerin in diesem Team
    - **Wenn** ich für Anna Muster in dieser Saison 1 Pflichteinsatz erfasse
    - **Dann** gilt für sie 1 statt 3; für die übrigen Spielerinnen des Teams bleiben es 3
- [x] **Szenario 7b:** Befreiung mit 0
    - **Gegeben** Anna Muster ist die ganze Saison verletzt
    - **Wenn** ich für sie 0 Pflichteinsätze erfasse
    - **Dann** hat sie keine offenen Einsätze und wird im Empfängermodus 1 der Ausschreibung nicht angeschrieben
- [x] **Szenario 7c:** Überschreibung entfernen
    - **Gegeben** für Anna Muster ist 1 Pflichteinsatz erfasst, das Team hat 3
    - **Wenn** ich die Überschreibung entferne
    - **Dann** gilt für sie wieder die Teamvorgabe von 3
- [x] **Szenario 7d:** Grund der Überschreibung
    - **Gegeben** ich überschreibe die Anzahl für eine Spielerin
    - **Wenn** ich als Grund «Verletzung bis Saisonende» erfasse
    - **Dann** wird der Grund gespeichert und in der Standesliste neben dem abweichenden Wert angezeigt; ohne Grund wird ebenfalls gespeichert
- [x] **Szenario 7e:** Überschreibung nur durch Berechtigte
    - **Gegeben** ich bin als Benutzer ohne die Rolle Helferkoordinatorin oder Admin angemeldet (z. B. Coach, Geschäftsstelle, Spielerin)
    - **Wenn** ich die Anzahl einer Spielerin überschreiben will
    - **Dann** wird die Funktion nicht angeboten bzw. die Anfrage mit «Keine Berechtigung» abgewiesen
- [x] **Szenario 8:** Stand pro Spielerin
    - **Gegeben** Anna Muster ist Spielerin im Team «NLB» (3 Pflichteinsätze), hat 1 geleisteten und 1 angemeldeten, noch nicht stattgefundenen Einsatz
    - **Wenn** ich den Stand der Saison 2026/27 öffne
    - **Dann** sehe ich bei ihr «Pflicht 3 / geleistet 1 / geplant 1 / offen 2»; der geplante Einsatz zählt noch nicht als geleistet
- [x] **Szenario 8a:** Einsatz wird nach dem Anlass geleistet
    - **Gegeben** Anna Muster hat sich für einen Einsatz angemeldet und der Anlass ist vorbei
    - **Wenn** 7 Tage vergangen sind und die Koordinatorin nichts geändert hat
    - **Dann** gilt der Einsatz automatisch als geleistet und zählt in der Bilanz
- [x] **Szenario 8b:** Nicht erschienen
    - **Gegeben** ein angemeldeter Helfer ist zum Einsatz nicht erschienen
    - **Wenn** die Koordinatorin den Einsatz auf «nicht erschienen» setzt
    - **Dann** zählt er nicht als geleistet und die Pflicht der Spielerin bleibt offen
- [x] **Szenario 9:** Einsatz eines Elternteils zählt
    - **Gegeben** der Vater von Anna Muster hat einen Einsatz mit Gutschrift «Anna Muster» übernommen
    - **Wenn** ich ihren Stand öffne
    - **Dann** ist dieser Einsatz bei Anna Muster als geplant bzw. nach dem Anlass als geleistet gezählt, nicht beim Vater
- [x] **Szenario 10:** Einsatz ohne Gutschrift
    - **Gegeben** ein Funktionär hat einen Einsatz ohne Gutschrift übernommen
    - **Wenn** ich den Stand der Spielerinnen öffne
    - **Dann** zählt dieser Einsatz an keine Pflichteinsätze, erscheint aber in der Statistik des Anlasses als abgedeckt und in der Saisonzahl «Einsätze ohne Gutschrift»
- [x] **Szenario 10a:** Coaches und Funktionäre haben keine Pflicht
    - **Gegeben** ein Coach ist Mitglied des Teams «NLB» mit der Rolle Coach
    - **Wenn** ich den Stand der Saison öffne
    - **Dann** erscheint er nicht mit einem Soll; seine freiwilligen Einsätze zählen als «ohne Gutschrift», oder er schreibt sie einem Spieler gut
- [x] **Szenario 10b:** Keine halben Einsätze
    - **Gegeben** ein Elternteil hilft für zwei Kinder im selben Team
    - **Wenn** er sich anmeldet
    - **Dann** wählt er eine Gutschrift (eine Person, ganzer Einsatz); die Koordinatorin gleicht Geschwister über das individuelle Soll aus (Szenario 7a)
- [x] **Szenario 11:** Spielerin in mehreren Teams
    - **Gegeben** Lea Meier ist in der Saison 2026/27 Spielerin in «U21B» (2 Pflichteinsätze) und in «NLB» (3 Pflichteinsätze)
    - **Wenn** ich ihren Stand öffne
    - **Dann** gilt die **höhere** Anzahl (3) als ihre Pflicht, damit eine Doppelzählung vermieden wird
- [x] **Szenario 11a:** Überschreibung schlägt die Teamvorgaben
    - **Gegeben** Lea Meier spielt in «U21B» (2) und «NLB» (3) und für sie ist eine Überschreibung von 1 erfasst
    - **Wenn** ich ihren Stand öffne
    - **Dann** gilt 1 als ihre Pflicht; die Überschreibung hat Vorrang vor der höheren Teamvorgabe
- [x] **Szenario 11b:** Überschreibung gilt pro Saison
    - **Gegeben** für Anna Muster ist in der Saison 2026/27 eine Überschreibung von 1 erfasst
    - **Wenn** die Saison 2027/28 beginnt
    - **Dann** gilt für sie wieder die Teamvorgabe; die Überschreibung wird nicht in die neue Saison übernommen
- [x] **Szenario 12:** Nur Einsätze der laufenden Saison
    - **Gegeben** Anna Muster hat in der Saison 2025/26 drei Einsätze geleistet
    - **Wenn** ich ihren Stand in der Saison 2026/27 öffne
    - **Dann** zählen nur die Einsätze von Anlässen aus der Saison 2026/27
- [x] **Szenario 13:** Zurückgezogene Anmeldung
    - **Gegeben** Anna Muster hatte 2 geleistete Einsätze und ein weiterer angemeldeter Einsatz wird zurückgezogen
    - **Wenn** ich ihren Stand öffne
    - **Dann** ist der zurückgezogene Einsatz nicht mehr als geplant gezählt; geleistete bleiben unverändert (ein geleisteter Einsatz kann nur die Koordinatorin ändern)
- [x] **Szenario 14:** Spielerin sieht den eigenen Stand
    - **Gegeben** ich bin als Spielerin angemeldet (Teammitglied mit Rolle `PLAYER` in der aktuellen Saison, keine eigene Benutzerrolle)
    - **Wenn** ich meine Einsätze öffne
    - **Dann** sehe ich meinen eigenen Stand «Pflicht 3 / geleistet 1 / offen 2», aber nicht den Stand anderer Spielerinnen
- [x] **Szenario 15:** Eltern sehen den Stand ihres Kindes
    - **Gegeben** ich bin als Erziehungsberechtigte von Anna Muster angemeldet (Erziehungsberechtigung aus den Personendaten, keine Benutzerrolle)
    - **Wenn** ich meine Einsätze öffne
    - **Dann** sehe ich auch den Stand von Anna Muster
- [x] **Szenario 16:** Coach sieht das eigene Team
    - **Gegeben** ich bin Coach des Teams «Jun D»
    - **Wenn** ich den Stand öffne
    - **Dann** sehe ich den Stand der Spielerinnen meines Teams, nicht der anderen Teams
- [x] **Szenario 17:** Keine Berechtigung
    - **Gegeben** ich bin als Benutzer ohne die Rolle Helferkoordinatorin oder Admin angemeldet (z. B. Coach, Geschäftsstelle, Spielerin)
    - **Wenn** ich die Anzahl Pflichteinsätze ändern will
    - **Dann** wird die Funktion nicht angeboten bzw. die Anfrage mit «Keine Berechtigung» abgewiesen

## 🗂️ Datenanforderungen / Attribute

### Pflichteinsätze (pro Saison und Team)

| Attribut | Typ         | Pflicht | Validierung / Regeln                                          | Beispiel |
|----------|-------------|---------|---------------------------------------------------------------|----------|
| Saison   | Verknüpfung | ✅      | `../../models/season.md`                                      | 2026/27  |
| Team     | Verknüpfung | ✅      | nur aktive Gruppen der Gruppenart «Team»                      | NLB      |
| Anzahl   | Zahl        | ✅      | ganze Zahl ≥ 0                                                | 3        |

Eindeutig pro (Saison, Team).

### Überschreibung (pro Saison und Spielerin)

| Attribut | Typ         | Pflicht | Validierung / Regeln                                             | Beispiel              |
|----------|-------------|---------|------------------------------------------------------------------|-----------------------|
| Saison   | Verknüpfung | ✅      | `../../models/season.md`                                         | 2026/27               |
| Spielerin| Verknüpfung | ✅      | Teammitglied mit Rolle Spielerin in dieser Saison                | Anna Muster           |
| Anzahl   | Zahl        | ✅      | ganze Zahl ≥ 0; 0 = Befreiung                                    | 1                     |
| Grund    | Text        | ❌      | Freitext, max. 200 Zeichen                                       | Verletzung bis Saisonende |

Eindeutig pro (Saison, Spielerin). Ohne Eintrag gilt die Teamvorgabe.

### Abgeleitete Kennzahlen pro Spielerin und Saison

| Kennzahl  | Berechnung                                                                                      |
|-----------|-------------------------------------------------------------------------------------------------|
| Pflicht   | Überschreibung, falls für diese Spielerin und Saison eine erfasst ist; sonst Maximum der Anzahl über alle Teams, in denen sie in dieser Saison Spielerin ist |
| Geleistet | Anzahl Einsätze im Status «geleistet» mit Gutschrift auf sie, deren Anlass in dieser Saison liegt |
| Geplant   | Anzahl Einsätze im Status «angemeldet» (Anlass noch nicht vorbei) mit Gutschrift auf sie         |
| Offen     | max(0, Pflicht − Geleistet) (geplante Einsätze zählen nicht ab)                                  |

## 🛠️ Technische Hinweise

- Klassen `HelperQuota` (`seasonId`, `groupId`, `requiredAssignments`), eindeutig pro (`seasonId`, `groupId`), und `HelperQuotaOverride` (`seasonId`, `personId`, `requiredAssignments`, `reason`), eindeutig pro (`seasonId`, `personId`).
- Die Kennzahlen werden **berechnet**, nicht gespeichert: `COUNT` der Einsätze mit `credited_member_id` der Person, verknüpft über Schicht und Anlass auf die Saison.
- Das Team wird als `Group` mit Gruppenart «Team» referenziert (`../../models/groups.md`), die Rolle «Spielerin» aus der Mitgliedschaft der Saison. Coaches und Funktionäre haben keine Pflichteinsätze.
- Der Status «geleistet» wird durch einen täglichen Job gesetzt (angemeldet, Anlassende + 7 Tage), sofern nicht manuell «nicht erschienen» gesetzt wurde; manuelle Änderungen werden protokolliert.
- Die Pflicht wird an **einer** Stelle im Backend berechnet (Überschreibung vor Maximum über die Teams, Szenarien 11 und 11a); der Empfängermodus 1 der Ausschreibung nutzt dieselbe Funktion.
- Eine Überschreibung mit 0 ist von «keine Überschreibung» zu unterscheiden: 0 ist ein Wert, kein fehlender Eintrag. Das Feld darf deshalb nicht als nullable ausgewertet werden.
- Ausgetretene Mitgliedschaften (`exitDate` gesetzt) zählen nicht mehr zur Pflicht; bereits geleistete Einsätze bleiben erhalten.
- API: `GET /helper/quotas`, `PUT /helper/quotas/{seasonId}/{groupId}`, `PUT/DELETE /helper/quotas/{seasonId}/players/{personId}`, `GET /helper/quotas/{seasonId}/status`, `GET /helper/my-status`, `PUT /helper/assignments/{id}/status`.

## 🚫 Nicht im Umfang (Out of Scope)

- Bussen oder Verrechnung nicht geleisteter Pflichteinsätze
- Halbe Einsätze oder Aufteilen eines Einsatzes auf mehrere Personen
- Familien- bzw. Geschwister-Verknüpfung mit gemeinsamer Bilanz
- Pflichteinsätze für Coaches und Funktionäre
- Gewichtung von Einsätzen (z. B. ein langer Einsatz zählt doppelt)
- Übertrag nicht geleisteter Einsätze in die nächste Saison

## ❓ Offene Fragen

Keine.
