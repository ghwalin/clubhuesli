Feature: Login in the browser
  The admin account is created fresh in the schema clubhuesli_behat before every scenario.
  «E-Mail» opens a dialog with e-mail address, first name, last name and password.

  Scenario: The admin logs in
    Given I am on the login page
    When I press "E-Mail"
    Then I should eventually see "Anmelden mit E-Mail"
    When I fill in "login-email" with "admin@example.org"
    And I fill in "login-first-name" with "Admin"
    And I fill in "login-last-name" with "Example"
    And I fill in "login-password" with "geheimes-pw-1234"
    And I press "Anmelden"
    Then I should eventually see "Abmelden"

  Scenario: A wrong password is refused
    Given I am on the login page
    When I press "E-Mail"
    And I fill in "login-email" with "admin@example.org"
    And I fill in "login-first-name" with "Admin"
    And I fill in "login-last-name" with "Example"
    And I fill in "login-password" with "falsches-pw-1234"
    And I press "Anmelden"
    Then I should eventually see "E-Mail-Adresse oder Passwort ist falsch"

  Scenario: Szenario 5a – Eine unbekannte E-Mail-Adresse wird wie ein falsches Passwort behandelt
    Given I am on the login page
    When I press "E-Mail"
    And I fill in "login-email" with "unbekannt@example.org"
    And I fill in "login-first-name" with "Max"
    And I fill in "login-last-name" with "Muster"
    And I fill in "login-password" with "geheimes-pw-1234"
    And I press "Anmelden"
    Then I should eventually see "E-Mail-Adresse oder Passwort ist falsch"

  Scenario: Unvollständige Eingaben werden im Dialog gemeldet
    Given I am on the login page
    When I press "E-Mail"
    And I fill in "login-email" with "admin@example.org"
    And I press "Anmelden"
    Then I should eventually see "Bitte E-Mail-Adresse, Vorname, Nachname und Passwort eingeben"

  Scenario: Der Dialog lässt sich abbrechen
    Given I am on the login page
    When I press "E-Mail"
    And I should eventually see "Anmelden mit E-Mail"
    And I press "Abbrechen"
    Then I should not see "Anmelden mit E-Mail"
