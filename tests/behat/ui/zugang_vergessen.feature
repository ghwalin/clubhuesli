Feature: Zugang vergessen
  Wer sein Passwort vergessen hat, fordert per E-Mail einen Link an und legt ein neues Passwort fest.

  Background:
    Given a basic account "peter@example.org" with the password "geheimes-pw-1234" exists

  Scenario: Neues Passwort über den Link festlegen und anmelden
    Given I am on the login page
    When I follow "Zugang vergessen?"
    Then I should eventually see "Gib die E-Mail-Adresse deines Kontos ein"
    When I fill in "recovery-email" with "peter@example.org"
    And I press "Link anfordern"
    Then I should eventually see "Wenn zu dieser E-Mail-Adresse ein Konto existiert"
    When I open the reset link from the mail to "peter@example.org"
    Then I should eventually see "Lege dein neues Passwort fest"
    And the address does not contain the token
    When I fill in "recovery-password" with "neues-passwort-1234"
    And I fill in "recovery-repeat" with "neues-passwort-1234"
    And I press "Passwort speichern"
    Then I should eventually see "Das neue Passwort ist gespeichert"
    When I am logged in with "peter@example.org" and "neues-passwort-1234"
    Then I should eventually see "Abmelden"

  Scenario: Eine unbekannte Adresse bekommt dieselbe Antwort
    Given I am on the login page
    When I follow "Zugang vergessen?"
    And I fill in "recovery-email" with "niemand@example.org"
    And I press "Link anfordern"
    Then I should eventually see "Wenn zu dieser E-Mail-Adresse ein Konto existiert"

  Scenario: Ein ungültiger Link wird erklärt
    When I go to "/?zugang=quatsch"
    Then I should eventually see "Dieser Link ist ungültig."
    And I should eventually see "Neuen Link anfordern"
