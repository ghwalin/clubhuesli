---
name: 📘 Für einen Einsatz anmelden
about: Helfer melden sich für einen offenen Einsatz an; Gruppenvoraussetzung und Mindestalter werden geprüft
title: "[Story] Für einen Einsatz anmelden"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (Sprint 4):** Umgesetzt und getestet (Backend `HelperSignupController`/`HelperSignupService`, Oberfläche `#/einsaetze`; Tests `tests/behat/features/einsatz_anmelden.feature`, `tests/behat/ui/einsatz_anmelden.feature`). Die Anzeige der Namen für die Koordinatorin und Beschreibung/Info-URL in der Einsatzliste kommt mit «Einsätze pro Anlass anzeigen» (umgesetzt). Diese Story löst die Szenarien 3a und 3b von [Natürliche_Personen_verwalten](Natürliche_Personen_verwalten.md) ab (siehe «Abhängigkeiten»).

## 📖 User Story

**Als** angemeldeter Benutzer (Spielerin, Elternteil, Freund, Partner oder Geschwister; dafür gibt es keine eigene Rolle)
**möchte ich** mich für einen offenen Helfereinsatz anmelden,
**damit** ich weiss, wofür ich eingeteilt bin, und der Einsatz einer Spielerin als Pflichteinsatz angerechnet wird.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Grundlage: `../../models/helpers.md` (Einsatz: Helfer, Gutschrift, Bemerkung)
- Jeder **Benutzer mit Konto** darf Helfereinsätze melden (Basiszugang); es braucht dafür keine Rolle. Eltern, Freunde, Partner und Geschwister melden Helfereinsätze **zu Gunsten einer beliebigen Spielerin**. Die **Spielerin** ergibt sich aus der Teammitgliedschaft der aktuellen Saison. Die **Geschäftsstelle** hat hier keine besonderen Rechte — die Gutschrift ist nicht auf die eigenen Kinder beschränkt (z. B. hilft ein Elternteil für eine Familie aus, die an diesem Tag nicht kann).
- Laut Entscheid in `../../sprints/sprint2.md` meldet sich jede Person **nur in eigenem Namen** an; es gibt kein «Für ein Kind handeln» bei Helfereinsätzen. Die **Gutschrift** darf aber einer Spielerin zugewiesen werden.
- Zwei Voraussetzungen werden **unterschiedlich** behandelt:
  - **Gruppen** (z. B. «Spielsekretärin»): **harter Block**, weil die Reglemente des Verbands das vorgeben. Es genügt die Zugehörigkeit zu **mindestens einer** der geforderten Gruppen (ODER).
  - **Mindestalter**: **Warnung mit Bestätigung** — der Helfer darf den Einsatz übernehmen, muss aber eine **Vertretung namentlich** erfassen, die den Einsatz mit dem geforderten Alter übernimmt. So können z. B. Geschwister einen Einsatz der Familie übernehmen, ohne das Reglement zu verletzen.
- Fehlt das **Geburtsdatum**, gilt die Person **immer als zu jung** (konservative Auslegung; so wird nie ein Mindestalter stillschweigend umgangen).
- Entscheid: Eine Person darf sich für **mehrere Einsätze** anmelden, auch für zeitlich überlappende oder gleichzeitige. Dann erscheint eine **Warnung**, aber keine Sperre (auch nicht für die Koordinatorin).
- Entscheid: Es gibt **keinen Anmeldeschluss**; die Anmeldung ist bis zum **Ende der Schicht** möglich. Das **Zurückziehen** ist bis **10 Tage vor Schichtbeginn** selbst möglich; danach muss die Helferkoordinatorin kontaktiert werden. Die Koordinatorin darf Einträge jederzeit einfügen, ändern und löschen.
- Entscheid: Die **Gutschrift** darf der Helfer bis zum Anlass selbst ändern; danach nur die Koordinatorin (mit Protokoll).
- Entscheid: Die **Vertretung** ist ein Name. Das System prüft ihre Voraussetzungen nicht; der Helfer **bestätigt** sie.

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Für einen offenen Einsatz anmelden
    - **Gegeben** ich bin angemeldet, der Anlass «Heimspiel NLB» vom 14.03.2027 hat einen offenen Einsatz «Kuchenbuffet» und ich erfülle alle Voraussetzungen
    - **Wenn** ich mich für diesen Einsatz anmelde
    - **Dann** ist der Einsatz mir zugewiesen, erscheint nicht mehr als offen und ich sehe ihn in meiner Einsatzliste
- [x] **Szenario 2:** Einsatz ist bereits besetzt
    - **Gegeben** ein Einsatz wurde in der Zwischenzeit von einer anderen Person übernommen
    - **Wenn** ich mich dafür anmelde
    - **Dann** wird die Anmeldung mit der Meldung «Dieser Einsatz ist bereits besetzt» abgelehnt und die Ansicht aktualisiert
- [x] **Szenario 3:** Gutschrift zu Gunsten einer Spielerin
    - **Gegeben** ich bin Elternteil von Anna Muster, Spielerin im Team «U17B»
    - **Wenn** ich mich für einen Einsatz anmelde und als Gutschrift «Anna Muster» wähle
    - **Dann** wird der Einsatz Anna Muster als Pflichteinsatz angerechnet (siehe [Pflichteinsätze festlegen](Pflichteinsaetze_festlegen.md))
- [x] **Szenario 3a:** Minderjährige Spielerinnen in der Auswahl
    - **Gegeben** «Anna Muster» ist minderjährig
    - **Wenn** ich bei der Anmeldung die Auswahl «Gutschrift für eine Spielerin» öffne
    - **Dann** steht dort nur der Vorname mit dem ersten Buchstaben des Nachnamens («Anna M.»)
    - **Und** nach der Anmeldung steht auch in der Spalte «Gutschrift» meiner Einsätze nur «Anna M.»
- [x] **Szenario 4:** Gutschrift an die eigene Person
    - **Gegeben** ich bin selbst Spielerin
    - **Wenn** ich mich für einen Einsatz anmelde
    - **Dann** ist die Gutschrift mit mir vorbelegt und ich kann sie auf eine andere Spielerin ändern
- [x] **Szenario 4a:** Gutschrift zu Gunsten einer beliebigen Spielerin
    - **Gegeben** ich bin Elternteil von Anna Muster, möchte den Einsatz aber ihrer Teamkollegin Lea Meier gutschreiben
    - **Wenn** ich bei der Anmeldung «Lea Meier» als Gutschrift wähle
    - **Dann** wird der Einsatz gespeichert und Lea Meier gutgeschrieben; die Auswahl ist **nicht** auf die eigenen Kinder beschränkt
- [x] **Szenario 5:** Anmeldung ohne Gutschrift
    - **Gegeben** ich bin Funktionär und habe keine Spielerin im Verein
    - **Wenn** ich mich für einen Einsatz anmelde und keine Gutschrift wähle
    - **Dann** wird die Anmeldung gespeichert; der Einsatz zählt an keine Pflichteinsätze
- [x] **Szenario 6:** Gruppenvoraussetzung nicht erfüllt (harter Block)
    - **Gegeben** der Einsatz «Spielsekretär» verlangt die Gruppe «Spielsekretärin» und ich bin nicht Mitglied dieser Gruppe
    - **Wenn** ich mich dafür anmelden will
    - **Dann** wird der Einsatz nicht als anmeldbar angeboten bzw. die Anmeldung wird mit der Meldung «Für diesen Einsatz bist du nicht berechtigt (erforderlich: Gruppe «Spielsekretärin»)» abgelehnt — eine Bestätigung ist **nicht** möglich
- [x] **Szenario 6a:** Mehrere Gruppen als Voraussetzung
    - **Gegeben** der Einsatz verlangt die Gruppen «Schiedsrichter» **oder** «Coaches» und ich bin Mitglied von «Coaches»
    - **Wenn** ich mich anmelde
    - **Dann** ist die Voraussetzung erfüllt; es genügt eine der Gruppen
- [x] **Szenario 7:** Gruppenvoraussetzung transitiv erfüllt
    - **Gegeben** der Einsatz verlangt die Gruppe «Funktionärin» und ich bin Mitglied der Untergruppe «Spielsekretärin»
    - **Wenn** ich mich anmelde
    - **Dann** ist die Voraussetzung erfüllt und die Anmeldung wird gespeichert
- [x] **Szenario 8:** Mindestalter nicht erfüllt — Hinweis und Vertretung
    - **Gegeben** der Einsatz «Spielsekretär» verlangt ein Mindestalter von 16 Jahren und ich bin laut Geburtsdatum 14 Jahre alt
    - **Wenn** ich mich für diesen Einsatz anmelde
    - **Dann** erscheint die Warnung «Für diesen Einsatz musst du mindestens 16 Jahre alt sein. Akzeptiere nur, wenn ein Freund oder Familienmitglied den Einsatz für dich übernimmt» und ich muss bestätigen, dass eine Person mit dem geforderten Alter den Einsatz für mich übernimmt, **und deren Namen erfassen**
- [x] **Szenario 9:** Vertretung ist Pflicht
    - **Gegeben** ich bin zu jung für den Einsatz und der Hinweis wird angezeigt
    - **Wenn** ich bestätige, aber keinen Namen der Vertretung erfasse
    - **Dann** wird die Anmeldung mit der Meldung «Bitte den Namen der Person erfassen, die den Einsatz übernimmt» abgelehnt
- [x] **Szenario 10:** Anmeldung mit Vertretung gespeichert
    - **Gegeben** ich bin 14 Jahre alt und erfasse «Peter Muster» als Vertretung
    - **Wenn** ich die Anmeldung bestätige
    - **Dann** ist der Einsatz mir zugewiesen und zeigt zusätzlich «Vertretung: Peter Muster»; die Helferkoordinatorin sieht die Vertretung in der Einsatzliste
- [x] **Szenario 11:** Kein Geburtsdatum gilt als «zu jung»
    - **Gegeben** bei mir ist kein Geburtsdatum erfasst und der Einsatz verlangt ein Mindestalter von 16 Jahren
    - **Wenn** ich mich anmelde
    - **Dann** werde ich wie eine zu junge Person behandelt: Warnung (mit Hinweis, dass das Geburtsdatum fehlt), Bestätigung und namentliche Vertretung sind erforderlich
- [x] **Szenario 12:** Kein Mindestalter gefordert
    - **Gegeben** der Einsatz «Kuchenbuffet» hat kein Mindestalter
    - **Wenn** ich mich anmelde, unabhängig von Alter und Geburtsdatum
    - **Dann** wird die Anmeldung ohne Hinweis und ohne Vertretung gespeichert
- [x] **Szenario 12a:** Vertretung bestätigt die Voraussetzungen
    - **Gegeben** der Einsatz hat eine Gruppenvoraussetzung oder ein Mindestalter und ich erfasse eine Vertretung (z. B. «Anna Muster (Mutter)»)
    - **Wenn** ich die Anmeldung bestätige
    - **Dann** muss ich ankreuzen «Meine Vertretung erfüllt diese Voraussetzungen»; das System prüft die Vertretung nicht (nur ein Name), die Helferkoordinatorin sieht Helfer, Vertretung und Bestätigung. Die Gutschrift bleibt beim Helfer bzw. beim gewählten Teammitglied, nicht bei der Vertretung
- [x] **Szenario 12b:** Warnung bei überlappender oder gleichzeitiger Schicht
    - **Gegeben** ich bin bereits für «Kuchenbuffet» (10:00–13:00) angemeldet
    - **Wenn** ich mich für «Spielsekretär» (12:00–15:00) oder eine gleichzeitige Schicht anmelde
    - **Dann** erscheint die Warnung «Du bist zu dieser Zeit bereits für einen anderen Einsatz angemeldet»; nach Bestätigung wird die Anmeldung gespeichert, es gibt keine Sperre (auch nicht bei Zuweisung durch die Koordinatorin)
- [x] **Szenario 13:** Nur in eigenem Namen anmelden
    - **Gegeben** ich bin Elternteil von Anna Muster
    - **Wenn** ich einen Einsatz **auf Anna Muster** anmelden will
    - **Dann** wird das nicht angeboten: ich melde mich selbst an und wähle Anna Muster als **Gutschrift** (Entscheid aus `../../sprints/sprint2.md`)
- [x] **Szenario 14:** Bemerkung erfassen
    - **Gegeben** ich melde mich für einen Einsatz an
    - **Wenn** ich eine Bemerkung «komme 10 Minuten später» erfasse
    - **Dann** wird sie zum Einsatz gespeichert und ist für die Helferkoordinatorin sichtbar
- [x] **Szenario 15:** Beschreibung des Einsatzes aufrufen
    - **Gegeben** die Einsatzart hat einen Beschreibungstext und eine Info-URL
    - **Wenn** ich den Einsatz öffne
    - **Dann** wird der Text angezeigt und die URL als Link «Mehr Infos»
- [x] **Szenario 16:** Eigene Anmeldung zurückziehen (bis 10 Tage vor Schichtbeginn)
    - **Gegeben** ich habe einen Einsatz übernommen und die Schicht beginnt in mehr als 10 Tagen
    - **Wenn** ich die Anmeldung zurückziehe
    - **Dann** ist der Einsatz wieder offen und zählt nicht mehr an die Gutschrift; ich zahle keine Strafe
- [x] **Szenario 16a:** Zurückziehen weniger als 10 Tage vor Schichtbeginn
    - **Gegeben** die Schicht beginnt in weniger als 10 Tagen
    - **Wenn** ich die Anmeldung zurückziehen will
    - **Dann** wird die Selbstabmeldung nicht angeboten; es erscheint der Hinweis, die Helferkoordinatorin zu kontaktieren, die den Eintrag ändern oder löschen kann
- [x] **Szenario 16b:** Gutschrift ändern
    - **Gegeben** ich habe mich für einen Einsatz angemeldet
    - **Wenn** ich vor dem Anlass die Gutschrift auf eine andere Spielerin ändere
    - **Dann** wird die Änderung ohne Frist gespeichert; nach dem Anlass kann nur die Helferkoordinatorin die Gutschrift ändern, jede solche Änderung wird mit Datum und Person protokolliert, und bei abgeschlossener Saison erscheint der Hinweis, dass die Bilanz der Vorsaison betroffen ist
- [x] **Szenario 17:** Fremde Anmeldung nicht änderbar
    - **Gegeben** ein Einsatz ist einer anderen Person zugewiesen
    - **Wenn** ich ihn ändern oder zurückziehen will
    - **Dann** wird das abgelehnt; nur die Person selbst, die Helferkoordinatorin und der Admin dürfen das
- [x] **Szenario 18:** Anlass abgesagt oder Schicht vorbei
    - **Gegeben** der Anlass ist auf «abgesagt» gesetzt oder die Schicht ist bereits zu Ende
    - **Wenn** ich mich für einen Einsatz anmelden will
    - **Dann** wird die Anmeldung mit einer entsprechenden Meldung abgelehnt; eine laufende Schicht ist noch anmeldbar (nur die Koordinatorin trägt nach Schichtende nach)
- [x] **Szenario 19:** Nicht angemeldete Person
    - **Gegeben** ich bin nicht angemeldet
    - **Wenn** ich die Einsatzliste öffne
    - **Dann** sehe ich die Einsätze nicht und werde zur Anmeldung geleitet
- [x] **Szenario 20:** Anmeldung durch die Helferkoordinatorin
    - **Gegeben** eine Person hat sich telefonisch gemeldet
    - **Wenn** ich als Helferkoordinatorin den Einsatz dieser Person zuweise
    - **Dann** gelten dieselben Prüfungen (Gruppe hart, Mindestalter mit Vertretung, Warnung bei Überlappung); die Koordinatorin kann auch nach Schichtende Einträge einfügen, ändern oder löschen

## 🗂️ Datenanforderungen / Attribute

| Attribut            | Typ          | Pflicht | Validierung / Regeln                                                                  | Beispiel            |
|---------------------|--------------|---------|---------------------------------------------------------------------------------------|---------------------|
| Einsatz             | Verknüpfung  | ✅      | muss offen sein; Anlass nicht abgesagt; Schicht noch nicht beendet (Koordinatorin: jederzeit)                          | Kuchenbuffet S1     |
| Helfer              | Verknüpfung  | ✅      | die **angemeldete** natürliche Person (Ausnahme: Koordinatorin weist zu)              | Peter Muster        |
| Gutschrift          | Verknüpfung  | ❌      | **jedes** Teammitglied mit Rolle Spielerin (`PLAYER`) in der Saison des Anlasses; keine Einschränkung auf eigene Kinder | Anna Muster |
| Vertretung (Name)   | Text         | bedingt | **Pflicht**, wenn das Mindestalter nicht erfüllt (oder Geburtsdatum fehlt); max. 100 Zeichen | Peter Muster sen. |
| Vertretung (Telefon)| Telefon      | ❌      | gültige Telefonnummer                                                                 | +41 79 123 45 67    |
| Bestätigung Alter   | Boolean      | bedingt | **Pflicht** = true, wenn das Mindestalter nicht erfüllt                               | true                |
| Bestätigung Vertretung | Boolean   | bedingt | **Pflicht** = true, wenn eine Vertretung bei Gruppen- oder Altersvoraussetzung erfasst wird | true          |
| Bemerkung           | Text         | ❌      | Freitext, max. 500 Zeichen                                                            | komme später        |
| Angemeldet am       | DateTime     | ✅      | vom System gesetzt                                                                    | –                   |

## 🛠️ Technische Hinweise

- Die Anmeldung setzt `helperId` (und optional `creditedMemberId`, `substituteName`, `substitutePhone`, `substituteConfirmed`, `remark`) auf dem bestehenden `HelperAssignment`; es entsteht kein neuer Datensatz.
- **Nebenläufigkeit:** Die Zuweisung erfolgt mit einem bedingten Update (`UPDATE … SET helper_id = ? WHERE id = ? AND helper_id IS NULL`). Greift es nicht, gilt Szenario 2.
- Die **Gruppenprüfung** läuft im Backend gegen die abgeleitete (transitive) Gruppenzugehörigkeit der Saison des Anlasses und wird nie durch ein Flag aus dem Frontend übergangen.
- Die **Altersprüfung** rechnet das Alter **auf das Datum des Anlasses**, nicht auf das Datum der Anmeldung. Ein fehlendes Geburtsdatum führt zum gleichen Pfad wie «zu jung».
- Die **Vertretung ist ein Freitext** (Name, optional Telefon) und keine Verknüpfung auf eine Person: sie ist oft ein Elternteil oder Bekannter ohne Konto. Ihr Alter kann deshalb nicht geprüft werden — die Bestätigung des Helfers ist die Zusicherung.
- Die **Überlappungswarnung** vergleicht Start/Ende der Einsätze der Person am selben Tag (aufeinanderfolgende Einsätze, z. B. 10–12 und 12–14, gelten nicht als Überlappung); sie ist eine Warnung, kein Fehler.
- Das Zurückziehen prüft serverseitig `schichtbeginn - 10 Tage`; die Gutschrift-Änderung nach dem Anlass wird protokolliert.
- Setter-Validierung: `substituteName` ist Pflicht, sobald `ageConfirmed` gesetzt wird; `ageConfirmed` darf nur gesetzt sein, wenn das Mindestalter tatsächlich nicht erfüllt ist.
- API: `GET /helper/available`, `GET /helper/my-assignments`, `GET /helper/assignments/{id}/signup-check`, `POST /helper/assignments/{id}/signup` (Body: `creditedPersonId`, `substituteName`, `substitutePhone`, `ageConfirmed`, `remark`), `DELETE /helper/assignments/{id}/signup`.
- Rollen: Es braucht nur die **Rolle Helferkoordinatorin** (`helper_coordinator`, [Benutzerrollen_zuweisen](../3_done/Benutzerrollen_zuweisen.md), Szenario 4a; noch nicht umgesetzt). Spielerin ist die Teammitgliedschaft, Eltern und Freunde sind normale Benutzer. Der **Basiszugang** (Konto ohne Rolle) umfasst neu auch Helfereinsätze anzeigen und anmelden.

## 🔗 Abhängigkeiten

- **Löst ab:** Die Szenarien **3a** («Für Helfer ist ein Geburtsdatum erforderlich» → abgelehnt) und **3b** («Mindestalter für diesen Einsatz: 16 Jahre» → abgelehnt) in [Natürliche_Personen_verwalten](Natürliche_Personen_verwalten.md) widersprechen dieser Story: Es wird **nicht** abgelehnt, sondern mit Hinweis und namentlicher Vertretung bestätigt. Beide Szenarien sind entsprechend anzupassen; die Formulierung «Geburtsdatum ist Pflicht für Helfer» in `../../models/people.md` ist zu lockern (fehlendes Geburtsdatum = «zu jung»).
- **Benötigt:** Rolle Helferkoordinatorin, Basiszugang inkl. Helfereinsätze, [Anlass erfassen und Einsätze generieren](../3_done/Anlass_erfassen_und_Einsaetze_generieren.md)

## 🚫 Nicht im Umfang (Out of Scope)

- Tausch eines Einsatzes direkt mit einer anderen Person
- Warteliste für bereits besetzte Einsätze
- Anwesenheitskontrolle nach dem Anlass (siehe [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md))
- Erinnerung vor dem Einsatz

## ❓ Offene Fragen

Keine.
