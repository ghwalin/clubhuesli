# API

Alle Endpunkte liegen unter `/api` und antworten mit JSON. Zugriff nur für angemeldete
Benutzer mit der Rolle Admin oder Geschäftsstelle.

| Methode | Pfad                         | Beschreibung                                    |
|---------|------------------------------|-------------------------------------------------|
| POST    | `/api/auth/login`            | Anmelden (`email`, `password`)                  |
| POST    | `/api/auth/logout`           | Abmelden                                        |
| GET     | `/api/auth/me`               | Angemeldetes Konto                              |
| GET     | `/api/meta`                  | Personenarten für die Formulare |
| GET     | `/api/persons`               | Personenliste (`search`, `personType`)          |
| POST    | `/api/persons`               | Person erfassen                                 |
| GET     | `/api/persons/{id}`          | Person inkl. Erziehungsberechtigte und Kinder   |
| PUT     | `/api/persons/{id}`          | Person ändern                                   |
| DELETE  | `/api/persons/{id}`          | Person löschen                                  |
| PUT     | `/api/persons/{id}/guardians`| Erziehungsberechtigte setzen (`guardianIds`)    |

Fehler kommen als `{"error": "…"}`, Validierungsfehler zusätzlich mit
`{"errors": [{"field": "birthDate", "message": "…"}]}` und Status 422.
