Feature: Einstellungen
  Der Administrator pflegt Mailserver und CashCtrl in der Anwendung.

  Background:
    Given I am logged in as admin
    And the dashboard has loaded

  Scenario: CashCtrl einrichten
    When I go to "/#/settings"
    Then I should eventually see "E-Mail-Versand"
    When I fill in "cc-organisation" with "verein"
    And I fill in "cc-key" with "schluessel"
    And I press "CashCtrl-Einstellungen speichern"
    Then I should eventually see "CashCtrl-Einstellungen gespeichert."

  Scenario: Fehlgeschlagene Test-Mail wird erklärt
    When I go to "/#/settings"
    Then I should eventually see "E-Mail-Versand"
    When I select "SMTP mit Passwort" from "mail-transport"
    And I fill in "mail-from" with "info@example.org"
    And I fill in "mail-host" with "127.0.0.1"
    And I fill in "mail-port" with "1"
    And I fill in "mail-user" with ""
    And I press "E-Mail-Einstellungen speichern"
    Then I should eventually see "E-Mail-Einstellungen gespeichert."
    When I fill in "test-to" with "ziel@example.org"
    And I press "Test-Mail senden"
    Then I should eventually see "Die Test-Mail konnte nicht versendet werden"
