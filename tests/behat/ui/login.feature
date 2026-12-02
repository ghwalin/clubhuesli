Feature: Login in the browser
  The admin account is created fresh in the schema clubhuesli_behat before every scenario.

  Scenario: The admin logs in
    Given I am on the login page
    When I press "E-Mail"
    And I fill in "E-Mail" with "admin@example.org"
    And I press "Weiter"
    And I should eventually see "Passwort"
    And I fill in "Passwort" with "geheim1234"
    And I press "Anmelden"
    Then I should eventually see "Abmelden"

  Scenario: A wrong password is refused
    Given I am on the login page
    When I press "E-Mail"
    And I fill in "E-Mail" with "admin@example.org"
    And I press "Weiter"
    And I should eventually see "Passwort"
    And I fill in "Passwort" with "falsch1234"
    And I press "Anmelden"
    Then I should eventually see "E-Mail-Adresse oder Passwort ist falsch"
