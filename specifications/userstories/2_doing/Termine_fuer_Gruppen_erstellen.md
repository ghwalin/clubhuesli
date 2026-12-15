---
name: Termine für Gruppen erstellen
about: Administratoren und die Geschäftsstelle erstellen Termine für beliebige Gruppen (z. B. Vereinsversammlung), die allen Mitgliedern unter «Meine Termine» angezeigt werden
title: "[Story] Termine_fuer_Gruppen_erstellen"
labels: ["user-story", "needs-refinement"]
assignees: []
---
> **Status (Sprint 3):** Umgesetzt und getestet (`tests/behat/features/gruppentermine.feature`, Szenarien 1 bis 11). Die offenen Fragen sind vorläufig so entschieden (bitte bestätigen oder ändern):
> - Admin und Geschäftsstelle erfassen Termine für **jede** aktive Gruppe; Coaches nie (403).
> - Mitglieder von Untergruppen sehen die Termine der Obergruppe, nicht umgekehrt.
> - Alle Mitglieder der Gruppe (jede Rolle, auch Coaches) sehen den Termin und melden sich an; Grundlage ist die Mitgliedschaft der aktuellen Saison ohne Austritt.
> - Keine Option «Anmeldung nicht nötig», keine Einzelpersonen.
> - Name in der Oberfläche: «Anlass» (Art `anlass`).
>
> API: `GET` und `POST /gruppen/{id}/termine`; Ändern, Absagen und Löschen über die bestehenden `/termine/{id}`-Routen (für Anlässe nur Admin und Geschäftsstelle). Die Teilnahmeübersicht eines Anlasses sehen nur Admin und Geschäftsstelle. Datenbank: `database/migrate_anlass.sql`. Oberfläche: Schaltfläche «Termine» in der Gruppendetailansicht (für Admin und Geschäftsstelle bei jeder Gruppe); nicht im Browser automatisch geprüft. Kalender-Abo und Erinnerungen (andere Stories) können `ParticipationService::eventsOf()` und `participantIds()` wiederverwenden.

## 📖 User Story

**Als** Administrator/in oder Mitarbeitende/r der Geschäftsstelle
**möchte ich** Termine auch für andere Gruppen als Teams erfassen, ändern, absagen und löschen (z. B. eine Vereinsversammlung für alle Mitglieder des Vereins),
**damit** alle Mitglieder dieser Gruppen den Termin unter «Meine Termine» in gleicher Art sehen wie ihre Trainings und Matches und sich dafür an- oder abmelden können.

## 🧭 Kontext & Hintergrund

Heute kann nur ein Coach Trainings und Matches für sein eigenes Team erfassen (Story «Trainings_erstellen»). Termine, die nicht zu einem Team gehören, etwa die Vereinsversammlung, der Vorstandsabend oder ein Helferanlass, haben keinen Platz im Kalender. Sie werden über andere Kanäle angekündigt, und die Mitglieder haben keine zentrale Übersicht.

Mit dieser Story können Administratoren und die Geschäftsstelle Termine für **beliebige Gruppen** erfassen (Verein, Abteilung, Team, Vorstand, Helfergruppe usw.). Alle Personen, die zur Gruppe gehören, sehen den Termin unter «Meine Termine» auf dieselbe Weise wie Trainings und Matches: im Kalender der nächsten 4 Wochen mit eigenem Status und in der Liste mit den Schaltflächen «Dabei» und «Nicht dabei». Damit gelten auch dieselben Regeln für Anmeldeschluss, «kurzfristig» und Abwesenheiten (Story «An_und_Abmeldung_für_Trainings_und_Matches»).

- Epic: Trainingsplanung / Spielbetrieb
- Verwandte Stories:
  - [Story] Trainings_erstellen (Terminerfassung pro Team, wird um die Art «Anlass» erweitert)
  - [Story] An_und_Abmeldung_für_Trainings_und_Matches (Ansicht «Meine Termine»)
  - [Story] Benutzerrollen_zuweisen (Rollen Admin und Geschäftsstelle)
  - [Story] Gruppenzuordnungen_verwalten (Mitgliedschaft in Gruppen)
  - [Story] Kalender_Abo, [Story] Terminerinnerungen_per_Mail (sollen auch für diese Termine gelten)

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Termin für eine Gruppe erstellen
    - **Gegeben** ich bin als Administrator/in oder in der Geschäftsstelle angemeldet,
    - **Wenn** ich einen neuen Termin erfasse, eine Gruppe auswähle und die Pflichtfelder ausfülle (Titel, Datum, Start, Ende, Ort),
    - **Dann** wird der Termin gespeichert und erscheint im Kalender der gewählten Gruppe.

- [x] **Szenario 2:** Anzeige bei allen Mitgliedern
    - **Gegeben** ein Termin für die Gruppe «Verein» existiert und ich bin Mitglied dieser Gruppe (oder einer ihrer Untergruppen),
    - **Wenn** ich «Meine Termine» öffne,
    - **Dann** sehe ich den Termin im Kalender und in der Liste in gleicher Art wie meine Trainings und Matches (mit eigenem Status und den Schaltflächen «Dabei» und «Nicht dabei»),
    - **Und** der Termin ist klar als Anlass erkennbar (z. B. mit dem Gruppennamen und einer eigenen Kennzeichnung).

- [x] **Szenario 3:** Nur Mitglieder sehen den Termin
    - **Gegeben** ein Termin ist für die Gruppe «Vorstand» erfasst,
    - **Wenn** eine Person, die nicht zu dieser Gruppe gehört, «Meine Termine» öffnet,
    - **Dann** sieht sie diesen Termin nicht.

- [x] **Szenario 4:** Untergruppen
    - **Gegeben** ich erfasse einen Termin für eine übergeordnete Gruppe (z. B. «Verein»),
    - **Wenn** Personen in einer Untergruppe (z. B. einem Team) Mitglied sind,
    - **Dann** sehen auch diese den Termin, ohne dass er einzeln für jede Untergruppe erfasst werden muss (siehe offene Fragen zur Hierarchie).

- [x] **Szenario 5:** An- und Abmeldung
    - **Gegeben** ich sehe einen Gruppentermin unter «Meine Termine»,
    - **Wenn** ich «Dabei» oder «Nicht dabei» wähle (bei Abmeldung mit Grund),
    - **Dann** wird meine Antwort gespeichert,
    - **Und** es gelten dieselben Regeln wie bei Trainings (Anmeldeschluss, «kurzfristig», Abwesenheiten, Rücksetzen bei Verschiebung).

- [x] **Szenario 6:** Teilnahmeübersicht
    - **Gegeben** ich habe den Termin erstellt oder bin Administrator/in bzw. in der Geschäftsstelle,
    - **Wenn** ich den Termin öffne und «Teilnahme» wähle,
    - **Dann** sehe ich, wer angemeldet, abgemeldet oder noch offen ist, samt Gründen und Kommentaren,
    - **Und** andere Mitglieder sehen nur die Anzahl der Anmeldungen.

- [x] **Szenario 7:** Pflichtfelder fehlen oder ungültige Zeiten
    - **Gegeben** ich erstelle einen Termin für eine Gruppe,
    - **Wenn** ich speichere, ohne Gruppe, Titel, Datum, Zeiten oder Ort auszufüllen, die Endzeit vor der Startzeit liegt oder das Datum in der Vergangenheit liegt,
    - **Dann** wird der Termin nicht gespeichert und die Fehler werden verständlich angezeigt.

- [x] **Szenario 8:** Termin bearbeiten, absagen und löschen
    - **Gegeben** ein Gruppentermin existiert und liegt in der Zukunft,
    - **Wenn** ich ihn ändere, absage oder (nach Rückfrage) lösche,
    - **Dann** wird der Termin aktualisiert, als «abgesagt» angezeigt bzw. mit seinen Teilnahmen gelöscht,
    - **Und** bei geänderter Zeit oder geändertem Datum werden die Teilnahmen auf «offen» zurückgesetzt.

- [x] **Szenario 9:** Wiederkehrender Termin
    - **Gegeben** ich erstelle einen Gruppentermin,
    - **Wenn** ich «wöchentlich wiederholen» wähle und ein Enddatum setze,
    - **Dann** werden alle Termine bis zum Enddatum erstellt, jeder als eigener Datensatz einer Serie.

- [x] **Szenario 10:** Keine Berechtigung
    - **Gegeben** ich bin Coach, Spieler/in oder habe keine Rolle,
    - **Wenn** ich versuche, einen Termin für eine Gruppe zu erstellen, zu ändern oder zu löschen, für die ich nicht zuständig bin,
    - **Dann** werden die Funktionen im UI nicht angezeigt,
    - **Und** das Backend lehnt die Anfrage ab (HTTP 403).

- [x] **Szenario 11:** Mitglied tritt später bei oder aus
    - **Gegeben** ein Gruppentermin liegt in der Zukunft,
    - **Wenn** eine Person der Gruppe beitritt bzw. aus ihr austritt,
    - **Dann** sieht die Person den Termin ab dem Beitritt bzw. nicht mehr nach dem Austritt, ohne dass der Termin angepasst werden muss.

## 🗂️ Datenanforderungen / Attribute

Gruppentermine nutzen dieselbe Tabelle `team_event` wie Trainings und Matches. `team_id` verweist bereits auf `club_group` und kann daher auch eine Nicht-Team-Gruppe sein.

**Erweiterung `team_event`**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `art` | Enum (`training`, `match`, **`anlass`**) | ja | Neuer Wert `anlass` für Termine ohne Teambezug (z. B. Versammlung). Heisst fachlich «Termin». |
| `team_id` | UUID | ja | Bleibt Pflicht. Referenz auf die Gruppe (Team oder andere Gruppe). Namensänderung zu `group_id` prüfen. |
| `title` | String (max. 100) | bedingt | Pflicht bei `art = anlass` (bei Trainings optional) |
| `description` | Text | nein | Traktanden, Hinweise |
| `max_participants`, `deadline` | | nein | Wie bei Trainings; Default-Anmeldeschluss zu klären |

Übrige Felder (`event_date`, `start_time`, `end_time`, `location`, `series_id`, `status`, `created_by`) bleiben unverändert. `opponent` und `home` bleiben leer.

**Berechtigung:** Keine neue Rolle. Die Rollen `admin` und `office` (Geschäftsstelle) in `person_role` genügen.

## 🛠️ Technische Hinweise

- **Berechtigung:** Im Backend prüfen, nicht nur im UI. Admin und Geschäftsstelle dürfen Termine für jede Gruppe verwalten (bisher lesen sie den Kalender nur). Coaches bleiben auf ihre eigenen Teams beschränkt (bestehende Regel).
- **Empfänger bestimmen:** «Meine Termine» muss neben den Teams der Spielerin (Saison) neu auch die Gruppen der Person berücksichtigen. Die Mitgliedschaft ergibt sich aus der Gruppenzuordnung (siehe `specifications/models/groups.md`, Hierarchie). Die Abfrage soll Untergruppen berücksichtigen (rekursiv oder über einen vorberechneten Pfad).
- **API (Vorschlag):** `POST /gruppen/{gruppeId}/termine`, `GET /gruppen/{gruppeId}/termine`. Änderungen, Absagen und Löschen laufen weiter über `PATCH /termine/{id}`, `POST /termine/{id}/absagen`, `DELETE /termine/{id}`.
- **Teilnahme:** `participation` und `ParticipationService` werden unverändert wiederverwendet. Prüfen, wie `terminTyp` der Teilnahme mit `anlass` umgeht.
- **Darstellung:** In Kalender und Liste von «Meine Termine» einen Titel statt «Training» bzw. Gegner anzeigen und eine eigene Kennzeichnung (Farbe oder Symbol) verwenden. Der Tageshintergrund (offen/angemeldet/abgemeldet) gilt unverändert.
- **Kalender-Abo und Erinnerungen:** Die Stories «Kalender_Abo» und «Terminerinnerungen_per_Mail» sollen Gruppentermine mit einschliessen. Die Abfrage für die Empfänger soll gemeinsam genutzt werden.
- **Zeitzone:** wie bei Trainings (lokale Zeit `Europe/Zurich`).
- **Tests:** Behat-Feature für Berechtigung und Sichtbarkeit, Unit-Test für die Empfängerabfrage (Mitgliedschaft, Untergruppen, Beitritt/Austritt).

## 🚫 Nicht im Umfang (Out of Scope)

- Benachrichtigungen bei neuen oder geänderten Terminen (eigener Sprint).
- Aufgebot und Matchspezifisches (Gegner, Heim/Auswärts) für Gruppentermine.
- Einladung von Einzelpersonen ausserhalb einer Gruppe.
- Zusätzliche Wiederholungsarten (z. B. monatlich).
- Anmeldung durch Eltern im Namen von Kindern (wie bei Trainings noch offen).

## ❓ Offene Fragen

- [ ] Dürfen Admin und Geschäftsstelle Termine für **jede** Gruppe erfassen, oder nur für Gruppen, für die sie zuständig sind?
- [ ] Sehen Mitglieder von Untergruppen Termine der übergeordneten Gruppe (z. B. alle Teams die Vereinsversammlung)? Und umgekehrt nicht?
- [ ] Sollen auch Mitglieder mit Rolle «Eltern/Helfer» oder ohne Spielerinnenstatus die Termine sehen und sich anmelden dürfen?
- [ ] Braucht es pro Termin eine Option «Anmeldung nicht nötig» (nur Info)?
- [ ] Sollen Zusammenhang mit Saison und Gruppenzuordnung (Gültigkeit der Mitgliedschaft) berücksichtigt werden?
- [ ] Soll der Termin auch einzelnen Personen zusätzlich zugewiesen werden können (z. B. Vorstandsmitglieder)?
- [ ] Soll die Art in der Oberfläche «Anlass» oder «Termin» heissen? (Bei Konflikt mit den Anlässen der Helfereinsätze ist ein anderer Name nötig.)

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
