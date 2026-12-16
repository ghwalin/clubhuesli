Feature: Einsatzarten
  Die Helferkoordinatorin pflegt die Vorlagen der einzelnen Helferaufgaben.

  Scenario: Die Helferkoordinatorin erfasst eine Einsatzart
    Given a helper coordinator account "helfer@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "helfer@example.org" and "geheimes-pw-1234"
    Then the navigation offers "Helfereinsätze"
    And the navigation does not offer "Personen"
    When I follow "Helfereinsätze"
    And I follow "Einsatzarten"
    Then I should eventually see "Einsatzarten"
    When I fill in "assignment-type-label" with "Kuchenbuffet"
    And I fill in "assignment-type-offset" with "-60"
    And I fill in "assignment-type-duration" with "3.5"
    And I press "Speichern"
    Then I should eventually see "Einsatzart gespeichert."
    And I should eventually see "60 Min. vor Schichtbeginn"
    And I should eventually see "3,5 Std."

  Scenario: Pflichtfelder werden am Feld markiert
    Given a helper coordinator account "helfer@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "helfer@example.org" and "geheimes-pw-1234"
    When I follow "Helfereinsätze"
    And I follow "Einsatzarten"
    And I press "Speichern"
    Then I should eventually see "Bitte Bezeichnung erfassen"
    And I should eventually see "Bitte die Dauer in Stunden erfassen"

  Scenario: Die Geschäftsstelle sieht die Helfereinsätze nicht
    Given an office account "office@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "office@example.org" and "geheimes-pw-1234"
    Then the navigation does not offer "Helfereinsätze"
