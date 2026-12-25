Feature: Teamkasse im Browser
  Der Coach vergibt die Rolle, die Kassenwartin verbucht eine Strafe, eine Zahlung und eine Ausgabe.

  Background:
    Given the current season "Aktuell" exists
    And the group "Juniorinnen" of type "TEAM" exists
    And a coach account "coach@example.org" with the password "geheimes-pw-1234" exists

  Scenario: Katalog, Strafe, Alles bezahlt
    Given the coach is assigned to the team "Juniorinnen" in the season "Aktuell"
    And I am logged in with "coach@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Meine nächsten Termine"
    When I go to "/#/cash"
    Then I should eventually see "Rolle Kassenwart/in"
    When I give myself the role of the treasurer
    When I press "Einstellungen"
    And I fill in "type-label" with "Zu spät"
    And I fill in "type-amount" with "5"
    And I press "Strafe in den Katalog aufnehmen"
    Then I should eventually see "Strafenkatalog gespeichert."
    When I press "Strafen"
    And I fine the first member with "Zu spät"
    Then I should eventually see "Summe offen: CHF 5.00"
    When I book everything as paid
    Then I should eventually see "Kassenstand: CHF 5.00"
    And I should eventually see "Summe offen: CHF 0.00"

  Scenario: Übernahme, Erinnerung und Stornierung
    Given the coach is assigned to the team "Juniorinnen" in the season "Aktuell"
    And I am logged in with "coach@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Meine nächsten Termine"
    When I go to "/#/cash"
    Then I should eventually see "Rolle Kassenwart/in"
    When I give myself the role of the treasurer
    When I press "Einstellungen"
    Then I should eventually see "Anfangsbestand übernehmen"
    When I take over the balance "100" with "12" open for the first member
    Then I should eventually see "Kassenstand: CHF 100.00"
    And I should eventually see "Summe offen: CHF 12.00"
    When I press "Strafen"
    And I remind the first person
    Then I should eventually see "Erinnerung vorgemerkt."
    When I press "Buchungen"
    And I cancel the first entry because "Falsch übertragen"
    Then I should eventually see "Summe offen: CHF 0.00"
    And I should eventually see "Falsch übertragen"
