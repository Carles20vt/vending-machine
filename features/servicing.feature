Feature: Servicing the machine
  The service person sets the stock and the coin tubes and collects the cash
  box (spec 0001, BR-17, BR-19, BR-20).

  @AC-10
  Scenario: A service sets the counts, collects the cash box and keeps the balance
    Given the cash box holds the coins "1, 0.25"
    And the customer has entered "0.10"
    When the service person enters "SERVICE WATER=5 JUICE=7 SODA=0 0.25=20 0.10=15 0.05=0"
    Then the machine responds "1, 0.25"
    And WATER has 5 units
    And JUICE has 7 units
    And SODA has 0 units
    And the 0.25 tube holds 20 coins
    And the 0.05 tube holds 0 coins
    And the cash box is empty
    And the balance is 0.10

  @AC-19
  Scenario: A count above the slot capacity is refused and nothing changes
    When the service person enters "SERVICE WATER=11"
    Then the error "SLOT_QUANTITY_EXCEEDS_CAPACITY" is reported
    And WATER has 10 units
