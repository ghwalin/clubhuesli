# language: de
Funktionalität: Rolle Finanzen
  Als Finanzverantwortliche Person möchte ich die Kontaktangaben und Gruppen aller Personen nachschlagen,
  ohne Einsicht in weitere Personendaten zu erhalten.

  Grundlage:
    Angenommen ich bin mit der Rolle Admin angemeldet
    Und die Person ist erfasst:
      | personType | NATURAL          |
      | firstName  | Anna             |
      | lastName   | Muster           |
      | birthDate  | vor 30 Jahren    |
      | email      | anna@muster.ch   |
      | phone      | +41 79 111 22 33 |

  Szenario: Szenario 1 – Admin weist die Rolle Finanzen zu
    Wenn ich "Anna Muster" die Rolle Finanzen gebe mit dem Passwort "geheimes-pw-1234"
    Dann wird gespeichert
    Und hat "Anna Muster" die Rolle Finanzen

  Szenario: Szenario 1 – Die Geschäftsstelle vergibt die Rolle Finanzen nicht
    Angenommen ich bin mit der Rolle Geschäftsstelle angemeldet
    Wenn ich "Anna Muster" die Rolle Finanzen gebe
    Dann erhalte ich keinen Zugriff (403 Forbidden)

  Szenario: Szenario 2 – Finanzen sieht die Kontaktangaben und nichts weiter
    Angenommen ich bin mit der Rolle Finanzen angemeldet
    Wenn ich die Personenliste abrufe
    Dann zeigt die Personenliste bei "Anna Muster" das Feld "phone" nicht
    Und zeigt die Personenliste bei "Anna Muster" das Feld "birthDate" nicht

  Szenario: Szenario 4 – Finanzen erfasst keine Personen
    Angenommen ich bin mit der Rolle Finanzen angemeldet
    Wenn ich die Person mit folgenden Daten erfasse:
      | personType | NATURAL       |
      | firstName  | Neu           |
      | lastName   | Person        |
      | email      | neu@person.ch |
    Dann erhalte ich keinen Zugriff (403 Forbidden)
