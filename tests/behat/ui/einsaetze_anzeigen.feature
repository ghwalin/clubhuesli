Feature: Einsätze pro Anlass anzeigen
  Die Helferkoordinatorin sieht die Statistik und die Druckansicht eines Anlasses.

  Background:
    Given the assignment type "Kuchenbuffet" exists
    And the event type "Heimspiel" with 2 of "Kuchenbuffet" exists
    And the helper event "Heimspiel Chilis" of the event type "Heimspiel" in 20 days exists
    And a helper coordinator account "helfer@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "helfer@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Nächste Anlässe"
    And the dashboard has loaded
    When I follow "Alle Anlässe"

  Scenario: Statistik und Druckansicht
    Then I should eventually see "Neuer Anlass"
    When I follow "Statistik"
    Then I should eventually see "Statistik der Einsätze"
    And I should eventually see "Heimspiel Chilis"
    And I should eventually see "0 %"
    When I press "Details"
    Then I should eventually see "Kuchenbuffet"
    When I follow "Druckansicht"
    Then I should eventually see "Drucken"
    And I should eventually see "offen"
