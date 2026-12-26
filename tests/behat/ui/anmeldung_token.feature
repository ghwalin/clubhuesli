Feature: Anmeldung mit Access- und Refresh-Token im Browser
  Die Anwendung hält den Access-Token nur im Speicher; nach dem Neuladen holt sie sich über das Refresh-Cookie einen neuen.

  Scenario: Nach dem Neuladen bleibt man angemeldet
    Given I am logged in with "basil@seed.example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine Termine"
    When I reload the page
    Then I should eventually see "Meine Termine"
    And I should not see "Anmelden"

  Scenario: Auf allen Geräten abmelden führt zur Anmeldung und das Neuladen bleibt abgemeldet
    Given I am logged in with "basil@seed.example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine Termine"
    When I press "Benutzermenü"
    And I follow "Mein Profil"
    And I should eventually see "Meine Personalien"
    And I press "Zugangsdaten"
    And I accept the next confirmation
    And I press "Auf allen Geräten abmelden"
    Then I should eventually see "Anmelden"
    When I reload the page
    Then I should eventually see "Anmelden"
    And I should not see "Meine Termine"
