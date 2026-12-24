Feature: Saisonwechsel im Browser
  Die Geschäftsstelle wechselt eine Spielerin in eine andere Gruppe.

  Scenario: Wechseln
    Given the current season "Aktuell" exists
    And the group "Juniorinnen" of type "TEAM" exists
    And the group "Damen" of type "TEAM" exists
    And the player "Mia Muster" is assigned to the team "Juniorinnen" in the season "Aktuell"
    And the next season "Neu" exists
    And I am logged in as admin
    Then I should eventually see "Saisons"
    When I press "Untermenü Saisons"
    And I follow "Saisonwechsel"
    Then I should eventually see "1 Eintrag"
    When I switch the first entry to the group "Damen"
    Then I should eventually see "Alle Zuordnungen sind bearbeitet."
