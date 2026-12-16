# Sprint 2
## Dauer
08.12.2026 - 20.12.2026

## User Stories
* [Benutzer_authentifizieren](../userstories/2_doing/Benutzer_authentifizieren.md)
  * Anmeldung mit Microsoft (OAuth 2.0 / Entra ID)
  * Anmeldung mit E-Mail-Adresse, bei gemeinsamer Adresse mit Name, und Passwort (mehrstufig)
  * **Neu:** Auch eine unbekannte E-Mail-Adresse führt zur Frage nach dem Namen, und ein Konto ohne Rolle kann sich anmelden (Basiszugang)
* [Benutzerrollen_zuweisen](../userstories/2_doing/Benutzerrollen_zuweisen.md)
  * Rollen Admin und Geschäftsstelle; eine Person kann mehrere Rollen haben; nur Admins sehen und ändern Rollen
  * **Neu:** Das Entziehen der letzten Rolle löscht das Konto nicht mehr (Basiszugang bleibt)
  * **Neu: Rolle Coach** (Trainer) — Voraussetzung dafür, dass Trainer Personen erfassen und einladen können
* [Eigenes_Profil_bearbeiten](../userstories/2_doing/Eigenes_Profil_bearbeiten.md)
  * E-Mail-Adresse ändern, Passwort ändern, Passkeys anlegen — mehrere pro Konto, z. B. je einer für Smartphone, Laptop und Desktop (jede angemeldete Person, nur das eigene Profil)
  * **Neu:** Eigene Personalien (Name, Adresse, Telefon) selbst bearbeiten; Gruppenzuordnungen nur lesend
* [Konto_per_Einladung_aktivieren](../userstories/2_doing/Konto_per_Einladung_aktivieren.md) *(neu, umgesetzt)*
  * Beim Erfassen einer Person entsteht automatisch ein Einladungslink; die Person legt darüber ihr Passwort an
  * Der Link ist 48 Stunden gültig und einmalig verwendbar; danach wird ein neuer Link erzeugt
  * Admin, Geschäftsstelle und **Trainer** erfassen Personen und sehen den Einladungslink

## Entscheide
* **Jede natürliche Person ist ein potenzieller Benutzer.** Es gibt keine Tabelle `app_user`; das Konto besteht aus den Spalten `password_hash`, `active` und `external_id` der Tabelle `person` und den Rollen in `person_role`.
* **Ein Konto kann mehrere Passkeys haben** (Tabelle `passkey`, eine Zeile pro Gerät mit Bezeichnung) — bereits umgesetzt.
* **Das Konto entsteht mit dem Passwort** (über den Einladungslink) oder der Microsoft-Verknüpfung, nicht erst mit einer Rolle. **Ein Konto ohne Rolle kann sich anmelden** und hat einen Basiszugang: Es bearbeitet die **eigenen Personalien** (Name, Adresse, Telefon, E-Mail) und **sieht** seine Gruppenzuordnungen, kann sie aber **nicht ändern**. Alles Weitere steuern die Rollen.
* **Die E-Mail-Adresse ist nicht eindeutig** (Familien). Die Anmeldung ist mehrstufig: Microsoft oder E-Mail-Adresse, bei gemeinsamer Adresse zusätzlich der Name, dann das Passwort. E-Mail-Adresse und Name dürfen bei zwei Konten nicht gleichzeitig übereinstimmen.
* **Microsoft** ordnet über die `oid` zu, vor dem ersten Login über die E-Mail-Adresse (nur wenn genau ein Konto sie hat).
* **Für ein Kind handeln** ist keine Rolle, sondern eine Prüfung auf Basis der Erziehungsberechtigung (pro Funktion; z. B. Zusage zum Training: die Person selbst oder ein Elternteil, Helfereinsatz: nur in eigenem Namen).
* Die Sitzung ist vorerst eine PHP-Session; JWT mit Refresh-Token folgt später.
* **Das Passwort wird nicht mehr für die Person gesetzt, sondern von ihr selbst angelegt.** Beim Erfassen einer neuen Person entsteht automatisch ein Einladungslink mit **48 Stunden** Gültigkeit; danach muss ein neuer Link erzeugt werden. Das Setzen des Passworts durch einen Admin (Tab «Rollen») bleibt als Support-Fall bestehen.
* **Es gibt die Rolle Coach.** Das Enum `person_role.role` wird um `coach` erweitert. Der Team-Bezug ergibt sich aus den Teamzuordnungen der Person (`membership.role = 'COACH'` in der aktuellen Saison) — `person_role` braucht dafür kein zusätzliches Feld. Coach-Rechte gelten nur für die eigenen Teams.
* **Trainer dürfen Personen anlegen** und sehen den Einladungslink der erfassten Person. Bisher erfassen nur Admin und Geschäftsstelle Personen.
* **Bei doppelten E-Mail-Adressen bleibt es bei der Eingabe des Namens** (keine Auswahlliste der Profile, die würde zeigen, welche Personen sich eine Adresse teilen; siehe Benutzer_authentifizieren, Szenario 4a). **Neu führt auch eine unbekannte E-Mail-Adresse zur Frage nach dem Namen** (Szenario 5a), damit das Erraten von Adressen nichts verrät. Die Einladung ändert daran nichts: Der Link gehört zu genau einer Person.

## Datenmodell
Siehe [sprint2_Modell.md](sprint2_Modell.md) (Änderungen gegenüber [Sprint 1](sprint1_Modell.md)).

## Übernommen aus Sprint 1
Offene Szenarien, die von den Benutzerrollen abhängen (siehe Umsetzungsstand in [sprint1.md](sprint1.md)): die Rollen Coach und Spielerin für Gruppe erfassen (5), Person einer Gruppe zuordnen (12), Gruppenzuordnung löschen (7) und Teammitglieder anzeigen (5).

## Abhängigkeit
Ein Passkey nützt nur, wenn man sich damit anmelden kann: Mit «Eigenes Profil bearbeiten» (Passkey anlegen) ist auch die **Anmeldung mit Passkey** (Szenario 3 von Benutzer_authentifizieren) Teil des Sprints; beides ist umgesetzt.

Die Einladung durch **Trainer** (Szenario 7 von Konto_per_Einladung_aktivieren) braucht die Rolle **Coach**: Sie gehört deshalb zusammen mit der Einladung in diesen Sprint (Szenario 3 von Benutzerrollen_zuweisen). Die Rolle Coach setzt mindestens eine Teamzuordnung als Coach voraus (siehe Mitglied einem Team zuordnen).

## Zurückgestellt (späterer Sprint)
* Passkey_und_Passwort_verwalten: «Zugang vergessen», Benachrichtigungen (das Passwort ändern und den Passkey anlegen übernimmt «Eigenes Profil bearbeiten», die Einladung «Konto per Einladung aktivieren»)
* Versand der Einladung per E-Mail (bis dahin wird der Link angezeigt und weitergegeben)
* Sperre nach Fehlversuchen, Refresh-Token

## Umsetzungsstand
Umgesetzt und getestet (Behat `tests/behat/features`, PHPUnit `tests/unit`): Basiszugang ohne Rolle (`HAS_ACCOUNT` prüft Passwort, Microsoft-Verknüpfung oder Rolle; das Entziehen der letzten Rolle lässt Konto und Passwort bestehen), Rolle Coach mit Prüfung der Teamzuordnung, Einladungslink (Tabelle `account_token`, 48 Stunden, einmalig), Erfassen von Personen durch Trainer, eigene Personalien und Gruppenzuordnungen im Profil, Namensfrage auch bei unbekannter E-Mail-Adresse.
Browser-Szenarien: `tests/behat/ui/einladung.feature`, `basiszugang.feature`, `login.feature`. Bestehende Datenbanken: `database/migrate_invitation.sql` (Rolle `coach`, Tabelle `account_token`).
**Noch offen:** Rate-Limiting pro IP auf das Einlösen des Einladungslinks; die Übernahmen aus Sprint 1 (Rollen Coach und Spielerin für Gruppen erfassen, Zuordnungen verwalten) hängen an den Gruppen-Stories.

## Offene Punkte
* Welche Felder gehören zu den «eigenen Personalien» (Geburtsdatum, AHV-/J+S-Nummer, Personennummer, Notiz sind heute nur für Admin und Geschäftsstelle)
* Rest-Risiko der Namensfrage: Eine **eindeutige, bekannte** Adresse geht weiterhin direkt zum Passwort — das Fehlen der Namensfrage verrät damit, dass die Adresse genau einem Konto gehört. Soll der Name künftig immer verlangt werden?
* Umfang der Trainer-Berechtigung beim Erfassen von Personen (alle Personen oder nur Teammitglieder der eigenen Teams)
* Rollen Spielerin und Eltern/Helfer (mit Spielerinnenbezug) sowie Helferkoordinatorin (ohne Bezug, siehe Epic [Helfereinsätze verwalten](../userstories/2_doing/Helfereinsaetze_verwalten.md)); die Rolle **Coach** kommt mit diesem Sprint
* Welche Daten ein Coach über das Erfassen von Personen hinaus sehen und ändern darf (nur eigene Teams)
* Prüfung «darf Person A für Person B handeln?»
