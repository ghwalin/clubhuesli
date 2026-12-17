Feature: Für einen Einsatz anmelden
  Jede angemeldete Person kann sich für offene Helfereinsätze anmelden.

  Background:
    Given the assignment type "Kuchenbuffet" exists
    And the event type "Heimspiel" with 1 of "Kuchenbuffet" exists
    And the helper event "Heimspiel Chilis" of the event type "Heimspiel" in 20 days exists
    And a basic account "peter@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "peter@example.org" and "geheimes-pw-1234"

  Scenario: Ein Benutzer ohne Rolle meldet sich für einen Einsatz an
    When I follow "nav-my-signup"
    Then I should eventually see "Anlässe und Einsätze"
    And I should eventually see "Heimspiel Chilis"
    And I should eventually see "0 von 1 abgedeckt"
    When I press "Anmelden"
    Then I should eventually see "Anmelden: Kuchenbuffet"
    When I fill in "signup-remark" with "komme später"
    And I press "signup-submit"
    Then I should eventually see "Du bist angemeldet."
    And I should eventually see "komme später"
    And I should eventually see "Mein Einsatz"
    And I should eventually see "1 von 1 abgedeckt"
