Feature: Buying a product
  As a customer I insert coins and press a product button, and I get the
  product followed by my change (spec 0001, BR-08 to BR-15).

  @AC-01
  Scenario: Exact payment returns no change
    When the customer enters "1, 0.25, 0.25, GET-SODA"
    Then the machine responds "SODA"

  @AC-03
  Scenario: The change is returned after the product
    When the customer enters "1, GET-WATER"
    Then the machine responds "WATER, 0.25, 0.10"

  @AC-04
  Scenario: A sold-out product is refused and the balance is kept
    Given the service person has entered "SERVICE JUICE=0"
    When the customer enters "1, GET-JUICE"
    Then the error "PRODUCT_IS_SOLD_OUT" is reported
    And the machine responds nothing
    And the balance is 1.00

  @AC-05
  Scenario: Insufficient funds are refused and the balance is kept
    Given the customer has entered "0.25, 0.25"
    When the customer enters "GET-WATER"
    Then the error "FUNDS_ARE_INSUFFICIENT" is reported
    And the balance is 0.50

  @AC-06
  Scenario: A sale without exact change is refused
    Given the service person has entered "SERVICE 0.25=0 0.10=0 0.05=0"
    When the customer enters "1, GET-WATER"
    Then the error "EXACT_CHANGE_IS_UNAVAILABLE" is reported
    And the machine responds nothing
    And WATER has 10 units
    And the balance is 1.00

  @AC-07
  Scenario: The change avoids the greedy dead end
    Given the service person has entered "SERVICE 0.25=1 0.10=3 0.05=0"
    When the customer enters "1, 0.10, 0.10, 0.10, GET-JUICE"
    Then the machine responds "JUICE, 0.10, 0.10, 0.10"

  @AC-08
  Scenario: An inserted coin is given back as change
    Given the service person has entered "SERVICE 0.25=0 0.10=0 0.05=0"
    When the customer enters "1, 0.10, GET-JUICE"
    Then the machine responds "JUICE, 0.10"

  @AC-13
  Scenario: A sale settles the stock, the tubes and the cash box
    When the customer enters "1, GET-WATER"
    Then WATER has 9 units
    And the 0.25 tube holds 9 coins
    And the 0.10 tube holds 9 coins
    And the cash box holds "1"
    And the balance is 0

  @AC-18
  Scenario: Inserted coins that do not fit in a full tube go to the cash box
    Given the service person has entered "SERVICE 0.25=50"
    When the customer enters "0.25, 0.25, 0.25, GET-WATER"
    Then the machine responds "WATER, 0.10"
    And the 0.25 tube holds 50 coins
    And the cash box holds "0.25, 0.25, 0.25"

  @AC-20
  Scenario: Coins in the cash box are never used as change
    Given the service person has entered "SERVICE 0.25=0 0.10=0 0.05=0"
    And the cash box holds the coins "0.10, 0.25"
    When the customer enters "1, GET-WATER"
    Then the error "EXACT_CHANGE_IS_UNAVAILABLE" is reported
    And the machine responds nothing
