Feature: Pflichteinsätze festlegen
  Die Helferkoordinatorin legt die Pflichteinsätze pro Team fest und sieht den Stand der Spielerinnen.

  Background:
    Given the current season "Aktuell" exists
    And the group "NLB" of type "TEAM" exists
    And the player "Anna Muster" is assigned to the team "NLB" in the season "Aktuell"
    And a helper coordinator account "helfer@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "helfer@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Nächste Anlässe"
    And the dashboard has loaded
    When I follow "Alle Anlässe"
    Then I should eventually see "Neuer Anlass"

  Scenario: Pflichteinsätze festlegen und für eine Spielerin überschreiben
    When I follow "Pflichteinsätze"
    Then I should eventually see "Anzahl pro Team"
    And I should eventually see "Anna Muster"
    When I fill in "quota-NLB" with "3"
    And I press "save-quota-NLB"
    Then I should eventually see "Gespeichert."
    And I should eventually see "Anna Muster"
    When I fill in "override-Anna Muster" with "1"
    And I press "save-override-Anna Muster"
    Then I should eventually see "abweichend"
