Feature: Rolle Finanzen
  Finanzen liest Name, Adresse, E-Mail-Adresse und Gruppen aller Personen und ändert nichts.

  Background:
    Given a finance account "finanzen@example.org" with the password "geheimes-pw-1234" exists
    And the current season "Aktuell" exists
    And the group "Aktivmitglied" of type "OTHER" exists
    And the person "Mia Muster" is assigned to the group "Aktivmitglied" in the season "Aktuell"
    And I am logged in with "finanzen@example.org" and "geheimes-pw-1234"
    Then I should eventually see "Personen"
    And the dashboard has loaded

  Scenario: Szenarien 2 und 3 – Liste und Ansicht ohne weitere Personalien
    When I go to "/#/contacts"
    Then I should eventually see "Mia Muster"
    And I should see "Aktivmitglied"
    And I should not see "Telefon"
    And I should not see "Neue Person"
    When I follow "Mia Muster"
    Then I should eventually see "Zurück zur Liste"
    And I should see "Aktivmitglied"
    And I should not see "Geburtsdatum"
    And I should not see "Speichern"
