Feature: Rollen im Personenformular
  Nur Admins sehen den Tab «Rollen» und können einer Person mehrere Rollen zuweisen.

  Scenario: Der Admin weist einer Person mehrere Rollen zu
    Given the person "Anna Muster" with the e-mail address "anna@muster.ch" exists
    And I am logged in as admin
    When I open the person "Anna Muster"
    Then I should see the tab "Rollen"
    When I open the tab "Rollen"
    And I check "account-role-office"
    And I check "account-role-admin"
    And I fill in "account-password" with "geheimes-pw-1234"
    And I press "Rollen speichern"
    Then I should eventually see "Rollen gespeichert."
    And I should eventually see "Ein Passwort ist gesetzt"
    And the "account-role-admin" checkbox should be checked
    And the "account-role-office" checkbox should be checked

  Scenario: Die Geschäftsstelle sieht den Tab Rollen nicht
    Given the person "Anna Muster" with the e-mail address "anna@muster.ch" exists
    And an office account "office@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "office@example.org" and "geheimes-pw-1234"
    When I open the person "Anna Muster"
    Then I should not see the tab "Rollen"
    And I should see the tab "Gruppen"
