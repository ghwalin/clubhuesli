Feature: Mitglieder für die Helferkoordination
  Die Helferkoordinatorin sieht Name, E-Mail, Telefon und Alter aller Mitglieder.

  Background:
    Given a helper coordinator account "helfer@example.org" with the password "geheimes-pw-1234" exists
    And the current season "Aktuell" exists
    And the group "Aktivmitglied" of type "OTHER" exists
    And the person "Mia Muster" is assigned to the group "Aktivmitglied" in the season "Aktuell"
    And I am logged in with "helfer@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Nächste Anlässe"
    And the dashboard has loaded
    When I follow "Alle Anlässe"
    Then I should eventually see "Neuer Anlass"

  Scenario: Szenario 4a – Die Mitgliederliste zeigt nur die Kontaktangaben
    When I go to "/#/helper/members"
    Then I should eventually see "Alle Aktivmitglieder anzeigen"
    And I should not see "Mia Muster"
    When I check "members-include-active"
    Then I should eventually see "Mia Muster"
    And I should not see "Geburtsdatum"
    And I should not see "AHV"
