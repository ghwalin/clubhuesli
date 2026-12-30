Feature: Dashboard im Browser
  Nach dem Login sieht jede Person die Elemente, die zu ihren Rollen, Teams und Kindern gehören
  (specifications/dashboard.md).

  Background:
    Given the current season "Aktuell" exists
    And the group "Juniorinnen" of type "TEAM" exists
    And the team "Juniorinnen" has a match "Cup" in 5 days
    And the assignment type "Kuchenbuffet" exists
    And the event type "Heimspiel" with 1 of "Kuchenbuffet" exists
    And the helper event "Heimspiel Chilis" of the event type "Heimspiel" in 3 days exists
    And the helper event "Saisonfest" of the event type "Heimspiel" in 60 days exists
    And a player account "spielerin@example.org" with the password "geheimes-pw-1234" exists for the team "Juniorinnen" in the season "Aktuell"

  Scenario: Die Übersicht nach dem Login
    Given the player "spielerin@example.org" has an open fine in the team "Juniorinnen"
    And I am logged in with "spielerin@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Bitte Profil vervollständigen."
    And I should eventually see "Es fehlt: Telefon, Adresse."
    And I should eventually see "gegen BC Gegner"
    And I should eventually see "Heimspiel Chilis"
    And I should not see "Saisonfest"
    And I should eventually see "CHF 5.00"

  Scenario: Zu- und Absagen und über das Logo zurück
    Given I am logged in with "spielerin@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Du hast keine offenen Strafen."
    And I should eventually see "gegen BC Gegner"
    When I press "Dabei"
    Then I should eventually see "Du bist angemeldet."
    When I press "Nicht dabei"
    And I select "Krank" from "reason"
    And I submit the cancellation
    Then I should eventually see "Du bist abgemeldet."
    When I go to "/#/profile"
    Then I should eventually see "Mein Profil"
    When I follow "Clubhüsli"
    Then I should eventually see "Meine nächsten Termine"

  Scenario: Der Coach sieht dasselbe Dashboard
    Given a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Juniorinnen" in the season "Aktuell"
    And the player "cora@example.org" has an open fine in the team "Juniorinnen"
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    Then I should eventually see "gegen BC Gegner"
    And I should eventually see "Heimspiel Chilis"
    And I should eventually see "CHF 5.00"
    And I should eventually see "Bitte Profil vervollständigen."
    When I press "Dabei"
    Then I should eventually see "Du bist angemeldet."
    When I go to "/#/profile"
    Then I should eventually see "Mein Profil"
    When I follow "Clubhüsli"
    Then I should eventually see "Meine nächsten Termine"

  Scenario: Der Coach gelangt vom Termin zur Terminseite des Teams
    Given a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Juniorinnen" in the season "Aktuell"
    And the team "Juniorinnen" has a match "Später" in 9 days
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    And I should eventually see "gegen BC Gegner"
    When I follow "Teilnehmer"
    Then I should eventually see "Termine Juniorinnen"
    And I should eventually see "Spielerinnen:"
    And the participants are shown below the event "Cup"

  Scenario: Der Coach öffnet die Terminseite seines Teams
    Given a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Juniorinnen" in the season "Aktuell"
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    And the dashboard has loaded
    When I follow "Termine Juniorinnen"
    Then I should eventually see "Zurück zum Team"

  Scenario: Die Helferkoordinatorin sieht die Anlässe der nächsten 2 Wochen, auch voll besetzte
    Given a helper coordinator account "heidi@example.org" with the password "geheimes-pw-1234" exists
    And the person "Mia Muster" with the e-mail address "mia@example.org" exists
    And "Mia Muster" signed up for "Kuchenbuffet" of the helper event "Heimspiel Chilis"
    And the helper event "Turnier" of the event type "Heimspiel" in 10 days exists
    And the helper event "Lotto" of the event type "Heimspiel" in 20 days exists
    And I am logged in with "heidi@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Nächste Anlässe"
    And I should eventually see "0 offen von 1"
    And I should eventually see "Turnier"
    And I should eventually see "Offene Helfereinsätze"
    And I should not see "Trainings und Matches"
    And I should not see "Meine offenen Strafen"
    And I should not see "Lizenzen offen/beantragt"

  Scenario: Eine Helferkoordinatorin mit Kind sieht auch dessen Termine und Strafen
    Given a parent account "eltern@example.org" with the password "geheimes-pw-1234" exists for "Mia Muster" of the team "Juniorinnen" in the season "Aktuell"
    And the account "eltern@example.org" is also a helper coordinator
    And the player "kind@example.org" has an open fine in the team "Juniorinnen"
    And I am logged in with "eltern@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Nächste Anlässe"
    And I should eventually see "Trainings und Matches"
    And I should eventually see "gegen BC Gegner"
    And I should eventually see "CHF 5.00"
    When I press "Dabei"
    Then I should eventually see "Mia Muster ist angemeldet."

  Scenario: Die Geschäftsstelle sieht die Lizenzen und gelangt über das Logo zurück
    Given a player "Nina Neu" of the team "Juniorinnen" needs a licence
    And an office account "office@example.org" with the password "geheimes-pw-1234" exists
    And I am logged in with "office@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Lizenzen offen/beantragt"
    And I should eventually see "Nina Neu"
    And I should eventually see "Meine offenen Strafen"
    And I should not see "Offene Helfereinsätze"
    When I go to "/#/profile"
    Then I should eventually see "Mein Profil"
    When I follow "Clubhüsli"
    Then I should eventually see "Lizenzen offen/beantragt"

  Scenario: Der Admin sieht die Lizenzen, aber keine Strafen
    Given I am logged in as admin
    Then I should eventually see "Lizenzen offen/beantragt"
    And I should eventually see "Meine nächsten Termine"
    And I should not see "Meine offenen Strafen"
    And I should not see "Offene Helfereinsätze"

  Scenario: Ein Helfer ohne Team sieht seine und die offenen Einsätze
    Given a self-registered helper "Hans Helfer" with the e-mail address "hans@example.org" and the password "geheimes-pw-4321" exists
    And "Hans Helfer" signed up for "Kuchenbuffet" of the helper event "Heimspiel Chilis"
    And I am logged in with "hans@example.org" and "geheimes-pw-4321"
    Then I should eventually see "Meine Helfereinsätze"
    And I should eventually see "Kuchenbuffet"
    And I should eventually see "Offene Helfereinsätze"
    And I should not see "Trainings und Matches"
    And I should not see "Meine offenen Strafen"
