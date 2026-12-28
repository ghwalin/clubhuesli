Feature: Geschlecht, Nationalität und Muttersprache im Browser
  Die Angaben gehören zum Teammitglied und bleiben nach dem Speichern erhalten.

  Scenario: Person erfassen und wieder öffnen
    Given I am logged in as admin
    When I go to "/#/persons/new"
    And I should eventually see "Muttersprache"
    And I fill in "firstName" with "Nina"
    And I fill in "lastName" with "Neu"
    And I fill in "birthDate" with "1990-05-01"
    And I fill in "email" with "nina@example.org"
    And I check "teamMember"
    And I select "Spielerin" from "teamRole"
    And I select "Keine Lizenz" from "licenseType"
    And I select "weiblich" from "sex"
    And I select "Liechtenstein" from "nationality"
    And I select "Italienisch" from "motherTongue"
    And I press "Speichern"
    And I should eventually see "Nina Neu"
    And I open the form of the person "Nina Neu"
    Then the "sex" field should contain "w"
    And the "nationality" field should contain "FL"
    And the "motherTongue" field should contain "IT"
