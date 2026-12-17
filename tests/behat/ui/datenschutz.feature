Feature: Datenschutzerklärung
  Die Datenschutzerklärung ist ohne Anmeldung lesbar und von der Registrierung aus verlinkt.

  Scenario: Die Erklärung samt Anhang für Helferinnen und Helfer ist ohne Anmeldung erreichbar
    When I go to "/#/datenschutz"
    Then I should eventually see "1. Grundsatz"
    And I should see "geschaeftsstelle@chilis.ch"
    And I should see "Anhang: Helferinnen und Helfer in der Clubadmin-Anwendung"
    And I should see "24 Monate"

  Scenario: Die Registrierung verlinkt die Erklärung (in einem neuen Tab, damit die Eingaben bleiben)
    When I go to "/#/registrieren"
    Then I should eventually see "Datenschutzerklärung gelesen"
