Feature: Group mails in the browser

  Background:
    Given the current season "Aktuell" exists
    And the group "Juniorinnen" of type "TEAM" exists
    And a parent account "eltern@example.org" with the password "geheimes-pw-1234" exists for "Mia Muster" of the team "Juniorinnen" in the season "Aktuell"

  Scenario: The admin writes a formatted mail with an attachment and finds it in the log
    Given I am logged in as admin
    When I visit the group mail page
    And I write the group mail "Sommerfest" to "Juniorinnen"
    Then I should eventually see "Die Mail an"
    And I should eventually see "wartend"
    When I open the logged mail "Sommerfest"
    Then I should eventually see "programm.txt"
    And the logged mail has bold text

  Scenario: Recipients can be unchecked
    Given I am logged in as admin
    When I visit the group mail page
    And I check the mail group "Juniorinnen"
    And I uncheck the first mail recipient
    Then I should eventually see "ausgewählt"

  Scenario: Checking groups follows the hierarchy
    Given the group "Nachwuchs" of type "TEAM" exists
    And the group "Junioren" of type "TEAM" exists
    And the group "Juniorinnen" is a subgroup of "Nachwuchs"
    And the group "Junioren" is a subgroup of "Nachwuchs"
    And I am logged in as admin
    When I visit the group mail page
    And I check the mail group "Nachwuchs"
    Then the mail group "Juniorinnen" is "checked"
    And the mail group "Junioren" is "checked"
    When I uncheck the mail group "Junioren"
    Then the mail group "Nachwuchs" is "partly checked"
    When I check the mail group "Junioren"
    Then the mail group "Nachwuchs" is "checked"
    And I should eventually see "Empfänger"

  Scenario: Communication marks an address as invalid
    Given the account "eltern@example.org" has only the role communication
    And I am logged in with "eltern@example.org" and "geheimes-pw-1234"
    Then the menu offers the group mails and the e-mail addresses
    When I visit the address page
    And I mark the address "eltern@example.org" as invalid
    Then I should eventually see "ungültig"
