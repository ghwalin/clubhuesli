Feature: CashCtrl abgleichen
  Finanzen sieht die Abweichungen und bestätigt sie pro Person.

  Background:
    Given CashCtrl has no contacts
    And a finance account "finanzen@example.org" with the password "geheimes-pw-1234" exists
    And the current season "Aktuell" exists
    And the group "Aktivmitglied" of type "OTHER" exists
    And the person "Mia Muster" is assigned to the group "Aktivmitglied" in the season "Aktuell"
    And I am logged in with "finanzen@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Personen"
    And the dashboard has loaded

  Scenario: Szenarien 1, 2 und 4 – Neue Person mit Kategorie bestätigen
    When I go to "/#/cashctrl"
    Then I should eventually see "1 Person mit Abweichungen"
    And I should see "Mia Muster"
    And I should see "person@example.org"
    When I choose the category "Mitglieder" for "Mia Muster"
    And I click "Bestätigen" in the row of "Mia Muster"
    Then I should eventually see "Keine Abweichungen"
