Feature: J+S Anwesenheitskontrolle im Browser
  Der Coach korrigiert An- und Abmeldungen nachträglich und bestätigt die Teilnahme, mit oder ohne J+S-Angebot.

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
    And I should eventually see "vorbei"
    And I press "Teilnehmer"
    Then I should eventually see "Teilnahme: noch nicht bestätigt"
    And I should see "Cora Trainerin: offen"
    When I check "present"
    And I press "Abschliessen"
    Then I should eventually see "Cora Trainerin: angemeldet"
    And I should see "Teilnahme: bestätigt am"
    When I uncheck "present"
    And I press "Abschliessen"
    Then I should eventually see "Cora Trainerin: abgemeldet"

  Scenario: Ein Coach mit Admin-Rolle bestätigt die Teilnahme im Gruppenkalender
    Given the coach also has the role admin
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine nächsten Termine"
    When I follow "Gruppen"
    And I should eventually see "Damen 1"
    And I follow "Öffnen"
    And I should eventually see "E-Mail an die Gruppe"
    And I follow "Termine"
    And I should eventually see "vorbei"
    And I press "Teilnehmer"
    Then I should eventually see "Teilnahme: noch nicht bestätigt"
    When I check "present"
    And I press "Abschliessen"
    Then I should eventually see "Cora Trainerin: angemeldet"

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
    And I go to "/#/awk"
    Then I should eventually see "Wettkampf"
    When I press "Erfassen"
    Then I should eventually see "noch nicht bestätigt"
    When I check "present"
    And I press "Abschliessen"
    Then I should eventually see "Keine offenen Anwesenheitskontrollen."
    And I should eventually see "Cora Trainerin: angemeldet"

  Scenario: Der Coach braucht die Ansicht «Anwesenheit» nicht
    Given I am logged in with "cora@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Meine nächsten Termine"
    And the navigation does not offer "Anwesenheit"
    And I should not see "Zur Anwesenheitskontrolle"
    When I go to "/#/awk"
    Then I should eventually see "Meine nächsten Termine"

  Scenario: Offene J+S Anlässe auf dem Dashboard
    Given a J+S coordinator account "jana@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in as admin
    Then I should eventually see "Meine nächsten Termine"
    And I should not see "Offene J+S Anlässe"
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
    And I am logged in with "jana@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Wettkampf"
    And I should see "Offene J+S Anlässe"
    And I should not see "Offene Helfereinsätze"
    And I should not see "Meine offenen Strafen"
    When I log out
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Wettkampf"
    And the dashboard has loaded
    When I press "Erfassen"
    Then I should eventually see "noch nicht bestätigt"
    When I check "present"
    And I press "Abschliessen"
    Then I should eventually see "Keine offenen J+S Anlässe."

