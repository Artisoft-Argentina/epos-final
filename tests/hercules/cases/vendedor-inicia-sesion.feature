Feature: Acceso del vendedor
  Scenario: El vendedor inicia sesión y ve su panel
    Given I open "/login"
    When I enter "{{email}}" in the email field
    And I enter "{{password}}" in the password field
    And I click the login button
    Then I should be redirected away from the login page
    And I should see the menu item "Ventas" in the sidebar
