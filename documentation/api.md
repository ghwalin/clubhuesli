# API

Alle Endpunkte liegen unter `/api` und antworten mit JSON. Zugriff nur für angemeldete
Benutzer mit der Rolle Admin oder Geschäftsstelle.

| Methode | Pfad                         | Beschreibung                                    |
|---------|------------------------------|-------------------------------------------------|
| POST    | `/api/auth/identify`         | Nächster Anmeldeschritt (`email`) → `name` oder `password` |
| POST    | `/api/auth/login`            | Anmelden (`email`, `password`, bei gemeinsamer Adresse `firstName`, `lastName`) |
| POST    | `/api/auth/logout`           | Abmelden                                        |
| GET     | `/api/auth/me`               | Angemeldetes Konto                              |
| GET     | `/api/meta`                  | Personenarten für die Formulare |
| POST    | `/api/auth/passkey/options`  | Anmeldung mit Passkey starten (Challenge) |
| POST    | `/api/auth/passkey/verify`   | Anmeldung mit Passkey abschliessen (`credential`) |
| GET     | `/api/me/profile`            | Eigenes Profil (Name, E-Mail, Rollen, Passkeys) |
| PUT     | `/api/me/email`              | Eigene E-Mail-Adresse ändern (`email`, `currentPassword`) |
| PUT     | `/api/me/password`           | Eigenes Passwort ändern (`currentPassword`, `newPassword`, `newPasswordRepeat`); beendet die anderen Sitzungen |
| POST    | `/api/me/passkeys/options`   | Passkey anlegen: Challenge und Optionen |
| POST    | `/api/me/passkeys`           | Passkey speichern (`credential`, `label`) |
| DELETE  | `/api/me/passkeys/{id}`      | Passkey entfernen (nie die letzte Anmeldemethode) |
| GET     | `/api/persons`               | Personenliste (`search`, `personType`)          |
| GET     | `/api/persons/{id}/account`  | Konto/Rolle einer natürlichen Person, **nur Admin** |
| PUT     | `/api/persons/{id}/account`  | Rollen zuweisen (`roles`: Liste aus `admin`, `office`; eine leere Liste entfernt das Konto; dazu `active`, `password`, `unlinkMicrosoft`), **nur Admin** |
| POST    | `/api/persons`               | Person erfassen                                 |
| GET     | `/api/persons/{id}`          | Person inkl. Erziehungsberechtigte und Kinder   |
| PUT     | `/api/persons/{id}`          | Person ändern                                   |
| DELETE  | `/api/persons/{id}`          | Person löschen                                  |
| PUT     | `/api/persons/{id}/guardians`| Erziehungsberechtigte setzen (`guardianIds`)    |

Fehler kommen als `{"error": "…"}`, Validierungsfehler zusätzlich mit
`{"errors": [{"field": "birthDate", "message": "…"}]}` und Status 422.
