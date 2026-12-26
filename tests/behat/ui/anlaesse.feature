Feature: Anlässe
  Die Helferkoordinatorin erfasst Anlässe; die Einsätze entstehen aus der Anlassart.

  Background:
    Given the assignment type "Kuchenbuffet" exists
    And the event type "Heimturnier" with 2 of "Kuchenbuffet" exists
    And a helper coordinator account "helfer@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "helfer@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Nächste Anlässe"
    And the dashboard has loaded
    When I follow "Alle Anlässe"
    Then I should eventually see "Neuer Anlass"

  Scenario: Die Helferkoordinatorin erfasst einen Anlass mit drei Schichten
    When I fill in "helper-event-label" with "Jun-D-Turnier"
    And I select "Heimturnier" from "helper-event-type"
    And I fill in "helper-event-date" with "2027-04-25"
    And I fill in "helper-event-start" with "09:00"
    And I fill in "helper-event-end" with "18:00"
    And I fill in "helper-event-shift-count" with "3"
    Then I should eventually see "Schicht 3"
    When I press "Speichern"
    Then I should eventually see "Anlass gespeichert."
    And I should eventually see "Jun-D-Turnier"
    And I should eventually see "6 offen von 6"

  Scenario: Pflichtfelder werden am Feld markiert
    When I press "Speichern"
    Then I should eventually see "Bitte Bezeichnung erfassen"
    And I should eventually see "Bitte ein Datum erfassen"

  Scenario: Ein Spiel verknüpfen übernimmt Datum, Zeit und Ort als Vorschlag
    Given the current season "Aktuell" exists
    And the group "Damen 1" of type "TEAM" exists
    And the team "Damen 1" has a match "Heimspiel Damen" in 20 days
    When I reload the page
    Then I should eventually see "Neuer Anlass"
    And I should not see "Verknüpftes Spiel"
    When I fill in "helper-event-label" with "Heimspiel NLB"
    And I select "Heimturnier" from "helper-event-type"
    And I fill in "helper-event-date" with "2027-04-25"
    And I fill in "helper-event-start" with "09:00"
    And I fill in "helper-event-end" with "18:00"
    And I press "Speichern"
    Then I should eventually see "Anlass gespeichert."
    When I press "Bearbeiten"
    Then I should eventually see "Sporthalle Nord"
    When I choose the match of "Damen 1"
    Then the "helper-event-start" field should contain "18:00"
    And the "helper-event-location" field should contain "Sporthalle Nord"
    When I press "Speichern"
    Then I should eventually see "Anlass gespeichert."

  Scenario: Ein verschobenes Spiel erscheint als Hinweis und lässt sich bestätigen
    Given the current season "Aktuell" exists
    And the group "Damen 1" of type "TEAM" exists
    And the team "Damen 1" has a match "Heimspiel Damen" in 20 days
    When I reload the page
    Then I should eventually see "Neuer Anlass"
    When I fill in "helper-event-label" with "Heimspiel NLB"
    And I select "Heimturnier" from "helper-event-type"
    And I fill in "helper-event-date" with "2027-04-25"
    And I fill in "helper-event-start" with "09:00"
    And I fill in "helper-event-end" with "18:00"
    And I press "Speichern"
    Then I should eventually see "Anlass gespeichert."
    When I press "Bearbeiten"
    Then I should eventually see "Sporthalle Nord"
    When I choose the match of "Damen 1"
    And I press "Speichern"
    Then I should eventually see "Anlass gespeichert."
    When the match "Heimspiel Damen" is moved by one day
    And I reload the page
    Then I should eventually see "Spiel geändert"
    When I press "Bearbeiten"
    Then I should eventually see "wurde verschoben"
    And I should eventually see "Zeiten und Einsätze wurden nicht angepasst"
    When I press "Zur Kenntnis genommen"
    Then I should eventually see "Einsätze von Heimspiel NLB"
    And I should not see "Zeiten und Einsätze wurden nicht angepasst"
