Feature: Yearly data check in the browser

  Background:
    Given the current season "Aktuell" exists
    And a basic account "peter@example.org" with the password "geheimes-pw-1234" exists

  Scenario: The office starts the check, the person asks for deletion, the office anonymizes
    Given I am logged in as admin
    When I visit the data check page
    And I start the data check
    Then I should eventually see "angeschrieben"
    When I open the data check link sent to "peter@example.org"
    Then I should eventually see "Stimmen deine Kontaktdaten noch?"
    When I ask for deletion
    Then I should eventually see "Dein Löschwunsch ist bei der Geschäftsstelle"
    When I visit the data check page
    Then I should eventually see "Löschung gewünscht"
    When I anonymize the person
    Then I should eventually see "Keine Entscheide offen."
