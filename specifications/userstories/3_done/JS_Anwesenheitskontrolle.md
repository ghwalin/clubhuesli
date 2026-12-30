---
name: J+S Anwesenheitskontrolle
about: Anwesenheiten pro Training und Wettkampf erfassen
title: "[Story] JS_Anwesenheitskontrolle"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Umgesetzt und getestet (`tests/unit/JsApiTest.php`, `tests/behat/ui/js_anwesenheit.feature`). Datenbank: `database/migrations/2026-12-28_3_js_attendance.sql`.
> Ergänzung 29.12.2026: Die Teilnahme wird bei **allen** Teams bestätigt (Szenario 8). Der Knopf heisst «Abschliessen». Ein Coach mit Admin- oder Geschäftsstellen-Rolle findet «Teilnehmer» für die eigenen Teams auch im Gruppenkalender.

## 📖 User Story

**Als** Coach eines Teams, J+S Koordination, Geschäftsstelle oder Administrator
**möchte ich** pro Training und Wettkampf festhalten, wer tatsächlich anwesend war,
**damit** die Anwesenheitskontrolle (AWK) für J+S vollständig ist.

## 🧭 Kontext & Hintergrund

- Epic: J+S-Abrechnung ([Anmeldung](JS_Anmeldung.md) → Anwesenheitskontrolle → [Abschluss](JS_Abschluss.md))
- **Keine Doppelerfassung:** Die J+S-Aktivitäten sind die Trainings und Matches, die bei den Teams erfasst sind. Es gibt keine eigene Erfassung für J+S.
- Trainings und Matches erfassen und ändern die Coaches des Teams sowie, für Teams eines nicht abgeschlossenen Angebots, J+S Koordination und Administrator.
- **AWK und An-/Abmeldung sind kombiniert:** Pro Person und Termin gibt es einen Status. Die An- oder Abmeldung wird nachträglich korrigiert und gilt als Anwesenheit; die AWK wird zusätzlich pro Termin bestätigt (Zeitpunkt, Person, Zeit, Dauer, Ort).
- Der Coach ändert den Status von Spielerinnen und Coaches seines Teams jederzeit, auch bei Teams ohne J+S-Angebot.
- J+S Koordination und Administrator sehen dabei keine Abmeldegründe und Kommentare.
- Coaches sehen und bearbeiten nur ihr eigenes Team, J+S Koordination, Geschäftsstelle und Administrator alle Teams der Angebote.
- Coaches ohne weitere Rolle haben die Ansicht «Anwesenheit» nicht (Entscheid 29.12.2026): Sie erfassen die offenen Kontrollen auf dem Dashboard und ändern sie im Teamkalender unter «Teilnehmer».
- Menü: «Anwesenheit» steht bei J+S Koordination, Geschäftsstelle und Administrator unter «J+S»; bei der Geschäftsstelle führt «J+S» direkt dorthin (Angebote und Abschluss bleiben ihr verschlossen).

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Anwesenheit erfassen
    - **Gegeben** ich bin Coach eines Teams und ein Training hat stattgefunden
    - **Wenn** ich die Anwesenheitskontrolle öffne, die Anwesenden markiere und abschliesse
    - **Dann** werden Anwesenheit, Zeitpunkt und erfassende Person gespeichert
- [x] **Szenario 2:** Vorschlag aus den An-/Abmeldungen
    - **Gegeben** für den Termin gibt es An- und Abmeldungen und noch keine AWK
    - **Wenn** ich die AWK öffne
    - **Dann** sind die Angemeldeten vorausgewählt; gespeichert wird erst, wenn ich bestätige
- [x] **Szenario 3:** Leitende
    - **Gegeben** das Team hat mehrere Coaches
    - **Wenn** ich die AWK erfasse
    - **Dann** halte ich auch fest, welche Leitenden anwesend waren
- [x] **Szenario 4:** Angaben zur Aktivität
    - **Gegeben** ich erfasse die AWK eines Trainings
    - **Wenn** ich Zeit, Dauer oder Ort anpasse
    - **Dann** werden sie mit der AWK gespeichert; Vorschlag sind die Angaben des Termins
- [x] **Szenario 5:** Fremdes Team
    - **Gegeben** ich bin Coach ohne weitere Rolle
    - **Wenn** ich die AWK eines anderen Teams aufrufe
    - **Dann** wird der Zugriff abgelehnt (`403 Forbidden`)
- [x] **Szenario 6:** Offene Kontrollen
    - **Gegeben** vergangene Termine haben noch keine AWK
    - **Wenn** ich die Übersicht öffne
    - **Dann** sehe ich sie (Coach: eigene Teams; J+S Koordination und Admin: alle)
- [x] **Szenario 6a:** Nachträglich ändern
    - **Gegeben** ich bin Coach des Teams und das Angebot ist noch nicht abgeschlossen
    - **Wenn** ich eine gespeicherte AWK ändere, auch Wochen nach dem Termin
    - **Dann** wird die Änderung gespeichert; eine eigene Frist gibt es nicht
- [x] **Szenario 6b:** Trainingstag
    - **Gegeben** ich habe die Rolle J+S Koordination und ein Termin der Art «Anlass» gehört zu einem Kurs
    - **Wenn** ich ihn als Trainingstag kennzeichne
    - **Dann** wird er in der AWK mit dem Aktivitätstyp «Trainingstag» geführt
- [x] **Szenario 6c:** Team ohne Angebot
    - **Gegeben** ein Team gehört zu keinem J+S-Angebot
    - **Wenn** ich die Teilnehmer eines vergangenen Termins öffne
    - **Dann** bestätige ich sie wie in Szenario 8, ohne Zeit, Dauer und Ort; in der AWK-Übersicht erscheint der Termin nicht
- [x] **Szenario 6d:** Termine durch die J+S Koordination
    - **Gegeben** ein Team gehört zu einem nicht abgeschlossenen Angebot
    - **Wenn** ich als J+S Koordination oder Administrator bei diesem Team ein Training oder Match erfasse (Einstieg über den Kurs im Angebot)
    - **Dann** ist es derselbe Termin, den Team und Coaches sehen
- [x] **Szenario 6e:** Vergangene Termine
    - **Gegeben** ein Training oder Match hat stattgefunden und wurde nicht erfasst
    - **Wenn** ich es als Coach oder J+S Koordination nachträglich erfasse
    - **Dann** erscheint es in der AWK; liegt das Datum in einem abgeschlossenen Angebot des Teams, wird es abgelehnt
- [x] **Szenario 6f:** Irrtümlich erfassten Termin löschen
    - **Gegeben** ein vergangenes Training oder Match ohne bestätigte AWK in keinem abgeschlossenen Angebot
    - **Wenn** ich es als Coach oder J+S Koordination lösche
    - **Dann** ist es samt An- und Abmeldungen entfernt; bei einer Serie nur dieser Termin
- [x] **Szenario 7:** Nach dem Abschluss
    - **Gegeben** das Angebot ist abgeschlossen
    - **Wenn** ich eine AWK ändern möchte
    - **Dann** ist sie schreibgeschützt

- [x] **Szenario 8:** Teilnahme bestätigen (alle Teams)
    - **Gegeben** ein Training oder Match meines Teams hat begonnen
    - **Wenn** ich «Teilnehmer» öffne
    - **Dann** hat jede Person eine Checkbox, vorausgewählt bei den Angemeldeten
    - **Und** mit «Abschliessen» sind die Ausgewählten angemeldet und alle anderen abgemeldet; Zeitpunkt und erfassende Person werden gespeichert
    - **Und** ich kann die Teilnahme ändern und erneut abschliessen, bei J+S-Teams bis zum Abschluss des Angebots
    - **Und** ein Termin mit bestätigter Teilnahme kann nicht mehr gelöscht werden

## 🗂️ Datenanforderungen / Attribute

Die Felder richten sich nach dem CSV-Import der NDS (BASPO, «Import der Anwesenheitskontrolle», 11.09.2023).

| Attribut       | Typ     | Pflicht | Validierung / Regeln                                                    | Beispiel  |
|----------------|---------|---------|-------------------------------------------------------------------------|-----------|
| Person         | Ref.    | ✅      | Person des Kurses                                                       |           |
| Funktion       | Enum    | ✅      | Teilnehmer/in, Leiter/in                                                | Leiter/in |
| Datum          | Datum   | ✅      | Datum des Termins                                                       | 10.05.2027 |
| Aktivitätstyp  | Enum    | ✅      | Training, Wettkampf, Trainingstag, Lagertag                             | Training  |
| Zeit           | Uhrzeit | bedingt | Pflicht bei Training, sonst nicht erlaubt                               | 18:30     |
| Dauer          | Minuten | bedingt | Werte je nach Aktivitätstyp (NG 1, Unihockey); im Lager keine  | 90        |
| Ort            | Text    | bedingt | Pflicht bei Training, sonst nicht erlaubt                               | Turnhalle |

## 🛠️ Technische Hinweise

- Die Anwesenheit steht in `participation`; `js_attendance` hält pro Termin die Bestätigung und den Trainingstag fest.
- Die erlaubte Dauer (`JsOffer::DURATIONS`) wird beim Erfassen noch nicht geprüft, erst beim Abschluss.
- Die Erfassung muss auf dem Smartphone in der Halle gut bedienbar sein.

## 🚫 Nicht im Umfang (Out of Scope)

- Selbsterfassung durch Spielerinnen oder Eltern.
- Lager (eigene, spätere Story).

## ❓ Offene Fragen

- [x] Braucht es eine AWK für Teams ohne J+S-Angebot? → **Keine AWK, aber die Teilnahme wird auch dort bestätigt** (Entscheid 29.12.2026).
- [x] Bis wann darf ein Coach eine AWK nachträglich ändern? → **Bis zum Abschluss des Angebots.**
- [x] Wie werden Trainingstage erfasst? → **Die J+S Koordination kennzeichnet einen Termin der Art «Anlass» als Trainingstag.**
- [x] Wie werden Lager erfasst? → **Nicht in der ersten Version; sie erhalten eine eigene Story.**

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
