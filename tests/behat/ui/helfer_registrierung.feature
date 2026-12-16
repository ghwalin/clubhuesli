Feature: Helfer selbst registrieren
  Helfer, die keine Vereinsmitglieder sind, registrieren sich selbst, bestätigen ihre E-Mail-Adresse und können Einsätze übernehmen.

  Background:
    Given the assignment type "Kuchenbuffet" exists
    And the event type "Heimspiel" with 1 of "Kuchenbuffet" exists
    And the helper event "Heimspiel Chilis" of the event type "Heimspiel" in 20 days exists

  Scenario: Registrieren, Adresse bestätigen und Passwort festlegen
    Given I am on the login page
    When I follow "Als Helfer registrieren"
    Then I should eventually see "Als Helfer registrieren"
    When I fill in "register-first-name" with "Heidi"
    And I fill in "register-last-name" with "Helfer"
    And I fill in "register-phone" with "079 123 45 67"
    And I fill in "register-email" with "heidi@helfer.ch"
    And I check "register-consent"
    And I press "Registrieren"
    Then I should eventually see "Wir haben dir eine E-Mail geschickt"
    When I open the confirmation link from the mail to "heidi@helfer.ch"
    Then I should eventually see "Konto aktivieren"
    And the address does not contain the token
    When I fill in "invitation-password" with "geheimes-pw-4321"
    And I fill in "invitation-repeat" with "geheimes-pw-4321"
    And I press "Passwort speichern und anmelden"
    Then I should eventually see "Passkey einrichten"
    When I press "Später im Profil"
    Then I should eventually see "Abmelden"
    And I should eventually see "Heidi Helfer"
    And the navigation does not offer "Personen"
    And the navigation does not offer "Gruppen"

  Scenario: Pflichtangaben fehlen
    Given I am on the login page
    When I follow "Als Helfer registrieren"
    And I press "Registrieren"
    Then I should eventually see "Bitte Vornamen erfassen"
    And I should eventually see "Bitte der Datenverarbeitung zustimmen"

  Scenario: Eine bekannte Adresse verrät nichts
    Given a self-registered helper "Heidi Helfer" with the e-mail address "heidi@helfer.ch" and the password "geheimes-pw-4321" exists
    And I am on the login page
    When I follow "Als Helfer registrieren"
    And I fill in "register-first-name" with "Heidi"
    And I fill in "register-last-name" with "Helfer"
    And I fill in "register-phone" with "079 123 45 67"
    And I fill in "register-email" with "heidi@helfer.ch"
    And I check "register-consent"
    And I press "Registrieren"
    Then I should eventually see "Wir haben dir eine E-Mail geschickt"
    And I should not see "bereits"

  Scenario: Meine Termine zeigt einem Helfer ohne Team nur die Helfereinsätze
    Given a self-registered helper "Heidi Helfer" with the e-mail address "heidi@helfer.ch" and the password "geheimes-pw-4321" exists
    And I am logged in with "heidi@helfer.ch" and "geheimes-pw-4321"
    When I follow "Meine Termine"
    Then I should eventually see "Meine Helfereinsätze"
    And I should eventually see "Du bist für keinen Einsatz angemeldet."
    And I should eventually see "Heimspiel Chilis"
    And I should not see "Für einen Zeitraum abmelden"
    And I should not see "Die nächsten Termine"

  Scenario: Einen Einsatz übernehmen und in Meine Termine sehen
    Given a self-registered helper "Heidi Helfer" with the e-mail address "heidi@helfer.ch" and the password "geheimes-pw-4321" exists
    And I am logged in with "heidi@helfer.ch" and "geheimes-pw-4321"
    When I follow "Einsätze"
    Then I should eventually see "Heimspiel Chilis"
    When I press "Anmelden"
    Then I should eventually see "Anmelden: Kuchenbuffet"
    When I press "signup-submit"
    Then I should eventually see "Du bist angemeldet."
    When I follow "Meine Termine"
    Then I should eventually see "Meine Helfereinsätze"
    And I should eventually see "Kuchenbuffet"
    And I should not see "Du bist für keinen Einsatz angemeldet."
    And I should eventually see "Zurzeit sind keine Einsätze offen."
