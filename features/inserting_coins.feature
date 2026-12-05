Feature: Inserting coins
  The machine accepts only its coin set, up to a maximum balance, and reports
  any input it does not recognise (spec 0001, BR-02, BR-16, BR-23).

  @AC-11
  Scenario Outline: An unknown coin is rejected and given back
    When the customer enters "<coin>"
    Then the error "COIN_DENOMINATION_IS_NOT_ACCEPTED" is reported
    And the machine responds "<coin>"
    And the balance is 0

    Examples:
      | coin |
      | 0.01 |
      | 2    |

  @AC-11
  Scenario: A coin of no value is rejected and nothing is given back
    When the customer enters "0"
    Then the error "COIN_VALUE_IS_NOT_POSITIVE" is reported
    And the machine responds nothing
    And the balance is 0

  @AC-14
  Scenario: An unrecognised token is reported and the rest of the sequence runs
    When the customer enters "1, FOO, GET-WATER"
    Then the error "TOKEN_IS_NOT_RECOGNISED" is reported
    And the machine responds "WATER, 0.25, 0.10"

  @AC-17
  Scenario: A coin above the maximum balance is rejected and given back
    Given the customer has entered "1, 1, 1, 1, 0.25, 0.25"
    When the customer enters "1"
    Then the error "MAXIMUM_BALANCE_WOULD_BE_EXCEEDED" is reported
    And the machine responds "1"
    And the balance is 4.50

  @AC-16
  Scenario: A machine with the Euro coin set
    Given the machine "euro"
    When the customer enters "0.50, 0.20, GET-WATER"
    Then the machine responds "WATER, 0.05"
