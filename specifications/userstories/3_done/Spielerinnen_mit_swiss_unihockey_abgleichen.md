---
name: Spielerinnen mit swiss unihockey abgleichen
about: Export der aktuellen Spielerinnen aus dem Portal von swiss unihockey mit der Datenbank abgleichen
title: "[Story] Spielerinnen_mit_swiss_unihockey_abgleichen"
labels: ["user-story"]
assignees: []
---

> **Status:** Umgesetzt als Kommandozeilenskript `bin/sync_swiss_unihockey.php` (Logik in `src/Import/SwissUnihockeyReconciler.php`, Tests in `tests/unit/SwissUnihockeyReconcilerTest.php`). Ein Behat-Szenario gibt es nicht, weil das Skript interaktiv ist. Abgenommen am 23.12.2026.

## 📖 User Story

**Als** Geschäftsführer
**möchte ich** den Export der aktuellen Spielerinnen aus dem Portal von swiss unihockey mit den Personen in Clubhüsli abgleichen und die Abweichungen nach Rückfrage übernehmen,
**damit** Spielerinnen, Erziehungsberechtigte, Adressen, E-Mail-Adressen und Lizenznummern im Verein und beim Verband übereinstimmen, ohne dass ich alles von Hand nachführen muss.

## 🧭 Kontext & Hintergrund

- Der Verband ist die Quelle für Lizenzen und Stammdaten der lizenzierten Spielerinnen. Der Export ist eine CSV-Datei (Trennzeichen `;`) mit den Spalten `Lizenznr.;Anrede;Nachname;Vorname;Geburtsdatum;Lizenz;E-Mail;Erziehungsberechtigte;Strasse;Adresszusatz;PLZ;Ort;Land;Stammdatenvalidierung`.
- Die Spalte `Erziehungsberechtigte` enthält Name und E-Mail-Adresse in Klammern, z. B. `Eva Muster (eva@example.ch)`; mehrere Personen sind mit `;`, `/`, `,` oder Zeilenumbruch getrennt.
- Der Abgleich ist ein Werkzeug für die Geschäftsstelle (Kommandozeile), kein Bildschirm der Anwendung. Er schreibt mit den gleichen Modellen und Prüfungen wie die Personenverwaltung ([Natürliche Personen verwalten](Natürliche_Personen_verwalten.md), [Teammitglieder verwalten](Teammitglieder_verwalten.md)).
- Verwandte Stories: [Adressen verwalten](Adressen_verwalten.md), [Eltern und Kinder verknüpfen](Eltern_und_Kinder_verknüpfen.md)

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Spielerin wird gefunden
    - **Gegeben** eine Zeile des Exports
    - **Wenn** der Abgleich läuft
    - **Dann** wird die Spielerin zuerst über die Lizenznummer, sonst über Nachname und Vorname gefunden (Gross-/Kleinschreibung, Akzente und Reihenfolge egal); bei mehreren Treffern entscheidet das Geburtsdatum, sonst wird die Zeile mit einer Fehlermeldung übersprungen

- [x] **Szenario 2:** Jede Änderung einzeln bestätigen
    - **Gegeben** eine gefundene Spielerin mit abweichender Adresse, E-Mail-Adresse, Geburtsdatum oder Lizenznummer
    - **Wenn** der Abgleich die Zeile bearbeitet
    - **Dann** zeigt er jede Änderung einzeln als «alt → neu» (die Adresse mit PLZ, Ort und Land als eine Änderung, jede/r Erziehungsberechtigte als eigene Änderung) und fragt nach jeder: «ja / nein / alle weiteren / Rest dieser Person überspringen / abbrechen»
    - **Und** gespeichert werden nur die bestätigten Änderungen, abgelehnte bleiben unverändert in der Datenbank

- [x] **Szenario 3:** Fehlende Spielerin anlegen
    - **Gegeben** eine Spielerin, die in der Datenbank nicht existiert
    - **Wenn** ich den Vorschlag bestätige
    - **Dann** wird sie als Teammitglied mit den Angaben des Exports angelegt (Gruppen- und Teamzuordnung bleiben Sache der Geschäftsstelle)

- [x] **Szenario 4:** Erziehungsberechtigte abgleichen
    - **Gegeben** eine minderjährige Spielerin mit Erziehungsberechtigten im Export
    - **Wenn** der Abgleich läuft
    - **Dann** werden bestehende Verknüpfungen erkannt (Name, Reihenfolge egal), eine abweichende E-Mail-Adresse wird zur Korrektur vorgeschlagen, eine bereits erfasste, aber nicht verknüpfte Person wird verknüpft, eine unbekannte Person wird neu angelegt und verknüpft (Geschwister teilen sich dieselbe Person)
    - **Und** Erziehungsberechtigte, die nur in der Datenbank stehen, werden als Hinweis angezeigt, aber nie entfernt

- [x] **Szenario 5:** Leere Werte überschreiben nichts
    - **Gegeben** ein Feld ist im Export leer oder die Adresse unvollständig
    - **Wenn** der Abgleich läuft
    - **Dann** bleibt der Wert in der Datenbank; bei unvollständiger Adresse erscheint eine Warnung

- [x] **Szenario 6:** Lizenz nur ergänzen
    - **Gegeben** die Lizenz ist in der Datenbank leer
    - **Wenn** der Export eine bekannte Lizenz enthält
    - **Dann** wird sie vorgeschlagen; ist schon eine andere erfasst, bleibt sie und der Unterschied wird als Hinweis angezeigt (Lizenzantrag und Verlauf bleiben unberührt)

- [x] **Szenario 7:** Ungültige oder doppelte Angaben
    - **Gegeben** ein Wert verletzt eine Regel (z. B. PLZ-Format) oder die Lizenznr. gehört einer anderen Person
    - **Wenn** der Abgleich die Zeile bearbeitet
    - **Dann** wird bei einer Regelverletzung nichts gespeichert und der Fehler angezeigt; eine belegte Lizenznr. wird mit Warnung nicht übernommen

- [x] **Szenario 8:** Probelauf
    - **Gegeben** die Option `--dry-run`
    - **Wenn** der Abgleich läuft
    - **Dann** werden alle Vorschläge angezeigt, es wird nichts gefragt und nichts gespeichert

- [x] **Szenario 9:** Wiederholbar
    - **Gegeben** der Abgleich wurde vollständig übernommen
    - **Wenn** er mit derselben Datei nochmals läuft
    - **Dann** gibt es keine Abweichungen mehr

## 🗂️ Datenanforderungen / Attribute

| Export-Spalte         | Attribut in Clubhüsli               | Regel beim Abgleich                                         |
|-----------------------|-------------------------------------|-------------------------------------------------------------|
| Lizenznr.             | Lizenznummer (Teammitglied)         | Treffer-Schlüssel; eine Nummer, die schon eine andere Person hat, wird nicht übernommen |
| Nachname, Vorname     | Name                                | Treffer-Schlüssel (ohne Lizenznr.)                          |
| Geburtsdatum          | Geburtsdatum                        | `dd.mm.yyyy`; bestimmt, ob Erziehungsberechtigte gelten (< 18 J.) |
| Lizenz                | Lizenz (Teammitglied)               | nur ergänzen, wenn in der Datenbank leer                    |
| E-Mail                | E-Mail                              | Vergleich ohne Gross-/Kleinschreibung                       |
| Strasse, Adresszusatz | Adresse (Zusatz als zweite Zeile)   | nur zusammen mit PLZ und Ort                                |
| PLZ, Ort, Land        | PLZ, Ort, Land (ISO-Code)           | Land nur mit Adresse; unbekanntes Land wird gemeldet        |
| Erziehungsberechtigte | Erziehungsberechtigte (Verknüpfung) | `Name (E-Mail)`; Name = Vorname(n) + Nachname               |
| Anrede, Stammdatenvalidierung | –                           | werden ignoriert                                            |

## 🛠️ Technische Hinweise

- Aufruf: `php bin/sync_swiss_unihockey.php <export.csv> [--dry-run] [--yes] [--verbose]`. Die Datei darf UTF-8 oder Windows-1252 sein, mit oder ohne BOM; sie verlässt den Rechner nicht.
- Jede Zeile wird in einer eigenen Transaktion gespeichert (Spielerin und Erziehungsberechtigte zusammen).
- Annahme: Der Name der Erziehungsberechtigten steht als «Vorname Nachname»; das letzte Wort gilt als Nachname. Beim Vergleich mit bestehenden Personen ist die Reihenfolge egal. Beim Anlegen zeigt der Vorschlag den Namen vor der Bestätigung.
- Das Skript schreibt direkt über die DAOs und erzeugt keinen Eintrag im Audit-Log.

## 🚫 Nicht im Umfang (Out of Scope)

- Löschen oder Deaktivieren von Personen, die im Export fehlen; Entfernen von Verknüpfungen.
- Gruppen-/Teamzuordnung der neu angelegten Spielerinnen und Einladungslinks.
- Abgleich von Coaches und Funktionären.
- Ein Bildschirm in der Anwendung für den Abgleich.

## ❓ Offene Fragen

- [x] Welche Werte kann die Spalte «Lizenz» haben? → Die Erkennung von «neu», «transfer», «doppel» und «keine» genügt (Entscheid 23.12.2026). Andere Texte werden mit einer Warnung gemeldet und nicht übernommen.

## 📏 Schätzung & Priorität

| Feld         | Wert                         |
|--------------|------------------------------|
| Story Points | 5                            |
| Priorität    | Mittel                       |
| Sprint       |                              |

## ☑️ Definition of Ready

- [x] Story ist verständlich und vom Team besprochen
- [x] Akzeptanzkriterien sind definiert und testbar
- [x] Abhängigkeiten sind geklärt
- [x] Story ist geschätzt
- [x] Story passt in einen Sprint

## 🏁 Definition of Done

- [x] Code implementiert
- [x] Code reviewed
- [x] Alle Akzeptanzkriterien erfüllt
- [x] Unit- und Integrationstests geschrieben und grün
- [x] Dokumentation aktualisiert
- [x] Vom Product Owner abgenommen
