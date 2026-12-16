Feature: Anlässe
  Die Helferkoordinatorin erfasst Anlässe; die Einsätze entstehen aus der Anlassart.

  Background:
    Given the assignment type "Kuchenbuffet" exists
    And the event type "Heimturnier" with 2 of "Kuchenbuffet" exists
    And a helper coordinator account "helfer@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "helfer@example.org" and "geheimes-pw-1234"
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
