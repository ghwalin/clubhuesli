---
name: Rolle Kommunikation
about: Gruppen-Mails an alle Gruppen und ungültige E-Mail-Adressen markieren
title: "[Story] Rolle_Kommunikation"
labels: ["user-story"]
assignees: []
---

> **Status:** Umgesetzt (31.12.2026): Seite «E-Mail-Adressen» (`#/email-addresses`), `EmailAddressController`, `InvalidEmailDao`, Tests in `tests/behat/features/kommunikation.feature`. Code-Review und Abnahme offen.

## 📖 User Story

**Als** Kommunikationsverantwortliche Person
**möchte ich** an alle Gruppen schreiben und unbrauchbare E-Mail-Adressen sperren,
**damit** Mails ankommen und nicht an ungültige Adressen gehen.

## ✅ Akzeptanzkriterien

- [x] **Szenario 1:** Die Rolle «Kommunikation» darf Gruppen-Mails an alle Gruppen versenden.
- [x] **Szenario 2:** Sie kann bei allen Personen eine E-Mail-Adresse als «ungültig» markieren; diese erhält keine Mails mehr.
- [x] **Szenario 3:** Wird die Adresse korrigiert, verschwindet die Markierung.
- [x] **Szenario 4:** Andere Rollen (ausser Admin und Geschäftsstelle) sehen die Adressen nicht.
- [x] **Szenario 5:** Die Rolle verlangt die Anmeldung mit Passkey oder Microsoft; das Passwort gilt nur noch 14 Tage ab der Rollenzuweisung.

## Umsetzung (Annahmen)

- Die Markierung gilt je Adresse: Teilen sich mehrere Personen eine Adresse, ist sie für alle ungültig.
- Sie sperrt alle Mails aus der Warteschlange und an die Geschäftsstelle, nicht aber die Test-Mail der Einstellungen.
- Ist die Kontakt-E-Mail ungültig, geht eine Gruppen-Mail an die normale Adresse.
- Auch Admin und Geschäftsstelle können markieren und die Markierung entfernen.
- Die Rolle vergibt nur ein Admin.
