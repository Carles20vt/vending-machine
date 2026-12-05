Feature: Concurrent operations
  An operation based on an outdated state is rejected (spec 0001, BR-22).

  Deviation: one console process cannot run two operations at the same time,
  so this scenario drives two repositories on the same stored machine. The
  handler side is covered by the integration tests.

  @AC-15
  Scenario: The second of two operations loaded from the same version is rejected
    Given two operations have loaded the machine
    When both operations save it
    Then the second save is rejected with "MACHINE_WAS_MODIFIED_CONCURRENTLY"
