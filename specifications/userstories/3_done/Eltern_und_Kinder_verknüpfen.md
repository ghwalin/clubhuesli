---
name: Eltern und Kinder verknüpfen
about: Beziehung Eltern ↔ Kind abbilden und festlegen, was Eltern für ihr Kind tun dürfen
title: "[Story] Eltern_und_Kinder_verknüpfen"
labels: ["user-story", "needs-refinement"]
assignees: []
---
> **Status:** Umgesetzt und getestet (`tests/behat/features/teilnahme.feature`, `tests/behat/ui/teilnahme.feature`). Oberfläche: Auswahl «Termine von» in «Meine Termine»; der Coach sieht in der Teilnahme «Antwort von Elternteil …». Die Abmeldung für einen Zeitraum gibt es auch für die Kinder (Datenbank: `database/migrations/2026-12-23_absence_created_by.sql`).

## 📖 User Story

**Als** Elternteil oder Erziehungsberechtigte/r
**möchte ich** die Termine, Erinnerungen und Einsätze meines Kindes sehen und mein Kind bei Bedarf an- oder abmelden,
**damit** mein Kind nichts verpasst und ich es unterstützen kann.

## 🧭 Kontext & Hintergrund

Die Verknüpfung Erziehungsberechtigte ↔ Kind gibt es bereits (Tabelle `guardianship`, `PUT /persons/{id}/guardians`). Heute nutzen sie die Ausschreibung der Helfereinsätze, die Erinnerungen und der Kalender-Feed (Termine der Kinder im Feed der Eltern, [Kalender_Abo](Kalender_Abo.md) Szenario 9). Die Teilnahme-Antwort bleibt aber beim Kind: Eltern sehen die Termine, können aber nicht antworten (`PUT /events/{id}/participation` ist für Eltern 403).

Diese Story klärt, was darüber hinaus gelten soll. «Für ein Kind handeln» ist keine Rolle, sondern eine Prüfung auf Basis der Erziehungsberechtigung (siehe [Benutzerrollen_zuweisen](Benutzerrollen_zuweisen.md), Szenario 4 entfallen).

- Verwandte Stories:
  - [Story] Kalender_Abo (Termine der Kinder im Feed)
  - [Story] Terminerinnerungen_per_Mail (Erinnerungen an Kind und Eltern)
  - [Story] Benutzerrollen_zuweisen, Benutzer_authentifizieren

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Mehrere Kinder
    - **Gegeben** ich bin mit mehreren Kindern verknüpft,
    - **Wenn** ich «Meine Termine» öffne,
    - **Dann** kann ich zwischen meinen eigenen Terminen und denen jedes Kindes umschalten.

- [x] **Szenario 2:** Kind an- oder abmelden
    - **Gegeben** ich bin Erziehungsberechtigte/r eines Kindes,
    - **Wenn** ich für einen Termin des Kindes zu- oder absage,
    - **Dann** gelten dieselben Regeln wie für das Kind (Anmeldeschluss, «kurzfristig», gesperrte Termine),
    - **Und** der Coach sieht, dass die Antwort von einem Elternteil stammt.

- [x] **Szenario 3:** Getrennte Eltern
    - **Gegeben** ein Kind hat zwei Erziehungsberechtigte,
    - **Wenn** beide sich anmelden,
    - **Dann** sehen beide die Termine des Kindes, und die letzte Antwort gilt.

- [x] **Szenario 4:** Keine fremden Kinder
    - **Gegeben** ich bin nicht mit einem Kind verknüpft,
    - **Wenn** ich dessen Termine oder Antworten abrufe,
    - **Dann** erhalte ich keinen Zugriff (403).

- [x] **Szenario 5:** Kind für einen Zeitraum abmelden
    - **Gegeben** ich bin Erziehungsberechtigte/r eines Kindes,
    - **Wenn** ich es für einen Zeitraum abmelde (z. B. Ferien),
    - **Dann** ist es für alle Trainings und Matches im Zeitraum abgemeldet, auch für später erfasste,
    - **Und** der Coach sieht auch dort, dass die Antwort von einem Elternteil stammt.

## 🗂️ Datenanforderungen / Attribute

Verwendet `guardianship` (Kind ↔ Erziehungsberechtigte, n:n). Weitere Attribute sind je nach Entscheid in den offenen Fragen nötig, z. B. wer die Antwort gegeben hat (`participation.changed_by` existiert bereits; `absence.created_by` hält fest, wer einen Zeitraum erfasst hat).

## 🛠️ Technische Hinweise

- Prüfung «darf Person A für Person B handeln?» zentral (z. B. `GuardianshipService`), nicht pro Controller.
- `ParticipationController::respond` und `GET /me/events` mit optionalem Kind (`?childId={id}`) erweitern; Berechtigung im Backend bei jedem Request.

## 🚫 Nicht im Umfang (Out of Scope)

- Eltern bearbeiten die Personalien oder das Profil des Kindes.
- Eltern übernehmen Helfereinsätze für das Kind (bei Bedarf eigene Story).

## ❓ Offene Fragen

- [x] Ab welchem Alter dürfen Eltern nicht mehr für das Kind antworten? → **Ab dem 18. Geburtstag.** Eltern dürfen die Termine nur sehen und für das Kind an- oder abmelden, solange es minderjährig ist; danach endet der Zugriff automatisch, auch wenn die Verknüpfung bestehen bleibt.
- [x] Dürfen beide Erziehungsberechtigten gleichermassen antworten? → **Ja, beide sind gleichberechtigt, die letzte Antwort gilt.** Auch das Kind kann weiterhin antworten und eine Antwort der Eltern überschreiben. Der Coach sieht, von wem die aktuelle Antwort stammt.
- [x] Sollen Eltern auch Helfereinsätze für das Kind übernehmen können? → **Nicht in dieser Story.** Sie beschränkt sich auf Termine sowie An- und Abmeldung; Helfereinsätze bekommen bei Bedarf eine eigene Story.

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
