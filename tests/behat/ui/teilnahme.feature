Feature: An- und Abmeldung im Browser
  Eltern antworten für ihr minderjähriges Kind, der Coach sieht wer geantwortet hat
  (Story «Eltern und Kinder verknüpfen» Szenarien 1 und 2).

  Background:
    Given the current season "Aktuell" exists
    And the group "Juniorinnen" of type "TEAM" exists
    And the team "Juniorinnen" has a match "Cup" in 5 days
    And a parent account "eltern@example.org" with the password "geheimes-pw-1234" exists for "Mia Muster" of the team "Juniorinnen" in the season "Aktuell"

  Scenario: Eltern sehen die Termine des Kindes, melden an und ab
    Given I am logged in with "eltern@example.org" and "geheimes-pw-1234"
    When I go to "/#/my-events"
    Then I should eventually see "Termine von"
    And I should eventually see "gegen BC Gegner"
    When I press "Dabei"
    Then I should eventually see "Mia Muster ist angemeldet."
    And the list shows the event as registered
    When I press "Nicht dabei"
    And I select "Krank" from "reason"
    And I submit the cancellation
    Then I should eventually see "Mia Muster ist abgemeldet."

  Scenario: Eltern melden das Kind für einen Zeitraum ab
    Given I am logged in with "eltern@example.org" and "geheimes-pw-1234"
    When I go to "/#/my-events"
    Then I should eventually see "Mia Muster wird für alle Trainings und Matches"
    When I cancel the period of the next 30 days
    Then I should eventually see "Mia Muster ist abgemeldet für 1 Termin(e)."
    And I should eventually see "Erfasste Abwesenheiten"
    When I press "Löschen"
    And I confirm with "Ja, löschen"
    Then I should eventually see "Abwesenheit gelöscht."
    And I should not see "Erfasste Abwesenheiten"

  Scenario: In «Meine Termine» ist die Blätterleiste nur einmal vorhanden
    Given the team "Juniorinnen" has a match "Liga 1" in 6 days
    And the team "Juniorinnen" has a match "Liga 2" in 7 days
    And the team "Juniorinnen" has a match "Liga 3" in 8 days
    And the team "Juniorinnen" has a match "Liga 4" in 9 days
    And the team "Juniorinnen" has a match "Liga 5" in 10 days
    And I am logged in with "eltern@example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine nächsten Termine"
    And I go to "/#/my-events"
    Then I should eventually see "Seite 1 von 1"
    And there is exactly one pager

  Scenario: Der Kalender zeigt den zugesagten Helfereinsatz des Kindes
    Given the assignment type "Kuchenbuffet" exists
    And the event type "Heimspiel" with 1 of "Kuchenbuffet" exists
    And the helper event "Heimspiel Chilis" of the event type "Heimspiel" in 3 days exists
    And "Mia Muster" signed up for "Kuchenbuffet" of the helper event "Heimspiel Chilis"
    And I am logged in with "eltern@example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine nächsten Termine"
    And I go to "/#/my-events"
    Then I should eventually see "Helfer"
    And the calendar marks a day with a helper assignment

  Scenario: Der Coach meldet sich unter «Meine Termine» an und wird separat gezählt
    Given a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Juniorinnen" in the season "Aktuell"
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine nächsten Termine"
    When I go to "/#/my-events"
    Then I should eventually see "Die nächsten Termine"
    And I should eventually see "gegen BC Gegner"
    When I press "Dabei"
    Then I should eventually see "Du bist angemeldet."
    And I should eventually see "1 Coach"

  Scenario: Der Coach sieht, dass ein Elternteil geantwortet hat
    Given a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Juniorinnen" in the season "Aktuell"
    And I am logged in with "eltern@example.org" and "geheimes-pw-1234"
    And I go to "/#/my-events"
    And I should eventually see "gegen BC Gegner"
    And I press "Dabei"
    And I should eventually see "Mia Muster ist angemeldet."
    When I log out
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine nächsten Termine"
    And I open the calendar of the team "Juniorinnen"
    And I should eventually see "geplant"
    And I press "Teilnehmer"
    Then I should eventually see "Antwort von Elternteil Peter Muster"

  Scenario: Antwort über den Link der Erinnerung ohne Anmeldung
    Given the team "Juniorinnen" has a match "Liga 9" in 10 days
    When the reminder job runs
    And I follow the link "Ich komme nicht" of the reminder to "kind@example.org"
    Then I should eventually see "Antwort von Mia Muster"
    When I select "Krank" from "reason"
    And I press "Antwort senden"
    Then I should eventually see "Gespeichert: Du bist abgemeldet."

  Scenario: Der Coach stellt die Erinnerungen des Teams ein
    Given a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Juniorinnen" in the season "Aktuell"
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine nächsten Termine"
    When I open the calendar of the team "Juniorinnen"
    Then I should eventually see "Erinnerungen per Mail"
    When I fill in "reminder-days" with "3, 7"
    And I press "Erinnerungen speichern"
    Then I should eventually see "Erinnerungen gespeichert."

  Scenario: Der Coach meldet eine Spielerin in der Mitgliederliste für einen Zeitraum ab
    Given a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Juniorinnen" in the season "Aktuell"
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    And I should eventually see "Meine nächsten Termine"
    When I open the group "Juniorinnen"
    And I should eventually see "Mia Muster"
    And I click "Abmelden" in the row of "Mia Muster"
    And I enter a period of two weeks for the absence of the player
    And I press "Abmeldung speichern"
    Then I should eventually see "Mia Muster ist abgemeldet."
    And I should eventually see "abwesend"
    And I should eventually see "Ferien"
    When I press "Löschen" in the absence of the player
    And I confirm with "Ja, löschen"
    Then I should eventually see "Abwesenheit gelöscht."
    And I should not see "abwesend"

  Scenario: Die Sportchefin sieht ohne Teamzuordnung die Teams und deren Termine
    Given a coach account "sara@example.org" with the password "geheimes-pw-1234" exists
    And the account "sara@example.org" is a sports manager instead
    And I am logged in with "sara@example.org" and "geheimes-pw-1234"
    And I should eventually see "sara@example.org (Sportchefin)"
    When I open the calendar of the team "Juniorinnen"
    Then I should eventually see "Erinnerungen per Mail"
    And I should eventually see "Termin erstellen"

