# Sprint 2
## Dauer
08.12.2026 - 20.12.2026

## User Stories
* [Benutzer_authentifizieren](../userstories/2_doing/Benutzer_authentifizieren.md)
  * Anmeldung mit Microsoft (OAuth 2.0 / Entra ID)
  * Anmeldung mit E-Mail-Adresse, bei gemeinsamer Adresse mit Name, und Passwort (mehrstufig)
* [Benutzerrollen_zuweisen](../userstories/2_doing/Benutzerrollen_zuweisen.md)
  * Rollen Admin und Geschäftsstelle; eine Person kann mehrere Rollen haben; nur Admins sehen und ändern Rollen
* [Eigenes_Profil_bearbeiten](../userstories/2_doing/Eigenes_Profil_bearbeiten.md)
  * E-Mail-Adresse ändern, Passwort ändern, Passkey anlegen (jede angemeldete Person, nur das eigene Profil)

## Entscheide
* **Jede natürliche Person ist ein potenzieller Benutzer.** Es gibt keine Tabelle `app_user`; das Konto besteht aus den Spalten `password_hash`, `active` und `external_id` der Tabelle `person` und den Rollen in `person_role`. Eine Person ohne Rolle hat kein Konto.
* **Die E-Mail-Adresse ist nicht eindeutig** (Familien). Die Anmeldung ist mehrstufig: Microsoft oder E-Mail-Adresse, bei gemeinsamer Adresse zusätzlich der Name, dann das Passwort. E-Mail-Adresse und Name dürfen bei zwei Konten nicht gleichzeitig übereinstimmen.
* **Microsoft** ordnet über die `oid` zu, vor dem ersten Login über die E-Mail-Adresse (nur wenn genau ein Konto sie hat).
* **Für ein Kind handeln** ist keine Rolle, sondern eine Prüfung auf Basis der Erziehungsberechtigung (pro Funktion; z. B. Zusage zum Training: die Person selbst oder ein Elternteil, Helfereinsatz: nur in eigenem Namen).
* Die Sitzung ist vorerst eine PHP-Session; JWT mit Refresh-Token folgt später.

## Datenmodell
Siehe [sprint2_Modell.md](sprint2_Modell.md) (Änderungen gegenüber [Sprint 1](sprint1_Modell.md)).

## Übernommen aus Sprint 1
Offene Szenarien, die von den Benutzerrollen abhängen (siehe Umsetzungsstand in [sprint1.md](sprint1.md)): die Rollen Coach und Spielerin für Gruppe erfassen (5), Person einer Gruppe zuordnen (12), Gruppenzuordnung löschen (7) und Teammitglieder anzeigen (5).

## Abhängigkeit
Ein Passkey nützt nur, wenn man sich damit anmelden kann: Mit «Eigenes Profil bearbeiten» (Passkey anlegen) ist auch die **Anmeldung mit Passkey** (Szenario 3 von Benutzer_authentifizieren) Teil des Sprints; beides ist umgesetzt.

## Zurückgestellt (späterer Sprint)
* Passkey_und_Passwort_verwalten: Einladung, «Zugang vergessen», Benachrichtigungen (das Passwort ändern und den Passkey anlegen übernimmt «Eigenes Profil bearbeiten»)
* Sperre nach Fehlversuchen, Refresh-Token

## Offene Punkte
* Rollen Coach, Spielerin und Eltern/Helfer (mit Team- bzw. Spielerinnenbezug) sowie Helferkoordinatorin (ohne Bezug, siehe Epic [Helfereinsätze verwalten](../userstories/1_open/Helfereinsaetze_verwalten.md))
* Prüfung «darf Person A für Person B handeln?»
