Feature: Login in the browser
  The admin account is created fresh in the schema clubhuesli_behat before every scenario.

  Scenario: The admin logs in
    Given I am on the login page
    When I press "E-Mail"
    And I fill in "E-Mail" with "admin@example.org"
    And I press "Weiter"
    And I should eventually see "Vorname"
    And I fill in "login-first-name" with "Admin"
    And I fill in "login-last-name" with "Example"
    And I press "Weiter"
    And I should eventually see "Passwort"
    And I fill in "Passwort" with "geheimes-pw-1234"
    And I press "Anmelden"
    Then I should eventually see "Abmelden"

  Scenario: A wrong password is refused
    Given I am on the login page
    When I press "E-Mail"
    And I fill in "E-Mail" with "admin@example.org"
    And I press "Weiter"
    And I should eventually see "Vorname"
    And I fill in "login-first-name" with "Admin"
    And I fill in "login-last-name" with "Example"
    And I press "Weiter"
    And I should eventually see "Passwort"
    And I fill in "Passwort" with "falsches-pw-1234"
    And I press "Anmelden"
    Then I should eventually see "E-Mail-Adresse oder Passwort ist falsch"

  Scenario: Szenario 5a – Eine unbekannte E-Mail-Adresse wird nach dem Namen gefragt
    Given I am on the login page
    When I press "E-Mail"
    And I fill in "E-Mail" with "unbekannt@example.org"
    And I press "Weiter"
    Then I should eventually see "Vorname"
    When I fill in "login-first-name" with "Max"
    And I fill in "login-last-name" with "Muster"
    And I press "Weiter"
    And I fill in "Passwort" with "geheimes-pw-1234"
    And I press "Anmelden"
    Then I should eventually see "E-Mail-Adresse oder Passwort ist falsch"
