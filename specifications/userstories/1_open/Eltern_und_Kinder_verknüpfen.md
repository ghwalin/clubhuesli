---
name: Eltern und Kinder verknüpfen
about: Beziehung Eltern ↔ Kind abbilden und festlegen, was Eltern für ihr Kind tun dürfen
title: "[Story] Eltern_und_Kinder_verknüpfen"
labels: ["user-story", "needs-refinement"]
assignees: []
---
## 📖 User Story

**Als** Elternteil oder Erziehungsberechtigte/r
**möchte ich** die Termine, Erinnerungen und Einsätze meines Kindes sehen und mein Kind bei Bedarf an- oder abmelden,
**damit** mein Kind nichts verpasst und ich es unterstützen kann.

## 🧭 Kontext & Hintergrund

Die Verknüpfung Erziehungsberechtigte ↔ Kind gibt es bereits (Tabelle `guardianship`, `PUT /persons/{id}/guardians`). Heute nutzen sie die Ausschreibung der Helfereinsätze, die Erinnerungen und der Kalender-Feed (Termine der Kinder im Feed der Eltern, [Kalender_Abo](../3_done/Kalender_Abo.md) Szenario 9). Die Teilnahme-Antwort bleibt aber beim Kind: Eltern sehen die Termine, können aber nicht antworten (`PUT /termine/{id}/teilnahme` ist für Eltern 403).

Diese Story klärt, was darüber hinaus gelten soll. «Für ein Kind handeln» ist keine Rolle, sondern eine Prüfung auf Basis der Erziehungsberechtigung (siehe [Benutzerrollen_zuweisen](../3_done/Benutzerrollen_zuweisen.md), Szenario 4 entfallen).

- Verwandte Stories:
  - [Story] Kalender_Abo (Termine der Kinder im Feed)
  - [Story] Terminerinnerungen_per_Mail (Erinnerungen an Kind und Eltern)
  - [Story] Benutzerrollen_zuweisen, Benutzer_authentifizieren

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Mehrere Kinder
    - **Gegeben** ich bin mit mehreren Kindern verknüpft,
    - **Wenn** ich «Meine Termine» öffne,
    - **Dann** kann ich zwischen meinen eigenen Terminen und denen jedes Kindes umschalten.

- [ ] **Szenario 2:** Kind an- oder abmelden
    - **Gegeben** ich bin Erziehungsberechtigte/r eines Kindes,
    - **Wenn** ich für einen Termin des Kindes zu- oder absage,
    - **Dann** gelten dieselben Regeln wie für das Kind (Anmeldeschluss, «kurzfristig», gesperrte Termine),
    - **Und** der Coach sieht, dass die Antwort von einem Elternteil stammt.

- [ ] **Szenario 3:** Getrennte Eltern
    - **Gegeben** ein Kind hat zwei Erziehungsberechtigte,
    - **Wenn** beide sich anmelden,
    - **Dann** sehen beide die Termine des Kindes, und die letzte Antwort gilt.

- [ ] **Szenario 4:** Keine fremden Kinder
    - **Gegeben** ich bin nicht mit einem Kind verknüpft,
    - **Wenn** ich dessen Termine oder Antworten abrufe,
    - **Dann** erhalte ich keinen Zugriff (403).

## 🗂️ Datenanforderungen / Attribute

Verwendet `guardianship` (Kind ↔ Erziehungsberechtigte, n:n). Weitere Attribute sind je nach Entscheid in den offenen Fragen nötig, z. B. wer die Antwort gegeben hat (`participation.changed_by` existiert bereits).

## 🛠️ Technische Hinweise

- Prüfung «darf Person A für Person B handeln?» zentral (z. B. `GuardianshipService`), nicht pro Controller.
- `ParticipationController::respond` und `GET /me/termine` mit optionalem Kind (`?kind={id}`) erweitern; Berechtigung im Backend bei jedem Request.

## 🚫 Nicht im Umfang (Out of Scope)

- Eltern bearbeiten die Personalien oder das Profil des Kindes.
- Eltern übernehmen Helfereinsätze für das Kind (zu klären).

## ❓ Offene Fragen

- [ ] Ab welchem Alter dürfen Eltern nicht mehr für das Kind antworten (volljährig mit 18)? → *Vorschlag: nur solange das Kind minderjährig ist.*
- [ ] Dürfen beide Erziehungsberechtigten gleichermassen antworten, oder gibt es eine Hauptansprechperson? → *Vorschlag: beide gleichberechtigt, die letzte Antwort gilt.*
- [ ] Sollen Eltern auch Helfereinsätze für das Kind übernehmen können? → *Vorschlag: ja, mit Gutschrift für das Kind; Entscheid beim Club.*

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
