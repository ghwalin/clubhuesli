Feature: Konto per Einladung im Browser
  Eine Person wird erfasst, erhält einen Einladungslink und legt damit ihr Passwort selbst an.

  Scenario: Szenarien 1 und 2 – Person erfassen, Link weitergeben, Passwort anlegen
    Given I am logged in as admin
    When I open the form for a new person
    And I fill in "firstName" with "Nina"
    And I fill in "lastName" with "Neu"
    And I fill in "email" with "nina@neu.example.org"
    And I press "Speichern"
    Then I should eventually see "Einladungslink"
    And I should see "Link kopieren"
    When I remember the invitation link
    And I log out
    And I open the remembered invitation link
    Then I should eventually see "Konto aktivieren"
    And the address does not contain the token
    When I fill in "invitation-password" with "geheimes-pw-4321"
    And I fill in "invitation-repeat" with "geheimes-pw-4321"
    And I press "Passwort speichern und anmelden"
    Then I should eventually see "Passkey einrichten"
    When I press "Später einrichten"
    Then I should eventually see "Meine Termine"
    And I should not see "(Basiszugang)"
    When I log out
    And I am logged in with "nina@neu.example.org" and "geheimes-pw-4321"
    Then I should eventually be logged in

  Scenario: Szenario 3 – Abweichende Wiederholung wird am Feld gemeldet
    Given I am logged in as admin
    When I open the form for a new person
    And I fill in "firstName" with "Nina"
    And I fill in "lastName" with "Neu"
    And I fill in "email" with "nina@neu.example.org"
    And I press "Speichern"
    And I remember the invitation link
    And I log out
    And I open the remembered invitation link
    And I fill in "invitation-password" with "geheimes-pw-4321"
    And I fill in "invitation-repeat" with "geheimes-pw-0000"
    And I press "Passwort speichern und anmelden"
    Then I should eventually see "Die Passwörter stimmen nicht überein"
    When I fill in "invitation-repeat" with "geheimes-pw-4321"
    And I press "Passwort speichern und anmelden"
    Then I should eventually see "Passkey einrichten"
    When I press "Später einrichten"
    Then I should eventually see "Meine Termine"

  Scenario: Szenario 5 – Ein verwendeter Link führt zur Anmeldung
    Given I am logged in as admin
    When I open the form for a new person
    And I fill in "firstName" with "Nina"
    And I fill in "lastName" with "Neu"
    And I fill in "email" with "nina@neu.example.org"
    And I press "Speichern"
    And I remember the invitation link
    And I log out
    And I open the remembered invitation link
    And I fill in "invitation-password" with "geheimes-pw-4321"
    And I fill in "invitation-repeat" with "geheimes-pw-4321"
    And I press "Passwort speichern und anmelden"
    Then I should eventually see "Passkey einrichten"
    When I press "Später einrichten"
    And I should eventually see "Meine Termine"
    And I open the remembered invitation link
    Then I should eventually see "bereits verwendet"
    And I should see "Anmelden"

  Scenario: Szenario 4 – Ein abgelaufener Link wird mit Hinweis abgelehnt
    Given I am logged in as admin
    When I open the form for a new person
    And I fill in "firstName" with "Nina"
    And I fill in "lastName" with "Neu"
    And I fill in "email" with "nina@neu.example.org"
    And I press "Speichern"
    And I remember the invitation link
    And I log out
    And the invitation of "Nina Neu" has expired
    And I open the remembered invitation link
    Then I should eventually see "Dieser Einladungslink ist abgelaufen"
    And I should not see "Passwort speichern und anmelden"

  Scenario: Szenario 6 – Ein neuer Link macht den alten ungültig
    Given I am logged in as admin
    When I open the form for a new person
    And I fill in "firstName" with "Nina"
    And I fill in "lastName" with "Neu"
    And I fill in "email" with "nina@neu.example.org"
    And I press "Speichern"
    And I remember the invitation link
    And I press "Neuen Einladungslink erzeugen"
    And I should eventually see "Neuer Einladungslink erzeugt"
    And I log out
    And I open the remembered invitation link
    Then I should eventually see "Dieser Einladungslink ist ungültig"

  Scenario: Szenario 7 – Ein Trainer erfasst eine Person und sieht den Link
    Given the current season "Aktuell" exists
    And the group "Damen 1" of type TEAM exists
    And a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Damen 1" in the season "Aktuell"
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Meine Teams"
    And the navigation offers "Meine Teams"
    And the navigation offers "Spielerin erfassen"
    And the navigation does not offer "Saisons"
    When I open the form for a new person
    Then I should eventually see "Neue Person"
    When I fill in "firstName" with "Nina"
    And I fill in "lastName" with "Neu"
    And I fill in "birthDate" with "2005-04-12"
    And I select "Damen 1" from "teamId"
    And I select "Keine Lizenz" from "licenseType"
    And I fill in "email" with "nina@neu.example.org"
    And I press "Speichern"
    Then I should eventually see "Nina Neu wurde erfasst"
    And I should see "Link kopieren"
    And I should see "Weitere Person erfassen"
    When I remember the invitation link
    And I log out
    And I open the remembered invitation link
    And I fill in "invitation-password" with "geheimes-pw-4321"
    And I fill in "invitation-repeat" with "geheimes-pw-4321"
    And I press "Passwort speichern und anmelden"
    Then I should eventually see "Passkey einrichten"
    When I press "Später einrichten"
    Then I should eventually see "Meine Termine"

  Scenario: Ein Trainer landet auf dem Dashboard und bearbeitet Personen seines Teams
    Given the current season "Aktuell" exists
    And the group "Damen 1" of type TEAM exists
    And a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Damen 1" in the season "Aktuell"
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Meine nächsten Termine"
    And the navigation does not offer "Meine Personen"
    When I follow "Meine Teams"
    Then I should eventually see "Bearbeiten"
    And I should not see "Zu meinen Teams"
    When I follow "Bearbeiten"
    Then I should eventually see "Zurück zum Team"
    And I should not see "AHV-Nummer"
    And I should not see "Löschen"
    When I fill in "phone" with "079 123 45 67"
    And I press "Speichern"
    Then I should eventually see "Gespeichert."
    And I should eventually see "Mitglieder"

  Scenario: Szenario 14 – Einladung per E-Mail senden, der Link bleibt sichtbar
    Given I am logged in as admin
    When I open the form for a new person
    And I fill in "firstName" with "Nina"
    And I fill in "lastName" with "Neu"
    And I fill in "email" with "nina@neu.example.org"
    And I press "Speichern"
    Then I should eventually see "Einladung per E-Mail senden"
    When I press "Einladung per E-Mail senden"
    Then I should eventually see "Einladung an nina@neu.example.org vorgemerkt"
    And I should see "Link kopieren"
    When I remember the invitation link
    And I log out
    And I open the confirmation link from the mail to "nina@neu.example.org" as invitation
    Then I should eventually see "Konto aktivieren"

  Scenario: Ein Trainer erfasst eine minderjährige Spielerin samt Erziehungsberechtigten
    Given the current season "Aktuell" exists
    And the group "Damen 1" of type TEAM exists
    And a coach account "cora@example.org" with the password "geheimes-pw-1234" exists
    And the coach is assigned to the team "Damen 1" in the season "Aktuell"
    And I am logged in with "cora@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Meine Teams"
    When I open the form for a new person
    Then I should eventually see "Neue Person"
    And I should not see "Die Spielerin ist minderjährig"
    When I fill in "firstName" with "Lea"
    And I fill in "lastName" with "Klein"
    And I fill in "birthDate" with "2020-04-12"
    Then I should eventually see "Die Spielerin ist minderjährig"
    And I should see "Diese Angaben werden nach dem Speichern nicht mehr angezeigt"
    When I fill in "ahvNumber" with "756.1234.5678.97"
    When I select "Damen 1" from "teamId"
    And I select "Keine Lizenz" from "licenseType"
    And I fill in "guardian-0-firstName" with "Petra"
    And I fill in "guardian-0-lastName" with "Klein"
    And I press "Speichern"
    Then I should eventually see "Erziehungsberechtigte: Bitte E-Mail-Adresse erfassen"
    When I fill in "guardian-0-email" with "petra@klein.example.org"
    And I press "Speichern"
    Then I should eventually see "Lea Klein wurde erfasst"
    And I should see "Gib diesen Link an Petra Klein weiter"
    When I press "Einladung per E-Mail senden"
    Then I should eventually see "Einladung an petra@klein.example.org vorgemerkt"
    When I open the form of the person "Lea Klein"
    Then I should eventually see "Bereits erfasst: Petra Klein"
    And I should not see "AHV-Nummer"
    When I fill in "guardian-0-firstName" with "Paul"
    And I fill in "guardian-0-lastName" with "Klein"
    And I fill in "guardian-0-email" with "paul@klein.example.org"
    And I press "Speichern"
    Then I should eventually see "Lea Klein wurde gespeichert"
    And I should see "Gib diesen Link an Paul Klein weiter"
