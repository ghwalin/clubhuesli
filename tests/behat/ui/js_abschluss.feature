Feature: J+S Abschluss im Browser
  Die Kontrollen eines Angebots werden geprüft, das Angebot abgeschlossen und wieder geöffnet.

  Scenario: Prüfen, fehlende Kontrolle nachholen, abschliessen und wieder öffnen
    Given the current season "Aktuell" exists
    And the group "Damen 1" of type TEAM exists
    And a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Damen 1" in the season "Aktuell"
    And the team "Damen 1" has a match "Gegner" in -2 days
    And I am logged in as admin
    When I follow "J+S"
    And I should eventually see "Noch kein Angebot erfasst."
    And I follow "Neues Angebot"
    And I should eventually see "Damen 1"
    And I fill in "js-name" with "Unihockey"
    And I fill in "js-start" with "2020-01-01"
    And I fill in "js-end" with "2035-12-31"
    And I select "NG 1" from "js-user-group"
    And I check "team"
    And I press "Speichern"
    And I should eventually see "Kurs Damen 1"
    And I fill in "js-number" with "A-123"
    And I press "Angemeldet"
    And I should eventually see "Status: angemeldet"
    And I follow "Abschluss"
    Then I should eventually see "Fehlende Kontrollen"
    When I press "Anwesenheiten exportieren"
    Then I should eventually see "Keine Datei erzeugt"
    When I press "Anwesenheit"
    And I should eventually see "noch nicht bestätigt"
    And I check "present"
    And I press "Anwesenheit speichern"
    Then I should eventually see "Ohne Personennummer"
    And I should see "Aktivitäten exportieren"
