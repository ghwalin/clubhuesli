---
name: Gruppen-Mails versenden
about: Eine E-Mail an die aktuellen Mitglieder einer Gruppe versenden
title: "[Story] Gruppen_Mails_versenden"
labels: ["user-story"]
assignees: []
---

> **Status:** Umgesetzt (23.12.2026): Seite «Gruppen-Mails» (`#/group-mails`), `GroupMailController`, `GroupMailService`, Tests in `tests/behat/features/gruppen_mails.feature`, `tests/behat/ui/gruppen_mails.feature` und `tests/unit/MimeMessageTest.php`. Code-Review und Abnahme offen. Aus dem Epic [Stammdaten verwalten](Stammdaten_verwalten.md) herausgelöst.

## 📖 User Story

**Als** Administrator, Geschäftsstelle, Helferkoordinatorin oder Coach
**möchte ich** eine E-Mail an alle Mitglieder einer Gruppe versenden,
**damit** ich sie erreiche, ohne die Adressen selbst zusammenzusuchen.

## 🧭 Kontext & Hintergrund

- `../../Clubadmin.md` nennt «E-Mail an Gruppen versenden» als Funktion.
- Die Empfängerregel gibt es schon: `MembershipReader::currentMemberIds()` (aktuelle Saison, inkl. Untergruppen, ohne Ausgetretene).
- Die **Kontakt-E-Mail** im Profil ist für diese Mails erfasst ([Eigenes Profil bearbeiten](Eigenes_Profil_bearbeiten.md), Szenario 20).
- Der Versand über die Warteschlange (`mail_queue`, `bin/send_mails.php`) wird von der Ausschreibung der Helfereinsätze bereits verwendet. Für Formatierung und Anhänge wurden Warteschlange und Transport erweitert (Migration `database/migrations/2026-12-23_group_mail.sql`).

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Nur aktuelle Mitglieder
    - **Gegeben** eine Gruppe mit aktuellen, ehemaligen und ausgetretenen Mitgliedern
    - **Wenn** ich eine E-Mail an die Gruppe versende
    - **Dann** erhalten sie nur die Personen, die in der aktuellen Saison Mitglied der Gruppe (inkl. Untergruppen) und nicht ausgetreten sind

- [x] **Szenario 2:** Kontakt-E-Mail
    - **Gegeben** eine Person hat eine Kontakt-E-Mail erfasst
    - **Wenn** ich eine E-Mail an ihre Gruppe versende
    - **Dann** geht die Mail an die Kontakt-E-Mail, sonst an die normale E-Mail-Adresse

- [x] **Szenario 3:** Berechtigungen
    - **Gegeben** ich bin Coach
    - **Wenn** ich eine E-Mail an eine Gruppe versende, die ich in der aktuellen Saison nicht coache
    - **Dann** wird das mit 403 abgelehnt; Admin, Geschäftsstelle und Helferkoordinatorin dürfen an jede Gruppe senden, andere Personen an keine

- [x] **Szenario 4:** Erziehungsberechtigte
    - **Gegeben** ein Mitglied der Gruppe ist minderjährig und hat Erziehungsberechtigte
    - **Wenn** ich eine E-Mail an die Gruppe versende
    - **Dann** erhalten das Mitglied und die Erziehungsberechtigten die Mail; bei volljährigen Mitgliedern nur das Mitglied
    - **Und** jede Adresse erhält die Mail nur einmal (z. B. Geschwister in derselben Gruppe)

- [x] **Szenario 5:** Formatierung und Anhänge
    - **Gegeben** ich schreibe eine Mail an eine Gruppe
    - **Wenn** ich Text fett setze, eine Liste und einen Link einfüge und Dateien anhänge
    - **Dann** kommt die Mail formatiert und mit den Anhängen an, mit einer reinen Textfassung für Programme ohne HTML
    - **Und** anderes HTML wird entfernt; Anhänge von zusammen mehr als 5 MB werden abgelehnt

- [x] **Szenario 6:** Absender und Antwort
    - **Gegeben** ich bin «Anna Muster»
    - **Wenn** ich eine Gruppen-Mail versende
    - **Dann** ist der Absender `mail_from` mit dem Anzeigenamen «Anna Muster (Clubhüsli)»
    - **Und** eine Antwort geht an meine Kontakt-E-Mail, sonst an meine normale E-Mail-Adresse

- [x] **Szenario 7:** Vorschau der Empfänger
    - **Gegeben** ich habe eine Gruppe gewählt
    - **Wenn** ich die Vorschau öffne
    - **Dann** sehe ich alle Empfänger und alle Mitglieder, die keine E-Mail-Adresse haben
    - **Und** ohne Empfänger kann ich nicht versenden

- [x] **Szenario 8:** Protokoll
    - **Gegeben** eine Gruppen-Mail wurde versendet
    - **Wenn** ich das Protokoll öffne
    - **Dann** sehe ich Datum, absendende Person, Gruppe, Betreff, Text und Zustellstatus
    - **Und** Admin und Geschäftsstelle sehen alle Einträge, alle anderen nur ihre eigenen

- [x] **Szenario 9:** Mehrere Gruppen auswählen (31.12.2026)
    - **Gegeben** ich schreibe eine Gruppen-Mail
    - **Wenn** ich die Empfänger wähle
    - **Dann** sehe ich die Gruppen als Baum mit Checkboxen, wie bei der Dateiauswahl eines Commits in PhpStorm
    - **Und** das Anhaken einer Obergruppe hakt alle Untergruppen an
    - **Und** sind nur einzelne Untergruppen angehakt, zeigt die Obergruppe «-»; sind alle angehakt, ist auch die Obergruppe angehakt
    - **Und** wer in mehreren gewählten Gruppen ist, erhält die Mail nur einmal
    - **Und** der Versand läuft über die Warteschlange (`mail_queue`, Cron-Job `bin/send_mails.php`)

- [x] **Szenario 10:** Versendete Mails löschen (31.12.2026)
    - **Gegeben** eine Mail wurde vor mehr als 30 Tagen versendet (`mail_retention_days`)
    - **Wenn** `bin/notify.php` läuft
    - **Dann** wird sie aus der Warteschlange gelöscht; die Zahl der gesendeten Mails im Protokoll bleibt
    - **Und** fehlgeschlagene Mails werden ebenso nach 90 Tagen gelöscht (`mail_failed_retention_days`)

- [x] **Szenario 11:** Mitglieder mit Enddatum (01.01.2027)
    - **Gegeben** eine Gruppe hat Mitglieder mit Enddatum in der Vergangenheit und in der Zukunft
    - **Wenn** ich die Gruppe wähle
    - **Dann** sind nur Mitglieder ohne Enddatum oder mit Enddatum ab heute Empfänger
    - **Und** mit der Option «Auch Mitglieder mit Enddatum in der Vergangenheit anschreiben» auch die anderen der aktuellen Saison
    - **Und** bei den Empfängern steht ein allfälliges Enddatum

- [x] **Szenario 12:** Einzelne Empfänger abwählen (01.01.2027)
    - **Gegeben** ich sehe die Vorschau der Empfänger
    - **Wenn** ich bei einem Empfänger die Checkbox abwähle und die Mail versende
    - **Dann** erhält diese Adresse die Mail nicht
    - **Und** ohne ausgewählten Empfänger kann ich nicht versenden

## ❓ Offene Fragen

- [x] Wer darf an welche Gruppen senden? → Admin, Geschäftsstelle und Helferkoordinatorin an jede Gruppe, Coaches nur an die Teams, die sie in der aktuellen Saison coachen (Entscheid 23.12.2026).
- [x] Erhalten die Erziehungsberechtigten minderjähriger Mitglieder die Mail auch? → Ja, immer, zusätzlich zum Mitglied. Volljährige Mitglieder erhalten die Mail allein (Entscheid 23.12.2026).
- [x] Was kann die Mail enthalten? → Formatierten Text (fett, Listen, Links) und Anhänge (Entscheid 23.12.2026). Annahme: Anhänge zusammen höchstens 5 MB.
- [x] Welche Absender- und Antwortadresse hat die Mail? → Absender ist `mail_from`, angezeigt mit dem Namen der sendenden Person. Antworten gehen an diese Person (Kontakt-E-Mail, sonst normale Adresse) (Entscheid 23.12.2026).
- [x] Gibt es eine Vorschau der Empfänger und ein Protokoll? → Vorschau mit allen Empfängern und den Mitgliedern ohne Adresse; Protokoll mit Zustellstatus. Admin und Geschäftsstelle sehen alle Einträge, alle anderen nur ihre eigenen (Entscheid 23.12.2026).
