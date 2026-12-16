Feature: Mitglieder für die Helferkoordination
  Die Helferkoordinatorin sieht Name, E-Mail, Telefon und Alter aller Mitglieder.

  Background:
    Given a helper coordinator account "helfer@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "helfer@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Neuer Anlass"

  Scenario: Szenario 4a – Die Mitgliederliste zeigt nur die Kontaktangaben
    When I go to "/#/helper/members"
    Then I should eventually see "Mitglieder"
    And I should eventually see "helfer@example.org"
    And I should not see "Geburtsdatum"
    And I should not see "AHV"
