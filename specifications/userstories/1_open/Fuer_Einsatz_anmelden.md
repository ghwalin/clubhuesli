---
name: 📘 Für einen Einsatz anmelden
about: Helfer melden sich für einen offenen Einsatz an; Gruppenvoraussetzung und Mindestalter werden geprüft
title: "[Story] Für einen Einsatz anmelden"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status:** Offen. Diese Story löst die Szenarien 3a und 3b von [Natürliche_Personen_verwalten](../2_doing/Natürliche_Personen_verwalten.md) ab (siehe «Abhängigkeiten»).

## 📖 User Story

**Als** Helfer (Spielerin, Elternteil oder Freund des Vereins)
**möchte ich** mich für einen offenen Helfereinsatz anmelden,
**damit** ich weiss, wofür ich eingeteilt bin, und der Einsatz einer Spielerin als Pflichteinsatz angerechnet wird.

## 🧭 Kontext & Hintergrund

- Epic: [Helfereinsätze verwalten](Helfereinsaetze_verwalten.md) (Grundregeln siehe dort)
- Grundlage: `../../models/helpers.md` (Einsatz: Helfer, Gutschrift, Bemerkung)
- Laut `../../Clubadmin.md` dürfen Spielerinnen Helfereinsätze melden und Eltern/Freunde Helfereinsätze **zu Gunsten einer beliebigen Spielerin** melden — die Gutschrift ist nicht auf die eigenen Kinder beschränkt (z. B. hilft ein Elternteil für eine Familie aus, die an diesem Tag nicht kann).
- Laut Entscheid in `../../sprints/sprint2.md` meldet sich jede Person **nur in eigenem Namen** an; es gibt kein «Für ein Kind handeln» bei Helfereinsätzen. Die **Gutschrift** darf aber einer Spielerin zugewiesen werden.
- Zwei Voraussetzungen werden **unterschiedlich** behandelt:
  - **Gruppe** (z. B. «Spielsekretärin»): **harter Block**, weil die Reglemente des Verbands das vorgeben.
  - **Mindestalter**: **Hinweis mit Bestätigung** — der Helfer darf den Einsatz übernehmen, muss aber eine **Vertretung namentlich** erfassen, die den Einsatz mit dem geforderten Alter übernimmt. So können z. B. Geschwister einen Einsatz der Familie übernehmen, ohne das Reglement zu verletzen.
- Fehlt das **Geburtsdatum**, gilt die Person **immer als zu jung** (konservative Auslegung; so wird nie ein Mindestalter stillschweigend umgangen).

## ✅ Akzeptanzkriterien

- [ ] **Szenario 1:** Für einen offenen Einsatz anmelden
    - **Gegeben** ich bin angemeldet, der Anlass «Heimspiel NLB» vom 14.03.2027 hat einen offenen Einsatz «Kuchenbuffet» und ich erfülle alle Voraussetzungen
    - **Wenn** ich mich für diesen Einsatz anmelde
    - **Dann** ist der Einsatz mir zugewiesen, erscheint nicht mehr als offen und ich sehe ihn in meiner Einsatzliste
- [ ] **Szenario 2:** Einsatz ist bereits besetzt
    - **Gegeben** ein Einsatz wurde in der Zwischenzeit von einer anderen Person übernommen
    - **Wenn** ich mich dafür anmelde
    - **Dann** wird die Anmeldung mit der Meldung «Dieser Einsatz ist bereits besetzt» abgelehnt und die Ansicht aktualisiert
- [ ] **Szenario 3:** Gutschrift zu Gunsten einer Spielerin
    - **Gegeben** ich bin Elternteil von Anna Muster, Spielerin im Team «U17B»
    - **Wenn** ich mich für einen Einsatz anmelde und als Gutschrift «Anna Muster» wähle
    - **Dann** wird der Einsatz Anna Muster als Pflichteinsatz angerechnet (siehe [Pflichteinsätze festlegen](Pflichteinsaetze_festlegen.md))
- [ ] **Szenario 4:** Gutschrift an die eigene Person
    - **Gegeben** ich bin selbst Spielerin
    - **Wenn** ich mich für einen Einsatz anmelde
    - **Dann** ist die Gutschrift mit mir vorbelegt und ich kann sie auf eine andere Spielerin ändern
- [ ] **Szenario 4a:** Gutschrift zu Gunsten einer beliebigen Spielerin
    - **Gegeben** ich bin Elternteil von Anna Muster, möchte den Einsatz aber ihrer Teamkollegin Lea Meier gutschreiben
    - **Wenn** ich bei der Anmeldung «Lea Meier» als Gutschrift wähle
    - **Dann** wird der Einsatz gespeichert und Lea Meier gutgeschrieben; die Auswahl ist **nicht** auf die eigenen Kinder beschränkt
- [ ] **Szenario 5:** Anmeldung ohne Gutschrift
    - **Gegeben** ich bin Funktionär und habe keine Spielerin im Verein
    - **Wenn** ich mich für einen Einsatz anmelde und keine Gutschrift wähle
    - **Dann** wird die Anmeldung gespeichert; der Einsatz zählt an keine Pflichteinsätze
- [ ] **Szenario 6:** Gruppenvoraussetzung nicht erfüllt (harter Block)
    - **Gegeben** der Einsatz «Spielsekretär» verlangt die Gruppe «Spielsekretärin» und ich bin nicht Mitglied dieser Gruppe
    - **Wenn** ich mich dafür anmelden will
    - **Dann** wird der Einsatz nicht als anmeldbar angeboten bzw. die Anmeldung wird mit der Meldung «Für diesen Einsatz ist die Gruppe «Spielsekretärin» erforderlich» abgelehnt — eine Bestätigung ist **nicht** möglich
- [ ] **Szenario 7:** Gruppenvoraussetzung transitiv erfüllt
    - **Gegeben** der Einsatz verlangt die Gruppe «Funktionärin» und ich bin Mitglied der Untergruppe «Spielsekretärin»
    - **Wenn** ich mich anmelde
    - **Dann** ist die Voraussetzung erfüllt und die Anmeldung wird gespeichert
- [ ] **Szenario 8:** Mindestalter nicht erfüllt — Hinweis und Vertretung
    - **Gegeben** der Einsatz «Spielsekretär» verlangt ein Mindestalter von 16 Jahren und ich bin laut Geburtsdatum 14 Jahre alt
    - **Wenn** ich mich für diesen Einsatz anmelde
    - **Dann** erscheint der Hinweis «Für diesen Einsatz ist ein Mindestalter von 16 Jahren erforderlich» und ich muss bestätigen, dass eine Person mit dem geforderten Alter den Einsatz für mich übernimmt, **und deren Namen erfassen**
- [ ] **Szenario 9:** Vertretung ist Pflicht
    - **Gegeben** ich bin zu jung für den Einsatz und der Hinweis wird angezeigt
    - **Wenn** ich bestätige, aber keinen Namen der Vertretung erfasse
    - **Dann** wird die Anmeldung mit der Meldung «Bitte den Namen der Person erfassen, die den Einsatz übernimmt» abgelehnt
- [ ] **Szenario 10:** Anmeldung mit Vertretung gespeichert
    - **Gegeben** ich bin 14 Jahre alt und erfasse «Peter Muster» als Vertretung
    - **Wenn** ich die Anmeldung bestätige
    - **Dann** ist der Einsatz mir zugewiesen und zeigt zusätzlich «Vertretung: Peter Muster»; die Helferkoordinatorin sieht die Vertretung in der Einsatzliste
- [ ] **Szenario 11:** Kein Geburtsdatum gilt als «zu jung»
    - **Gegeben** bei mir ist kein Geburtsdatum erfasst und der Einsatz verlangt ein Mindestalter von 16 Jahren
    - **Wenn** ich mich anmelde
    - **Dann** werde ich wie eine zu junge Person behandelt: Hinweis, Bestätigung und namentliche Vertretung sind erforderlich
- [ ] **Szenario 12:** Kein Mindestalter gefordert
    - **Gegeben** der Einsatz «Kuchenbuffet» hat kein Mindestalter
    - **Wenn** ich mich anmelde, unabhängig von Alter und Geburtsdatum
    - **Dann** wird die Anmeldung ohne Hinweis und ohne Vertretung gespeichert
- [ ] **Szenario 13:** Nur in eigenem Namen anmelden
    - **Gegeben** ich bin Elternteil von Anna Muster
    - **Wenn** ich einen Einsatz **auf Anna Muster** anmelden will
    - **Dann** wird das nicht angeboten: ich melde mich selbst an und wähle Anna Muster als **Gutschrift** (Entscheid aus `../../sprints/sprint2.md`)
- [ ] **Szenario 14:** Bemerkung erfassen
    - **Gegeben** ich melde mich für einen Einsatz an
    - **Wenn** ich eine Bemerkung «komme 10 Minuten später» erfasse
    - **Dann** wird sie zum Einsatz gespeichert und ist für die Helferkoordinatorin sichtbar
- [ ] **Szenario 15:** Beschreibung des Einsatzes aufrufen
    - **Gegeben** die Einsatzart hat eine Beschreibung als URL
    - **Wenn** ich den Einsatz öffne
    - **Dann** wird die Beschreibung als Link angezeigt
- [ ] **Szenario 16:** Eigene Anmeldung zurückziehen
    - **Gegeben** ich habe einen Einsatz übernommen und der Anlass liegt in der Zukunft
    - **Wenn** ich die Anmeldung zurückziehe
    - **Dann** ist der Einsatz wieder offen, die Helferkoordinatorin wird informiert und der Einsatz zählt nicht mehr an die Gutschrift
- [ ] **Szenario 17:** Fremde Anmeldung nicht änderbar
    - **Gegeben** ein Einsatz ist einer anderen Person zugewiesen
    - **Wenn** ich ihn ändern oder zurückziehen will
    - **Dann** wird das abgelehnt; nur die Person selbst, die Helferkoordinatorin, Admin und Geschäftsstelle dürfen das
- [ ] **Szenario 18:** Anlass abgesagt oder vergangen
    - **Gegeben** der Anlass ist auf «inaktiv» gesetzt oder sein Datum liegt in der Vergangenheit
    - **Wenn** ich mich für einen Einsatz anmelden will
    - **Dann** wird die Anmeldung mit einer entsprechenden Meldung abgelehnt
- [ ] **Szenario 19:** Nicht angemeldete Person
    - **Gegeben** ich bin nicht angemeldet
    - **Wenn** ich die Einsatzliste öffne
    - **Dann** sehe ich die Einsätze nicht und werde zur Anmeldung geleitet
- [ ] **Szenario 20:** Anmeldung durch die Helferkoordinatorin
    - **Gegeben** eine Person hat sich telefonisch gemeldet
    - **Wenn** ich als Helferkoordinatorin den Einsatz dieser Person zuweise
    - **Dann** gelten dieselben Prüfungen (Gruppe hart, Mindestalter mit Vertretung) und die Zuweisung wird gespeichert

## 🗂️ Datenanforderungen / Attribute

| Attribut            | Typ          | Pflicht | Validierung / Regeln                                                                  | Beispiel            |
|---------------------|--------------|---------|---------------------------------------------------------------------------------------|---------------------|
| Einsatz             | Verknüpfung  | ✅      | muss offen sein; Anlass aktiv und nicht in der Vergangenheit                          | Kuchenbuffet S1     |
| Helfer              | Verknüpfung  | ✅      | die **angemeldete** natürliche Person (Ausnahme: Koordinatorin weist zu)              | Peter Muster        |
| Gutschrift          | Verknüpfung  | ❌      | **jedes** Teammitglied mit Rolle Spielerin in der Saison des Anlasses; keine Einschränkung auf eigene Kinder | Anna Muster |
| Vertretung (Name)   | Text         | bedingt | **Pflicht**, wenn das Mindestalter nicht erfüllt (oder Geburtsdatum fehlt); max. 100 Zeichen | Peter Muster sen. |
| Vertretung (Telefon)| Telefon      | ❌      | gültige Telefonnummer                                                                 | +41 79 123 45 67    |
| Bestätigung Alter   | Boolean      | bedingt | **Pflicht** = true, wenn das Mindestalter nicht erfüllt                               | true                |
| Bemerkung           | Text         | ❌      | Freitext, max. 500 Zeichen                                                            | komme später        |
| Angemeldet am       | DateTime     | ✅      | vom System gesetzt                                                                    | –                   |

## 🛠️ Technische Hinweise

- Die Anmeldung setzt `helperId` (und optional `creditedMemberId`, `substituteName`, `substitutePhone`, `remark`) auf dem bestehenden `HelperAssignment`; es entsteht kein neuer Datensatz.
- **Nebenläufigkeit:** Die Zuweisung erfolgt mit einem bedingten Update (`UPDATE … SET helper_id = ? WHERE id = ? AND helper_id IS NULL`). Greift es nicht, gilt Szenario 2.
- Die **Gruppenprüfung** läuft im Backend gegen die abgeleitete (transitive) Gruppenzugehörigkeit der Saison des Anlasses und wird nie durch ein Flag aus dem Frontend übergangen.
- Die **Altersprüfung** rechnet das Alter **auf das Datum des Anlasses**, nicht auf das Datum der Anmeldung. Ein fehlendes Geburtsdatum führt zum gleichen Pfad wie «zu jung».
- Die **Vertretung ist ein Freitext** (Name, optional Telefon) und keine Verknüpfung auf eine Person: sie ist oft ein Elternteil oder Bekannter ohne Konto. Ihr Alter kann deshalb nicht geprüft werden — die Bestätigung des Helfers ist die Zusicherung.
- Setter-Validierung: `substituteName` ist Pflicht, sobald `ageConfirmed` gesetzt wird; `ageConfirmed` darf nur gesetzt sein, wenn das Mindestalter tatsächlich nicht erfüllt ist.
- API (Vorschlag): `POST /helper/assignments/{id}/signup` (Body: `creditedMemberId`, `substituteName`, `substitutePhone`, `ageConfirmed`, `remark`), `DELETE /helper/assignments/{id}/signup`.
- Für die Rollen: Spielerin, Eltern/Helfer und Helferkoordinatorin müssen aus [Benutzerrollen_zuweisen](../2_doing/Benutzerrollen_zuweisen.md) vorhanden sein (dort Szenarien 3, 4 und 4a, Enum `helper_coordinator`); keine davon ist bisher umgesetzt.

## 🔗 Abhängigkeiten

- **Löst ab:** Die Szenarien **3a** («Für Helfer ist ein Geburtsdatum erforderlich» → abgelehnt) und **3b** («Mindestalter für diesen Einsatz: 16 Jahre» → abgelehnt) in [Natürliche_Personen_verwalten](../2_doing/Natürliche_Personen_verwalten.md) widersprechen dieser Story: Es wird **nicht** abgelehnt, sondern mit Hinweis und namentlicher Vertretung bestätigt. Beide Szenarien sind entsprechend anzupassen; die Formulierung «Geburtsdatum ist Pflicht für Helfer» in `../../models/people.md` ist zu lockern (fehlendes Geburtsdatum = «zu jung»).
- **Benötigt:** Rolle Spielerin und Eltern/Helfer, Rolle Helferkoordinatorin, [Anlass erfassen und Einsätze generieren](Anlass_erfassen_und_Einsaetze_generieren.md)

## 🚫 Nicht im Umfang (Out of Scope)

- Tausch eines Einsatzes direkt mit einer anderen Person
- Warteliste für bereits besetzte Einsätze
- Bestätigung oder Anwesenheitskontrolle nach dem Anlass
- Erinnerung vor dem Einsatz

## ❓ Offene Fragen

- Darf sich eine Person für **mehrere** Einsätze derselben Schicht anmelden (zeitliche Überschneidung)?
- Soll das Zurückziehen bis unmittelbar vor dem Anlass möglich sein oder braucht es eine Frist?
- Darf die Gutschrift nachträglich geändert werden, nachdem der Anlass stattgefunden hat?
- Muss die Vertretung ihrerseits die **Gruppenvoraussetzung** erfüllen — und wie liesse sich das prüfen, wenn sie nur als Name erfasst ist?
