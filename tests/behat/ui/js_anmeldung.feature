Feature: J+S Anmeldung im Browser
  Ein Angebot wird zusammengestellt, die AHV-Nummer ergänzt und das Angebot als angemeldet markiert.

  Scenario: Angebot anlegen, Person ergänzen und als angemeldet markieren
    Given the current season "Aktuell" exists
    And the group "Damen 1" of type TEAM exists
    And a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Damen 1" in the season "Aktuell"
    And I am logged in as admin
    Then the navigation offers "J+S"
    When I follow "J+S"
    Then I should eventually see "Noch kein Angebot erfasst."
    When I follow "Neues Angebot"
    Then I should eventually see "Damen 1"
    When I fill in "js-name" with "Unihockey"
    And I fill in "js-start" with "2030-08-01"
    And I fill in "js-end" with "2031-05-31"
    And I select "NG 1" from "js-user-group"
    And I check "team"
    And I press "Speichern"
    Then I should eventually see "Kurs Damen 1"
    And I should see "fehlt: J+S-Nummer, AHV-Nummer"
    When I follow "Cora Trainerin"
    Then I should eventually see "Geburtsdatum"
    When I fill in "js-ahv" with "756.1234.5678.97"
    And I fill in "js-js-number" with "4711"
    And I press "Speichern"
    Then I should eventually see "Gespeichert."
    When I press "Zurück"
    Then I should eventually see "Kurs Damen 1"
    And I should not see "fehlt: J+S-Nummer"
    When I fill in "js-number" with "A-123"
    And I press "Angemeldet"
    Then I should eventually see "Status: angemeldet"
    And I should see "Angebotsnummer A-123"

  Scenario: Die Geschäftsstelle findet die Anwesenheit unter J+S
    Given an office account "olga@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "olga@example.org" and "geheimes-pw-1234"
    Then the navigation offers "J+S"
    When I follow "J+S"
    Then I should eventually see "Keine offenen Anwesenheitskontrollen."

  Scenario: Vom Dashboard zu den Lizenzen
    Given I am logged in as admin
    Then I should eventually see "Alle Lizenzen"
    And the dashboard has loaded
    When I follow "Alle Lizenzen"
    Then I should eventually see "Offene Lizenzen"

  Scenario: Die J+S Koordination erfasst ein Training beim Team des Angebots
    Given the current season "Aktuell" exists
    And the group "Damen 1" of type TEAM exists
    And I am logged in as admin
    When I follow "J+S"
    Then I should eventually see "Noch kein Angebot erfasst."
    When I follow "Neues Angebot"
    Then I should eventually see "Damen 1"
    When I fill in "js-name" with "Unihockey"
    And I fill in "js-start" with "2030-08-01"
    And I fill in "js-end" with "2031-05-31"
    And I select "NG 1" from "js-user-group"
    And I check "team"
    And I press "Speichern"
    Then I should eventually see "Termine Damen 1"
    When I follow "Termine Damen 1"
    Then I should eventually see "Termin erstellen"
    When I fill in "event-date" with "2020-09-02"
    And I fill in "event-start" with "18:00"
    And I fill in "event-end" with "19:30"
    And I fill in "event-location" with "Falschhalle"
    And I press "Erstellen"
    Then I should eventually see "Falschhalle"
    And I should see "vorbei"
    When I press "Löschen"
    And I press "Ja, löschen"
    Then I should eventually see "Termin gelöscht."
    And I should eventually see "Noch keine Termine."
    When I fill in "event-date" with "2030-09-02"
    And I fill in "event-start" with "18:00"
    And I fill in "event-end" with "19:30"
    And I fill in "event-location" with "Turnhalle"
    And I press "Erstellen"
    Then I should eventually see "Turnhalle"
