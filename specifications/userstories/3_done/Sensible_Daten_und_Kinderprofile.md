# Sensible Daten und Kinderprofile

Als Person möchte ich AHV-Nummer, Geschlecht, Nationalität und Muttersprache selber pflegen, gut geschützt.
Als erziehungsberechtigte Person möchte ich das Profil meiner minderjährigen Kinder pflegen.

## Regeln
- Die vier Angaben gibt es nur für Teammitglieder.
- Im Profil ist die AHV-Nummer verdeckt (`756.••••.••••.97`), bei den anderen Feldern steht nur «erfasst» / «nicht erfasst».
- «Anzeigen und ändern» verlangt Passwort oder Passkey; eine Anmeldung mit Passkey oder Chilis-Konto, die höchstens 5 Minuten alt ist, genügt ebenfalls. Fehlversuche mit dem Passwort sperren wie sonst.
- Nach 5 Minuten oder beim Verlassen der Seite werden die Werte verdeckt. Speichern geht nur innerhalb von 5 Minuten nach der Bestätigung.
- Jede Änderung (auch durch die Geschäftsstelle oder J+S Koordination) wird ohne Werte protokolliert und der Person per Mail gemeldet, bei Minderjährigen auch den Erziehungsberechtigten.
- Erziehungsberechtigte pflegen Name, Geburtsdatum, Telefon (freiwillig), Kontakt-E-Mail, Adresse und die vier sensiblen Angaben, solange das Kind minderjährig ist. Nicht: Login-E-Mail, Passwort, Passkeys, Foto-Einwilligung.
- Coaches, die eine Person erfassen, sehen die Angaben weiterhin nicht.

## Bestätigung von Verknüpfungen
- Von einem Coach erfasste Erziehungsberechtigte sind unbestätigt: Sie melden das Kind an und ab, sehen aber weder Profil noch sensible Daten.
- Die Geschäftsstelle (ohne sie: die Admins) erhält eine Mail und bestätigt im Personenformular oder entfernt die Verknüpfung. Niemand bestätigt eine Verknüpfung zu sich selbst.
- Bereits bestätigte Erziehungsberechtigte werden informiert. Verknüpfen und Bestätigen stehen im Protokoll.
- Bestehende Verknüpfungen gelten als bestätigt (Migration `database/migrations/2026-12-28_5_guardian_confirmation.sql`); eine einmalige Durchsicht ist sinnvoll.

## Offen
- Ein Coach erhält beim Erfassen den Einladungslink der neuen Person und könnte deren Konto selbst einrichten.
- Verschlüsselung der AHV-Nummer in der Datenbank.
