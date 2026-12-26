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

  Scenario: Die Geschäftsstelle vergibt die Rolle Helferkoordinatorin
    Given the person "Anna Muster" with the e-mail address "anna@muster.ch" exists
    And an office account "office@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "office@example.org" and "geheimes-pw-1234"
    When I open the person "Anna Muster"
    And I open the tab "Rollen"
    Then I should eventually see "Die übrigen Rollen und das Konto ändern nur Admins."
    And I should not see "Zugang zurücksetzen"
    And I should not see "Konto aktiv"
    When I check "account-role-helper_coordinator"
    And I press "Rollen speichern"
    Then I should eventually see "Rollen gespeichert."

  Scenario: Szenario 9 – Der Admin filtert die Personenliste nach Rolle
    Given the person "Anna Muster" with the e-mail address "anna@muster.ch" exists
    And the person "Berta Beispiel" with the e-mail address "berta@beispiel.ch" exists
    And I am logged in as admin
    When I open the person "Anna Muster"
    And I open the tab "Rollen"
    And I check "account-role-office"
    And I fill in "account-password" with "geheimes-pw-1234"
    And I press "Rollen speichern"
    Then I should eventually see "Rollen gespeichert."
    When I go to "/#/persons"
    And I select "Alle" from "person-activity"
    Then I should eventually see "Berta Beispiel"
    When I select "Geschäftsstelle" from "person-filter-role"
    Then I should eventually see "Anna Muster"
    And I should not see "Berta Beispiel"

  Scenario: Szenario 9 – Die Geschäftsstelle sieht keine Rollenspalte
    Given an office account "office@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "office@example.org" and "geheimes-pw-1234"
    When I go to "/#/persons"
    Then I should eventually see "Keine Personen gefunden"
    And I should not see "Ohne Rolle"

  Scenario: Szenario 13a – Der Admin setzt den Zugang einer Person zurück
    Given the person "Anna Muster" with the e-mail address "anna@muster.ch" exists
    And I am logged in as admin
    When I open the person "Anna Muster"
    And I open the tab "Rollen"
    And I check "account-role-office"
    And I fill in "account-password" with "geheimes-pw-1234"
    And I press "Rollen speichern"
    Then I should eventually see "Rollen gespeichert."
    When I accept the next confirmation
    And I press "Zugang zurücksetzen"
    Then I should eventually see "Zugang zurückgesetzt"
    And I should see "Neuer Einladungslink"
