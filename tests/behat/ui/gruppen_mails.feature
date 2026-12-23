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
