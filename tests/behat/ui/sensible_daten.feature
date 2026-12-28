Feature: Sensible Daten und Profil der Kinder im Browser
  AHV-Nummer, Geschlecht, Nationalität und Muttersprache werden erst nach einer Bestätigung angezeigt.

  Scenario: Eigene sensible Daten anzeigen und ändern
    Given I am logged in as admin
    And the admin is a team member with the child "Mia" "Klein"
    When I open my profile
    Then I should eventually see "756.••••.••••.97"
    And I should not see "756.1234.5678.97"
    When I press "Anzeigen und ändern"
    And I fill in "sensitive-own-password" with "geheimes-pw-1234"
    And I press "Bestätigen"
    Then I should eventually see "Verdecken"
    And the "sensitive-own-ahvNumber" field should contain "756.1234.5678.97"
    When I select "Liechtenstein" from "sensitive-own-nationality"
    And I press "Sensible Daten speichern"
    Then I should eventually see "Gespeichert."
    And I should see "756.••••.••••.97"

  Scenario: Profil des Kindes pflegen
    Given I am logged in as admin
    And the admin is a team member with the child "Mia" "Klein"
    When I open my profile
    Then I should eventually see "Meine Kinder"
    When I press "Meine Kinder"
    Then I should eventually see "Personalien von Mia Klein"
    When I fill in "child-address" with "Gasse 1"
    And I fill in "child-zip" with "7000"
    And I fill in "child-city" with "Chur"
    And I fill in "child-password" with "geheimes-pw-1234"
    And I press "Profil des Kindes speichern"
    Then I should eventually see "Profil des Kindes gespeichert."
    And the "child-city" field should contain "Chur"

  Scenario: Die Geschäftsstelle bestätigt eine Verknüpfung
    Given I am logged in as admin
    And an unconfirmed guardian "Nora" "Neu" of the child "Tim" "Neu"
    When I open the form of the person "Tim Neu"
    Then I should eventually see "noch nicht bestätigt"
    When I press "Bestätigen"
    Then I should eventually see "Verknüpfung bestätigt."
    And I should not see "noch nicht bestätigt"
