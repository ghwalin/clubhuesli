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
