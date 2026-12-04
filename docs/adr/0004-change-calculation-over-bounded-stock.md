# ADR 0004 — Change calculation over bounded stock

- **Status:** accepted
- **Date:** 2026-12-04

## Context

Change must use the fewest coins **given the coins actually available** and must be found whenever it exists (BR-12). A greedy choice (largest coin first) fails on limited stock: with one 0.25 and three 0.10, 0.30 is only possible as `0.10, 0.10, 0.10`, but greedy takes the 0.25 and gets stuck (AC-07).

Several answers with the same number of coins can exist, and the tests must assert exact coins.

## Decision

1. **`ChangeMaker`** is a domain interface: `makeChangeFor(Money $amount, CoinCollection $availableCoins): ?CoinCollection`. It names the intent; the policy belongs to the implementation. `null` means "no combination exists" (ADR 0002, rule 8).
2. **`FewestCoinsChangeMaker`** solves a **bounded coin change** with dynamic programming:
   - it processes the denominations from the smallest to the largest;
   - for each partial amount it keeps the fewest coins reachable using at most the available count of each denomination;
   - it rebuilds the answer from the most valuable denomination down.

   The cost is `O(amount × Σ min(stock, amount ÷ value))`. At the default limits (change below 5.00, tubes of 50 coins) the worst case stays under 50,000 elementary steps, a few milliseconds.
3. **Tie-break:** among answers with the same number of coins, prefer more coins of the larger denominations. For coins {0.01, 0.02, 0.03} and 0.04 it returns `0.03, 0.01`, not `0.02, 0.02`. The rule is deterministic, so tests can assert exact coins.
4. **The source of change** is the coin tubes plus the inserted dispensable coins (BR-11). The cash box is never a source.
5. **The aggregate verifies the proposal** (AR-08): the change must add up to the amount due and its coins must be available. Otherwise it throws `CannotSellProduct::becauseProposedChangeIsInvalid`. A faulty implementation can never corrupt the state.
6. **Oracle test:** 300 random cases (fixed seed) compare the result with a brute-force search: same existence and same number of coins, and the change adds up and uses only available coins.

## Consequences

- AC-07 and every other greedy dead end are solved.
- The algorithm can be swapped (for example a policy that keeps small coins) without touching the aggregate, because it is passed in as an argument (double dispatch).
- Dynamic programming is harder to read than greedy. The tests (table, AC-07, tie, oracle) document it.

## Alternatives considered

- **Greedy.** Fails AC-07.
- **Backtracking or brute force.** Correct but exponential in the worst case. It is kept as the test oracle.
- **Unbounded coin change.** Assumes unlimited coins, which the tubes do not have.
