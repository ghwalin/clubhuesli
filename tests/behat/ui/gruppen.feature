Feature: Gruppen im Browser
  Dialoge und Ansichten, die nur im Browser geprüft werden können
  (Story «Gruppenzuordnung löschen» Szenarien 1 und 3, «Gruppenhierarchie anzeigen» Szenarien 2 und 4).

  Background:
    Given the current season "Aktuell" exists
    And the group "Funktionäre" of type "FUNCTIONARY" exists
    And the person "Anna Muster" is assigned to the group "Funktionäre" in the season "Aktuell"
    And I am logged in as admin

  Scenario: Löschen – Szenario 1: Warnung vor dem Löschen einer Zuordnung
    When I open the group "Funktionäre"
    And I click "Löschen" in the row of "Anna Muster"
    Then I should eventually see "Zuordnungen sollten nur gelöscht werden, wenn sie fehlerhaft erfasst wurden"
    And I should see "Wirklich löschen?"
    And the confirmation offers "Abbrechen"
    And the confirmation offers "Ja, löschen"

  Scenario: Löschen – Szenario 3: Löschen abbrechen
    When I open the group "Funktionäre"
    And I click "Löschen" in the row of "Anna Muster"
    And I confirm with "Abbrechen"
    Then I should eventually see "Anna Muster"
    And I should not see "Wirklich löschen?"

  Scenario: Löschen – Szenario 2: Löschen bestätigen
    When I open the group "Funktionäre"
    And I click "Löschen" in the row of "Anna Muster"
    And I confirm with "Ja, löschen"
    Then I should eventually see "Keine Mitglieder in dieser Saison"

  Scenario: Gruppenhierarchie – Szenario 2 und 4: Baumansicht mit Untergruppen und Wurzelgruppe
    Given the group "Webmaster" of type "FUNCTIONARY" exists
    And the group "Vorstand" of type "FUNCTIONARY" exists
    And the group "Förderverein" of type "OTHER" exists
    And the group "Webmaster" is a subgroup of "Funktionäre"
    And the group "Webmaster" is a subgroup of "Vorstand"
    When I go to "/#/groups"
    And I should eventually see "Funktionäre"
    And I select "Baum" from "Ansicht"
    Then I should eventually see "Förderverein"
    And the tree shows "Webmaster" below "Funktionäre"
    And the tree shows "Webmaster" below "Vorstand"
    And the tree shows "Förderverein" as a root group

  Scenario: Gruppe löschen – Szenario 6: Inaktive Gruppe nach Rückfrage löschen
    Given the group "Ausgedient" of type "OTHER" exists
    And the group "Ausgedient" is inactive
    When I open the group "Ausgedient"
    And I press "Gruppe löschen"
    And I confirm with "Ja, löschen"
    Then I should eventually see "Gruppe gelöscht."
    And I should not see "Ausgedient"
