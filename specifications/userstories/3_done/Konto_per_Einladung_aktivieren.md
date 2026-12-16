---
name: Konto per Einladung aktivieren
about: Beim Erfassen einer Person wird ein Einladungslink erzeugt, über den sie ihr Passwort anlegt
title: "[Story] Konto_per_Einladung_aktivieren"
labels: ["user-story", "needs-refinement"]
assignees: []
---

> **Status (Sprint 3):** Neu umgesetzt: Szenario 7 (Coach erfasst Personen nur mit Zuordnung zu einem eigenen Team und sieht nur Name, Kontaktangaben, Geburtsdatum und Teamzuordnung der Personen seiner Teams; `tests/behat/features/einladung.feature`), Szenario 15 (Einladungsstatus «Eingeladen (offen)», «Abgelaufen», «Aktiviert» als Spalte mit Filter für Admin und Geschäftsstelle, `GET /persons?invitation=open|expired|active|none`) und Szenario 13 (Passkey-Angebot nach dem Passwort; im Browser umgesetzt, nicht automatisch geprüft). Szenario 14 (Einladung per E-Mail senden) ist umgesetzt: `POST /persons/{id}/invitation/send`, Schaltfläche «Einladung per E-Mail senden» neben dem Link; getestet in `einladung.feature` und `ui/einladung.feature`. Passwortregel (mindestens 12 Zeichen, Prüfung gegen häufige Passwörter) gilt auch für den Einladungslink und das Setzen im Rollen-Tab.
>
> **Status (Sprint 2):** Umgesetzt: alle Szenarien 1 bis 12 (API und Frontend), getestet in `tests/behat/features/einladung.feature`, `tests/unit/InvitationServiceTest.php` und `tests/unit/InvitationApiTest.php`. Browser-Szenarien: `tests/behat/ui/einladung.feature`. **Offen:** Rate-Limiting pro IP auf das Einlösen. Datenbank: `database/migrate_invitation.sql` (Tabelle `account_token`, Rolle `coach`). Die Szenarien 1 und 2 von [Story] Passkey_und_Passwort_verwalten (Einladung) werden hier umgesetzt und verfeinert; «Zugang vergessen» (Szenario 8) und Benachrichtigungen (Szenario 9) bleiben dort und sind weiterhin zurückgestellt.
>
> **Abhängigkeit:** Szenario 7 (Trainer erfasst Personen) braucht die Rolle **Coach**. Sie ist dafür in Sprint 2 vorgesehen (siehe [Story] [Benutzerrollen_zuweisen](../2_doing/Benutzerrollen_zuweisen.md), Szenarien 3 und 3a) und gehört damit in denselben Sprint.

## 📖 User Story

**Als** Person, die neu im Club erfasst wird,
**möchte ich** über einen Einladungslink selbst mein Passwort anlegen,
**damit** ich mich anmelden kann, ohne dass jemand anderes mein Passwort kennt oder setzen muss.

**Als** Trainer, Geschäftsstelle oder Admin
**möchte ich** beim Erfassen einer Person direkt einen Einladungslink erhalten und bei Bedarf einen neuen erzeugen können,
**damit** ich die Person ohne Umweg über ein gesetztes Passwort zur Anmeldung einladen kann.

## 🧭 Kontext & Hintergrund

Heute setzt ein Admin das Passwort einer Person im Tab «Rollen» (siehe [Story] Benutzerrollen_zuweisen, Szenario 12). Das ist unpraktisch (das Passwort muss weitergegeben werden) und unsicher (eine weitere Person kennt es). Stattdessen entsteht **beim Erfassen einer neuen natürlichen Person automatisch ein Einladungslink**. Über diesen Link legt die Person ihr Passwort selbst an.

Regeln dieser Story:

- **Der Link ist 48 Stunden gültig** und nur **einmal** verwendbar. Danach muss ein neuer Link erzeugt werden; der alte funktioniert nicht mehr.
- **Wer die Person erfasst, sieht den Link** — Admin, Geschäftsstelle und Trainer (Coach). Der Link wird im Klartext nur unmittelbar nach dem Erzeugen angezeigt (gespeichert wird nur der Hash) und kann weitergegeben werden (vorgelesen, kopiert, später per E-Mail). Der E-Mail-Versand ist noch nicht umgesetzt (siehe [Story] Eigenes_Profil_bearbeiten, Szenario 16); bis dahin ist die Anzeige der einzige Weg.
- **Trainer dürfen Personen anlegen.** Das ist neu: Bisher erfassen nur Admin und Geschäftsstelle Personen (siehe [Story] Natürliche_Personen_verwalten, Szenario 1). Der Trainer sieht den Einladungslink der Person, die er erfasst hat, und kann für sie einen neuen Link erzeugen. Dafür gibt es neu die Rolle **Coach** (siehe [Story] Benutzerrollen_zuweisen, Szenario 3); ihre Teams ergeben sich aus den Teamzuordnungen als Coach.
- **Doppelte E-Mail-Adressen ändern an der Einladung nichts:** Der Link gehört zu genau **einer** Person, auch wenn mehrere Personen dieselbe Adresse haben. Bei der Anmeldung bleibt es dabei, dass die Person bei einer gemeinsamen Adresse ihr **Profil bestimmt** (siehe [Story] Benutzer_authentifizieren, Szenario 4a).
- Ein **Passkey** ist über die Einladung nicht nötig: Die Person legt ein Passwort an und kann danach im Profil Passkeys hinzufügen — **mehrere pro Konto**, z. B. je einen für Smartphone, Laptop und Desktop (siehe [Story] Eigenes_Profil_bearbeiten, Szenario 9).
- **Das Konto entsteht mit dem Passwort, nicht mit einer Rolle:** Nach der Aktivierung kann sich die Person anmelden, auch wenn ihr niemand eine Rolle zugewiesen hat. Sie hat dann den **Basiszugang** (Szenario 12).
- Für Personen mit **Chilis-Konto** (Microsoft) ist die Einladung nicht nötig; sie melden sich über Microsoft an. Der Link wird trotzdem erzeugt, weil beim Erfassen nicht sicher ist, ob die Person je ein Chilis-Konto hat.

- Epic: Benutzerverwaltung & Berechtigungen
- Verwandte Stories:
  - [Story] [Natürliche_Personen_verwalten](../3_done/Natürliche_Personen_verwalten.md) (die Einladung entsteht beim Erfassen)
  - [Story] [Benutzer_authentifizieren](../2_doing/Benutzer_authentifizieren.md) (Anmeldung nach der Aktivierung)
  - [Story] [Benutzerrollen_zuweisen](../2_doing/Benutzerrollen_zuweisen.md) (Rollen, Konto sperren, Passwort durch Admin)
  - [Story] [Eigenes_Profil_bearbeiten](../3_done/Eigenes_Profil_bearbeiten.md) (Passwort später ändern, Passkey anlegen)
  - [Story] [Passkey_und_Passwort_verwalten](../3_done/Passkey_und_Passwort_verwalten.md) (Zugang vergessen, Benachrichtigungen)

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Einladungslink beim Erfassen einer Person
    - **Gegeben** ich bin als Admin, Geschäftsstelle oder Trainer angemeldet,
    - **Wenn** ich eine neue natürliche Person erfasse und speichere,
    - **Dann** wird automatisch ein Einladungslink erzeugt, der **48 Stunden** gültig ist, und mir nach dem Speichern angezeigt, zusammen mit dem Ablaufzeitpunkt und einer Schaltfläche «Link kopieren».

- [x] **Szenario 2:** Passwort über den Link anlegen
    - **Gegeben** ich habe einen gültigen Einladungslink erhalten,
    - **Wenn** ich ihn öffne, ein Passwort (mindestens 12 Zeichen) eingebe, es wiederhole und bestätige,
    - **Dann** ist mein Passwort gespeichert (gehasht), mein Konto ist aktiv, ich bin angemeldet und sehe mein Profil. Der Link ist damit verbraucht.

- [x] **Szenario 3:** Schwaches oder abweichendes Passwort
    - **Gegeben** ich lege über den Einladungslink mein Passwort an,
    - **Wenn** es weniger als 12 Zeichen hat, auf der Liste häufiger Passwörter steht oder von der Wiederholung abweicht,
    - **Dann** wird es abgelehnt, der Grund wird erklärt («Passwort: mindestens 12 Zeichen», «Die Passwörter stimmen nicht überein») und der Link bleibt gültig.

- [x] **Szenario 4:** Link abgelaufen
    - **Gegeben** mein Einladungslink ist älter als 48 Stunden,
    - **Wenn** ich ihn öffne,
    - **Dann** wird die Aktivierung abgelehnt und ich sehe den Hinweis «Dieser Einladungslink ist abgelaufen. Bitte fordern Sie einen neuen Link an.» Ein Passwort kann ich damit nicht setzen.

- [x] **Szenario 5:** Link bereits verwendet
    - **Gegeben** ich habe über meinen Einladungslink bereits ein Passwort angelegt,
    - **Wenn** ich denselben Link erneut öffne,
    - **Dann** wird die Aktivierung abgelehnt und ich werde zur Anmeldeseite geleitet (mein Passwort ändere ich künftig im Profil).

- [x] **Szenario 6:** Neuen Einladungslink erzeugen
    - **Gegeben** der Link einer Person ist abgelaufen oder bereits verwendet, oder ich habe ihn nicht mehr,
    - **Wenn** ich die Person öffne und «Neuen Einladungslink erzeugen» wähle,
    - **Dann** wird ein neuer Link mit 48 Stunden Gültigkeit erzeugt und angezeigt; **alle früheren Links der Person werden ungültig**.

- [x] **Szenario 7:** Trainer erfasst eine Person *(Rolle Coach, neu in Sprint 2)*
    - **Gegeben** ich bin als Trainer (Coach) angemeldet,
    - **Wenn** ich eine neue Person erfasse und sie einem meiner Teams zuordne,
    - **Dann** wird sie gespeichert und ich sehe ihren Einladungslink; ich kann für sie auch einen neuen Link erzeugen. Ohne Zuordnung zu einem meiner Teams wird nicht gespeichert. Weitere Personendaten darf ich nur im Rahmen meiner Rolle sehen und ändern: Name, Kontaktangaben, Geburtsdatum und Teamzuordnung der Personen meiner Teams, nicht Personennummer, AHV- und J+S-Nummer, Notiz, Einwilligung Foto und Rollen.

- [x] **Szenario 8:** Link nur für Berechtigte
    - **Gegeben** ich bin nicht angemeldet oder habe keine passende Rolle,
    - **Wenn** ich einen Einladungslink erzeugen oder anzeigen will,
    - **Dann** erhalte ich keinen Zugriff (`401 Unauthorized` ohne Anmeldung, sonst `403 Forbidden`). Der Link selbst wird nie in einer Liste oder einem Export angezeigt und nach dem Verlassen der Seite nicht erneut im Klartext ausgegeben.

- [x] **Szenario 9:** Person ohne E-Mail-Adresse
    - **Gegeben** ich erfasse eine Person ohne E-Mail-Adresse (z. B. ein minderjähriges Teammitglied),
    - **Wenn** ich speichere,
    - **Dann** wird der Einladungslink erzeugt und angezeigt, damit ich ihn direkt weitergeben kann. Für die Aktivierung muss die Person eine E-Mail-Adresse erfassen (bei einem Kind ohne eigene Adresse die einer erziehungsberechtigten Person, siehe Szenario 11), weil ein Konto ohne Adresse nicht anmeldbar ist (siehe [Story] Benutzerrollen_zuweisen, Szenario 13).

- [x] **Szenario 10:** Gesperrtes Konto
    - **Gegeben** das Konto einer Person ist auf «inaktiv» gesetzt,
    - **Wenn** sie ihren Einladungslink öffnet,
    - **Dann** wird die Aktivierung abgelehnt und sie erhält den Hinweis, sich an die Geschäftsstelle zu wenden.

- [x] **Szenario 11:** Gemeinsame E-Mail-Adresse
    - **Gegeben** Mutter und Tochter werden mit derselben E-Mail-Adresse erfasst,
    - **Wenn** beide über ihren jeweiligen Einladungslink ein Passwort anlegen,
    - **Dann** hat jede ihr eigenes Passwort; bei der Anmeldung mit der gemeinsamen Adresse bestimmt jede ihr Profil und verwendet ihr eigenes Passwort (siehe [Story] Benutzer_authentifizieren, Szenario 4a).

- [x] **Szenario 12:** Basiszugang ohne Rolle
    - **Gegeben** ich habe über den Einladungslink mein Passwort angelegt und habe keine Rolle,
    - **Wenn** ich mich anmelde,
    - **Dann** bearbeite ich meine **eigenen Personalien** (Name, Adresse, Telefon, E-Mail) und **sehe** meine Gruppenzuordnungen, ohne sie ändern zu können. Funktionen für andere Personen werden nicht angeboten (`403 Forbidden`).

- [x] **Szenario 13:** Passkey nach dem Passwort anbieten
    - **Gegeben** ich habe über den Einladungslink mein Passwort angelegt (Szenario 2),
    - **Wenn** mein Konto aktiviert ist,
    - **Dann** wird mir direkt das Anlegen eines Passkeys angeboten (Prüfung auf dem Gerät, optionale Bezeichnung); ich kann es überspringen und später im Profil nachholen (siehe [Story] Eigenes_Profil_bearbeiten, Szenario 9),
    - **Und** über die Einladung lege ich höchstens einen Passkey an, weitere folgen im Profil,
    - **Und** habe ich die Rolle Admin oder Geschäftsstelle, ist der Passkey Pflicht bzw. nur bis zur Frist überspringbar (siehe [Story] Benutzer_authentifizieren, Szenarien 13 und 13a),
    - **Und** unterstützt mein Browser keine Passkeys, wird das Angebot nicht angezeigt (siehe Eigenes_Profil_bearbeiten, Szenario 11).

- [x] **Szenario 14:** Einladung per E-Mail senden *(der Client übergibt den Link, den er hält; der Server speichert nur den Hash)*
    - **Gegeben** ich habe eine Person erfasst und sehe ihren Einladungslink,
    - **Wenn** ich «Einladung per E-Mail senden» wähle,
    - **Dann** geht eine E-Mail mit dem Link und dem Ablaufzeitpunkt an die E-Mail-Adresse der Person (bei einem Kind ohne eigene Adresse an die Adresse der erziehungsberechtigten Person),
    - **Und** die Einladung wird nur auf diese Aktion hin verschickt, nie automatisch,
    - **Und** der Link bleibt für mich weiterhin sichtbar und kann persönlich weitergegeben werden,
    - **Und** hat die Person keine E-Mail-Adresse, ist die Schaltfläche nicht verfügbar.

- [x] **Szenario 15:** Einladungsstatus in der Personenliste
    - **Gegeben** ich bin als Admin oder Geschäftsstelle angemeldet,
    - **Wenn** ich die Personenliste öffne,
    - **Dann** sehe ich pro Person den Einladungsstatus «Eingeladen (offen)» (gültiger, nicht verwendeter Link), «Abgelaufen» (Link abgelaufen, noch kein Passwort) oder «Aktiviert» (Konto mit Passwort bzw. Microsoft-Verknüpfung),
    - **Und** ich kann die Liste nach diesem Status filtern, um offene Einladungen nachzufassen,
    - **Und** Coaches sehen diese Spalte nicht.

## 🗂️ Datenanforderungen / Attribute

Die Einladung verwendet die Tabelle `account_token` aus [Story] Passkey_und_Passwort_verwalten; `accountId` ist die ID der Person (es gibt keine Tabelle `account`).

**Einladung (`account_token`)**

| Attribut | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `id` | UUID (UUIDv7) | ja | |
| `personId` | UUID | ja | Person, für die die Einladung gilt (Fremdschlüssel auf `person`, wird mit ihr gelöscht) |
| `zweck` | Enum (`einladung`, `zuruecksetzen`) | ja | Diese Story verwendet `einladung`; `zuruecksetzen` folgt mit «Zugang vergessen» |
| `tokenHash` | String | ja | Nur der Hash wird gespeichert, nie das Token selbst |
| `gueltigBis` | DateTime | ja | **Erstellung + 48 Stunden** |
| `erstelltAm` | DateTime | ja | |
| `erstelltVon` | UUID | nein | Person, die die Einladung ausgelöst hat (Admin, Geschäftsstelle oder Trainer) |
| `verwendetAm` | DateTime | nein | Gesetzt beim Einlösen; danach ist das Token verbraucht |

Regeln:

- Pro Person und Zweck ist höchstens **ein** Token offen: Ein neuer Link setzt die früheren auf ungültig (`gueltigBis` in die Vergangenheit oder Löschen).
- Gültig ist ein Token, wenn `verwendetAm` leer ist, `gueltigBis` in der Zukunft liegt und die Person aktiv ist.
- Das Einlösen setzt `person.password_hash` und `person.credentials_changed_at`; abgelaufene und verwendete Tokens werden regelmässig gelöscht.

## 🛠️ Technische Hinweise

- **Token:** Zufällig (mind. 128 Bit, `random_bytes(32)`), URL-sicher kodiert, nur als Hash (SHA-256) gespeichert, einmalig verwendbar. Gültigkeit **48 Stunden** als Konfigurationswert (`invitation.ttl_hours`, Default 48).
- **Link:** Liegt ausserhalb von `/api`: `<Anwendung>/?einladung=<token>` (umgesetzt mit Query-Parameter `einladung`), und braucht keine Anmeldung. Die Seite merkt sich den Token im Speicher und ersetzt die Adresse sofort durch `#/einladung`, damit er nicht in der Browser-History oder im Referrer bleibt.
- **Keine Rückschlüsse:** Es wird nie angezeigt, zu welcher Person oder E-Mail-Adresse ein Token gehört, bevor er eingelöst wird; ein unbekannter Token ist «ungültig». Damit die Szenarien 4 und 5 funktionieren, unterscheidet die Prüfung (`/auth/invitation/check`) zusätzlich «abgelaufen» und «verwendet» — bei einem 256-Bit-Token verrät das nichts. Rate-Limiting pro IP auf das Einlösen: **noch offen**.
- **Konto:** Das Einlösen setzt das Passwort der Person; damit hat sie ein Konto, auch ohne Rolle. `HAS_ACCOUNT` in `src/Dao/UserDao.php` prüft heute nur `person_role` und muss auf «`password_hash` oder `external_id` gesetzt» erweitert werden. Welche Funktionen über den Basiszugang hinaus angeboten werden, hängt an den Rollen (siehe [Story] Benutzerrollen_zuweisen).
- **Passwort:** Hashing mit bcrypt (`PASSWORD_DEFAULT`), Mindestlänge 12 Zeichen mit Abgleich häufiger Passwörter — gleiche Regeln wie im Profil (siehe [Story] Eigenes_Profil_bearbeiten, Szenario 8).
- **Berechtigung:** Einladung erzeugen und anzeigen darf, wer Personen erfassen darf (Admin, Geschäftsstelle, Trainer). Prüfung im Backend bei jedem Request, nicht nur im UI.
- **Protokollierung:** Erzeugen und Einlösen einer Einladung loggen (wer, wann, für wen), ohne das Token selbst.
- **API (Vorschlag):**
  - `POST /persons/{id}/invitation`: Einladung erzeugen (beim Erfassen der Person geschieht das automatisch: `POST /persons` liefert `invitation` mit); Antwort enthält den Link **einmalig** im Klartext (`link`, relativ zur Anwendung, oder absolut mit `app.url`) und `validUntil`. Ein Coach darf das nur für Personen, die er selbst erfasst hat
  - `GET /persons/{id}/invitation`: Status der offenen Einladung (gültig bis, verwendet) — **ohne** Token
  - `POST /persons/{id}/invitation/send`: Einladung per E-Mail senden (nur auf Knopfdruck, braucht den E-Mail-Versand; Szenario 14)
  - `GET /persons?invitation=open|expired|active`: Filter der Personenliste nach Einladungsstatus (Admin und Geschäftsstelle; Szenario 15). Der Status ergibt sich aus `account_token` und dem Konto der Person, es braucht kein neues Feld.
  - `POST /auth/invitation/check`: Prüft einen Token (gültig / abgelaufen / verwendet)
  - `POST /auth/invitation/complete`: Body `token`, `password`, `passwordRepeat`; setzt das Passwort und meldet die Person an
- **Tests:** Behat-Feature für Erzeugen, Einlösen, Ablauf (48 h) und neuen Link (`tests/behat/features/einladung.feature`), Unit-Test für Token-Erzeugung und -Prüfung.

## ❓ Offene Fragen

- [x] Wer löst die Einladung aus: automatisch beim Erfassen der Person oder manuell? → **Automatisch beim Erfassen**, ein neuer Link manuell (Szenario 6).
- [x] Wie lange ist der Link gültig? → **48 Stunden**, danach neuer Link.
- [x] **Konto ohne Rolle:** Gilt das Passwort als Konto, oder braucht es eine Basisrolle? → **Das Passwort genügt.** Ein Konto ohne Rolle kann sich anmelden, bearbeitet die eigenen Personalien (Name, Adresse, Telefon, …) und sieht seine Gruppenzuordnungen, ohne sie zu ändern (Szenario 12).
- [x] Welche Felder gehören zu den «eigenen Personalien»? Geburtsdatum, Personennummer, AHV- und J+S-Nummer, Notiz und Einwilligung Foto sind heute Sache von Admin und Geschäftsstelle (siehe [Story] Eigenes_Profil_bearbeiten). → **Name, Adresse, Telefon, E-Mail-Adresse und Kontakt-E-Mail.** Geburtsdatum, Personennummer, J+S-Nummer und Einwilligung Foto sieht die Person nur lesend, AHV-Nummer und Notiz gar nicht (siehe [Story] Eigenes_Profil_bearbeiten, Szenarien 17, 20 und 22).
- [x] **Umfang der Trainer-Berechtigung:** Darf ein Trainer jede Person erfassen oder nur Teammitglieder seiner Teams, und welche Daten darf er danach sehen und ändern? → **Nur mit Zuordnung zu einem seiner Teams.** Er sieht und ändert Name, Kontaktangaben (E-Mail, Telefon, Adresse), Geburtsdatum und Teamzuordnung der Personen seiner Teams; Personennummer, AHV- und J+S-Nummer, Notiz, Einwilligung Foto und Rollen bleiben ihm verborgen (siehe [Story] Benutzerrollen_zuweisen).
- [x] Soll eine Person über die Einladung direkt **mehrere** Passkeys anlegen können, oder genügt das Passwort und danach das Profil (dort sind mehrere Passkeys möglich)? → **Nein, ein Passkey genügt über die Einladung.** Weitere Passkeys legt die Person danach im Profil an (siehe [Story] Eigenes_Profil_bearbeiten, Szenario 9).
- [x] Soll die Person die Einladung zusätzlich per E-Mail erhalten, sobald der E-Mail-Versand steht (Betreff, Absender, Text)? → **Ja, aber nur auf Knopfdruck.** Sobald der E-Mail-Versand steht, gibt es neben dem Link die Schaltfläche «Einladung per E-Mail senden»; die erfassende Person entscheidet. Der Link bleibt weiterhin sichtbar und kann persönlich weitergegeben werden. Betreff, Absender und Text werden mit der Benachrichtigungs-Story festgelegt.
- [x] Wie werden Minderjährige ohne eigene E-Mail-Adresse eingeladen — über die Adresse der Erziehungsberechtigten? → **Über die E-Mail-Adresse einer erziehungsberechtigten Person** (gemeinsame Adresse; die Anmeldung erfragt den Namen, siehe [Story] Benutzer_authentifizieren). Die Beziehung Eltern ↔ Kind folgt mit der eigenen Eltern-Story.
- [x] Soll die Einladung auch einen Passkey direkt anlegen können, statt nur ein Passwort? → **Ja, zusätzlich zum Passwort.** Das Passwort bleibt Pflicht; nach dem Setzen wird der Person direkt das Anlegen eines Passkeys angeboten (freiwillig, ausser für Admin und Geschäftsstelle, siehe [Story] Benutzer_authentifizieren, Szenario 13). Umgesetzt (Sprint 3).
- [x] Sollen Admin und Geschäftsstelle sehen, ob eine Einladung noch offen, verwendet oder abgelaufen ist (Spalte in der Personenliste)? → **Ja.** Die Personenliste hat eine filterbare Spalte mit dem Status «Eingeladen (offen)», «Abgelaufen» oder «Aktiviert» (ein Konto mit Passwort). Sichtbar für Admin und Geschäftsstelle, nicht für Coaches. Umgesetzt (Sprint 3).
