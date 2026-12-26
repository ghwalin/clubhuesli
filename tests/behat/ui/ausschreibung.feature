Feature: Helfereinsätze ausschreiben
  Die Helferkoordinatorin prüft die Empfänger und die E-Mail, bevor sie die Ausschreibung protokolliert.

  Background:
    Given the assignment type "Kuchenbuffet" exists
    And the event type "Heimspiel" with 1 of "Kuchenbuffet" exists
    And the helper event "Heimspiel Chilis" of the event type "Heimspiel" in 20 days exists
    And a helper coordinator account "helfer@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "helfer@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Nächste Anlässe"
    And the dashboard has loaded
    When I follow "Alle Anlässe"
    Then I should eventually see "Neuer Anlass"

  Scenario: Vorschau und Protokoll einer Ausschreibung
    When I follow "Statistik"
    Then I should eventually see "Heimspiel Chilis"
    When I follow "Ausschreibung"
    Then I should eventually see "Noch keine Ausschreibung"
    And I should eventually see "1 offene Einsätze"
    And I should eventually see "Helfer gesucht: Heimspiel Chilis"

  Scenario: Zusätzliche Empfängergruppen lassen sich zuschalten
    When I follow "Statistik"
    And I follow "Ausschreibung"
    Then I should eventually see "Auch Spielerinnen mit genügend Einsätzen"
    And I should eventually see "Auch Coaches"
    And I should eventually see "Auch Personen mit Helfereinsätzen in dieser Saison"
    When I check "callout-coaches"
    And I check "callout-others"
    And I check "callout-satisfied"
    Then I should eventually see "0 Empfänger, 1 offene Einsätze"
