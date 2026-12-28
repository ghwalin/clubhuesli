Feature: J+S Anwesenheitskontrolle im Browser
  Der Coach korrigiert An- und Abmeldungen nachträglich und bestätigt die Anwesenheit.

  Background:
    Given the current season "Aktuell" exists
    And the group "Damen 1" of type TEAM exists
    And a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Damen 1" in the season "Aktuell"
    And the team "Damen 1" has a match "Gegner" in -2 days

  Scenario: Der Coach ändert den Status nachträglich
    Given I am logged in with "cora@example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine nächsten Termine"
    When I open the calendar of the team "Damen 1"
    And I should eventually see "Teilnahme"
    And I press "Teilnahme"
    Then I should eventually see "Cora Trainerin: offen"
    When I press "Cora Trainerin dabei"
    Then I should eventually see "Cora Trainerin: angemeldet"
    When I press "Cora Trainerin nicht dabei"
    Then I should eventually see "Cora Trainerin: abgemeldet"

  Scenario: Die Anwesenheit eines J+S-Kurses bestätigen
    Given I am logged in as admin
    When I follow "J+S"
    And I should eventually see "Noch kein Angebot erfasst."
    And I follow "Neues Angebot"
    And I should eventually see "Damen 1"
    And I fill in "js-name" with "Unihockey"
    And I fill in "js-start" with "2020-01-01"
    And I fill in "js-end" with "2035-12-31"
    And I select "NG 1" from "js-user-group"
    And I check "team"
    And I press "Speichern"
    And I should eventually see "Kurs Damen 1"
    And I log out
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine nächsten Termine"
    And I follow "Anwesenheit"
    Then I should eventually see "Wettkampf"
    When I press "Erfassen"
    Then I should eventually see "noch nicht bestätigt"
    When I check "present"
    And I press "Anwesenheit speichern"
    Then I should eventually see "Keine offenen Anwesenheitskontrollen."
    And I should eventually see "Cora Trainerin: angemeldet"
