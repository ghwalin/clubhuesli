Feature: Anlassarten
  Die Helferkoordinatorin stellt Anlassarten aus Einsatzarten zusammen.

  Background:
    Given the assignment type "Kuchenbuffet" exists
    And the assignment type "Spielsekretär" exists
    And a helper coordinator account "helfer@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "helfer@example.org" and "geheimes-pw-1234"
    When I follow "Helfereinsätze"
    And I follow "Anlassarten"
    Then I should eventually see "Neue Anlassart"

  Scenario: Die Helferkoordinatorin erfasst eine Anlassart mit Einsätzen
    When I fill in "event-type-label" with "Heimspiel NLB"
    And I select "Spielsekretär" from "event-type-add-type"
    And I press "Hinzufügen"
    And I select "Kuchenbuffet" from "event-type-add-type"
    And I fill in "event-type-add-quantity" with "2"
    And I press "Hinzufügen"
    And I press "Speichern"
    Then I should eventually see "Anlassart gespeichert."
    And I should eventually see "2× Kuchenbuffet, 1× Spielsekretär"

  Scenario: Eine Anlassart ohne Einsätze wird am Feld abgelehnt
    When I fill in "event-type-label" with "Leer"
    And I press "Speichern"
    Then I should eventually see "Eine Anlassart braucht mindestens einen Einsatz"
