# ADR 0003 — Money as integer minor units and configurable coin sets

- **Status:** accepted
- **Date:** 2026-12-04

## Context

The machine adds coins, compares a balance with a price and makes change. Floating-point numbers cannot represent 0.10 exactly, so sums such as `0.10 + 0.25 + 0.65` drift and comparisons fail (BR-01).

The challenge describes coins of 0.05, 0.10, 0.25 and 1, where the 1 is accepted but never given as change. The same machine should be able to run with other coins (for example the Euro) without code changes (BR-03, BR-04).

## Decision

1. **`Money`** is a `final readonly` value object holding a **non-negative integer of minor units**. It has no currency: one machine handles one currency, decided by its configuration. A negative result throws `CannotCreateMoney::becauseAmountIsNegative`.
2. **`Coin`** is a physical coin identified by its value (`Money`). Two coins of the same value are equal.
3. **`Denomination`** pairs a coin with whether it **can be dispensed as change**. Only dispensable denominations have a coin tube; the others always end in the cash box.
4. **`CoinSet`** is the list of accepted denominations, built from configuration. The domain never names a currency. The defaults are:
   - the challenge set: 5, 10 and 25 dispensable, 100 not dispensable;
   - a Euro example: 5, 10, 20, 50, 100 and 200, all dispensable.
5. **`CoinCollection`** is an immutable multiset of coins (count per value), used for the inserted coins, the tubes' stock, the change and the cash box.
6. Formatting money as `0.65` is a presentation concern.

## Consequences

- Arithmetic and comparisons are exact, and tests assert integers.
- A new coin set is configuration only; the Euro sale test (AC-16) runs on the same code.
- Every adapter must convert between the user's notation (`0.25`) and minor units. The console does it in one place, `AmountNotation`, in both directions (VM-3).
- Multi-currency machines would need a currency in `Money`. Nothing in the challenge needs it, so it is left out.
- `Money::describe()` writes amounts with two decimals for messages and logs, so it assumes cents. A currency with another scale (no decimals, or three) would come with the currency in `Money`.

## Alternatives considered

- **`float`.** Inexact; rejected by BR-01.
- **A money library** (for example `moneyphp/money`). Solid, but it brings a vendor dependency into the Core (ADR 0001) and a currency model the machine does not use.
- **Coins as a PHP enum.** Simple, but it hard-codes the coin set and makes the Euro configuration a code change.
