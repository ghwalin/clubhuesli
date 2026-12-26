Feature: Basiszugang, Rolle Coach und eigene Personalien im Browser
  Eine Person ohne Rolle meldet sich an und pflegt ihre Personalien; der Admin vergibt die Rolle Coach.

  Scenario: Szenario 12 – Ohne Rolle gibt es nur das eigene Profil
    Given I am logged in with "basil@seed.example.org" and "geheimes-pw-1234"
    Then I should eventually see "Meine Termine"
    And I should not see "(Basiszugang)"
    And the navigation does not offer "Personen"
    And the navigation does not offer "Gruppen"
    And the navigation does not offer "Saisons"
    When I go to "/#/persons"
    Then I should eventually see "Meine Termine"
    And I should not see "Neue Person"

  Scenario: Szenario 17 – Eigene Personalien bearbeiten
    Given I am logged in with "basil@seed.example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine Termine"
    When I press "Benutzermenü"
    And I follow "Mein Profil"
    And I should eventually see "Meine Personalien"
    When I fill in "profile-phone" with "079 123 45 67"
    And I fill in "profile-address" with "Bahnhofstrasse 12"
    And I fill in "profile-zip" with "3011"
    And I fill in "profile-city" with "Bern"
    And I fill in "profile-birth-date" with "31.01.1990"
    And I fill in "profile-personal-password" with "geheimes-pw-1234"
    And I press "Personalien speichern"
    Then I should eventually see "Personalien gespeichert"
    When I log out
    And I am logged in with "basil@seed.example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine Termine"
    When I press "Benutzermenü"
    And I follow "Mein Profil"
    Then the field "profile-phone" should eventually contain "079 123 45 67"
    And the field "profile-city" should eventually contain "Bern"
    And the field "profile-birth-date" should eventually contain "31.01.1990"

  Scenario: Szenario 17 – Eine unvollständige Adresse wird am Feld gemeldet
    Given I am logged in with "basil@seed.example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine Termine"
    When I press "Benutzermenü"
    And I follow "Mein Profil"
    And I should eventually see "Meine Personalien"
    When I fill in "profile-birth-date" with "31.01.1990"
    And I fill in "profile-phone" with "079 123 45 67"
    And I fill in "profile-address" with "Bahnhofstrasse 12"
    And I fill in "profile-personal-password" with "geheimes-pw-1234"
    And I press "Personalien speichern"
    Then I should eventually see "Bitte Adresse vollständig erfassen"

  Scenario: Szenario 19 – Die Gruppenzuordnungen stehen nur lesend im Profil
    Given I am logged in with "basil@seed.example.org" and "geheimes-pw-1234"
    When I press "Benutzermenü"
    And I follow "Mein Profil"
    And I should eventually see "Meine Personalien"
    And I press "Gruppen und Teams"
    Then I should eventually see "Meine Gruppen und Teams"
    And I should eventually see "keiner Gruppe zugeordnet"
    And I should see "Für Änderungen wende dich an die Geschäftsstelle"

  Scenario: Szenario 3a – Die Rolle Coach braucht eine Teamzuordnung als Coach
    Given the person "Anna Muster" with the e-mail address "anna@muster.ch" exists
    And I am logged in as admin
    When I open the person "Anna Muster"
    And I open the tab "Rollen"
    And I check "account-role-coach"
    And I press "Rollen speichern"
    Then I should eventually see "Für die Rolle Coach braucht die Person mindestens eine Teamzuordnung als Coach"

  Scenario: Szenario 5 – Die letzte Rolle entziehen lässt den Basiszugang bestehen
    Given an office account "office@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in as admin
    When I open the person "Office Konto"
    And I open the tab "Rollen"
    And I uncheck "account-role-office"
    And I press "Rollen speichern"
    Then I should eventually see "Rollen gespeichert."
    When I log out
    And I am logged in with "office@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Meine Termine"
    And the navigation does not offer "Personen"
