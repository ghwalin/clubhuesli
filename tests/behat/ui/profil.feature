Feature: Eigenes Profil im Browser
  Angemeldete Personen ändern ihr Passwort, ihre E-Mail-Adresse und legen einen Passkey an.

  Scenario: Passwort ändern und mit dem neuen Passwort anmelden
    Given I am logged in as admin
    When I open my profile
    And I press "Zugangsdaten"
    And I fill in "profile-current-password" with "geheimes-pw-1234"
    And I fill in "profile-new-password" with "neues-pw-123"
    And I fill in "profile-repeat-password" with "neues-pw-123"
    And I press "Passwort ändern"
    Then I should eventually see "Passwort geändert"
    When I log out
    And I am logged in with "admin@example.org" and "neues-pw-123"
    Then I should eventually be logged in

  Scenario: Falsches aktuelles Passwort zeigt eine Meldung am Feld
    Given I am logged in as admin
    When I open my profile
    And I press "Zugangsdaten"
    And I fill in "profile-current-password" with "falsches-pw-1234"
    And I fill in "profile-new-password" with "neues-pw-123"
    And I fill in "profile-repeat-password" with "neues-pw-123"
    And I press "Passwort ändern"
    Then I should eventually see "Das aktuelle Passwort ist falsch"

  Scenario: E-Mail-Adresse ändern und damit anmelden
    Given I am logged in as admin
    When I open my profile
    And I press "Zugangsdaten"
    And I fill in "profile-email" with "neu@example.org"
    And I fill in "profile-email-password" with "geheimes-pw-1234"
    And I press "E-Mail-Adresse speichern"
    Then I should eventually see "neu@example.org"
    When I log out
    And I am logged in with "neu@example.org" and "geheimes-pw-1234"
    Then I should eventually be logged in

  Scenario: Passkey anlegen und damit anmelden
    Given a virtual passkey device is available
    And I am logged in as admin
    When I open my profile
    And I press "Zugangsdaten"
    And I fill in "profile-passkey-password" with "geheimes-pw-1234"
    And I fill in "profile-passkey-label" with "Test-Gerät"
    And I press "Passkey hinzufügen"
    Then I should eventually see "Passkey hinzugefügt"
    And I should see "Test-Gerät"
    When I log out
    And I press "Passkey"
    Then I should eventually be logged in

  Scenario: Passkey entfernen
    Given a virtual passkey device is available
    And I am logged in as admin
    When I open my profile
    And I press "Zugangsdaten"
    And I fill in "profile-passkey-password" with "geheimes-pw-1234"
    And I press "Passkey hinzufügen"
    Then I should eventually see "Passkey hinzugefügt"
    When I fill in "profile-passkey-password" with "geheimes-pw-1234"
    And I press "Entfernen"
    Then I should eventually see "Passkey entfernt"

  Scenario: Szenario 13a – Der Admin wird zur Passkey-Einrichtung aufgefordert
    Given I am logged in as admin
    When I open my profile
    Then I should eventually see "Bitte richte bis"
    And I should see "einen Passkey ein"
