Feature: Returning coins
  As a customer I get back exactly the coins I inserted (spec 0001, BR-06).

  @AC-02
  Scenario: The inserted coins are returned
    When the customer enters "0.10, 0.10, RETURN-COIN"
    Then the machine responds "0.10, 0.10"
    And the balance is 0

  @AC-09
  Scenario: A coin that is never given as change is returned too
    When the customer enters "1, 0.25, RETURN-COIN"
    Then the machine responds "1, 0.25"

  @AC-12
  Scenario: With an empty balance nothing is returned
    When the customer enters "RETURN-COIN"
    Then the machine responds nothing
