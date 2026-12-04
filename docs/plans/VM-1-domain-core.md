---
spec_file: docs/specs/0001-vending-machine.md
key: VM-1
---

# VM-1: Domain core (money, coins, change, the VendingMachine aggregate, events and exceptions)

## Status & Timestamps

- **Created:** 2026-12-04 20:20 · **Executed:** — · **Verified:** —
- **Branch:** feature/VM-1-domain-core · **State:** draft · **Verification evidence:** —

## Revision History

## Table of Contents

1. Description · 2. Relevant Facts · 3. Implementation Nuances · 4. Plan of Action · 5. Implementation Checklist

## Description

Quoted from spec 0001; this text is never edited. This iteration covers the domain side of these rules. The use cases, adapters and acceptance scenarios that drive them arrive in VM-2 and VM-3.

> - **BR-01:** All amounts are handled as integer minor units. Floating-point numbers are never used for money.
> - **BR-02:** The machine accepts only the denominations of its configured coin set. […] Any other input is rejected and the state does not change.
> - **BR-03:** The coin set is configuration, not code. […]
> - **BR-04:** Each denomination states whether it can be dispensed as change. Only dispensable denominations have a coin tube. […] A 1 coin therefore always ends in the cash box.
> - **BR-05:** Each accepted coin is added to the balance. The balance is the sum of the inserted coins.
> - **BR-06:** `RETURN-COIN` returns exactly the coins that were inserted, including any coin that cannot be dispensed as change, and sets the balance to zero. With an empty balance it returns nothing.
> - **BR-07:** The product catalogue is configuration, not code […]
> - **BR-08 … BR-15:** selling rules (sold out, insufficient funds, change from coin tubes plus inserted coins, fewest coins without greedy dead ends, refusal without exact change, atomic sale, dispensing order).
> - **BR-16 … BR-18:** physical limits (maximum balance, slot capacity, coin tube capacity with overflow to the cash box).
> - **BR-19 … BR-21:** service (set counts within capacity, balance untouched; empty and report the cash box; configured initial state).
> - **BR-22:** an operation based on an outdated state is rejected (this iteration only adds the `version` the repositories will check in VM-3).

## Relevant Facts

- ⚠️ **Friction point: CQS inside the aggregate.** The use cases are commands that return nothing, but the handler needs to know what physically left the machine to drive the `Dispenser` port (VM-2). See Q1.
- ⚠️ **Friction point: change can use inserted coins** (BR-11). The settlement order between inserted coins and coin tubes decides what ends in the tubes and what overflows to the cash box. See Q3.
- 🚧 **Boundary risk: input format.** `GET-WATER` and `RETURN-COIN` are console syntax. The domain only knows `Selector('WATER')` and `Coin`, and the parser lives in `Presentation` (VM-3).
- 🚧 **Boundary risk: presets.** The default and Euro coin sets and the product catalogue are configuration (`config/`, VM-3). The domain receives them already built and never names a currency.
- The aggregate must stay serialisable from its state for the repositories (VM-3): it gets a `reconstitute` named constructor with the full state, which records no events.
- Several fewest-coin solutions can exist (for example 0.20 = 0.10 + 0.10 if there are no 0.20 coins). The result must be deterministic, so the tests can assert exact coins. See Q6.

**Questions for the developer (one batch), each with a recommended answer:**

| # | Question | Recommendation |
|---|---|---|
| Q1 | How does the aggregate report what leaves the machine, given that commands return nothing? | `selectProduct()` returns a `Sale` value object (product + change) and `returnCoins()` / `service()` return the coins that leave. CQS is applied at the **use-case** level (the bus): a command handler returns nothing and drives the `Dispenser` with what the aggregate handed out. Domain events carry the same facts for other subscribers. |
| Q2 | How does the aggregate get the change maker? | As a method argument, `selectProduct(Selector $selector, ChangeMaker $changeMaker)` (double dispatch, Vernon). The aggregate holds no service references and stays easy to reconstitute. |
| Q3 | In which order is change paid? | First from the coins inserted in this transaction (they are still in the escrow), then from the coin tubes. The remaining inserted coins go to their tube if there is room, otherwise to the cash box. |
| Q4 | Do domain events carry a timestamp? | No. Events carry business facts only. Metadata such as time or IDs is added by the event bus envelope (VM-2), which keeps the domain free of a clock and the tests deterministic. |
| Q5 | Selector value | `Selector('WATER')`. The `GET-` prefix is console syntax, mapped in `Presentation`. |
| Q6 | Tie-break between equally short change combinations | Prefer larger denominations first. It is deterministic, and it keeps the small coins, which are the scarcest for future change. |

## Implementation Nuances

(Filled in with the developer's answers to Q1–Q6.)

## Plan of Action

Namespace root: `App\Core\Component\Vending\Domain` (abbreviated `Domain\` below).

### SharedKernel (`App\Core\SharedKernel`)
- `AggregateRoot`: records domain events and releases them with `pullDomainEvents()`.
- `DomainEvent`: marker interface.

### Domain: money and coins
- `Money\Money`: `final readonly`, non-negative integer minor units. Operations: `add`, `subtract`, `isGreaterThan`, `isLessThan`, `equals`, `isZero`, `minorUnits`. Negative results throw `CannotCreateMoney::becauseAmountIsNegative`.
- `Coin\Coin`: a physical coin identified by its positive value (`Money`). Equality by value.
- `Coin\Denomination`: a `Coin` plus `isDispensableAsChange`.
- `Coin\CoinSet`: the accepted denominations. Methods: `accepts(Coin)`, `isDispensableAsChange(Coin)`, `dispensableCoins()`. It rejects empty or duplicate definitions.
- `Coin\CoinCollection`: an immutable multiset of coins. Methods: `with`, `withAll`, `without(CoinCollection)`, `total(): Money`, `count`, `countOf(Coin)`, `isEmpty`, `inDescendingValue(): list<Coin>`.

### Domain: products
- `Product\Selector`: a non-empty, upper-case code (`WATER`).
- `Product\Product`: a name and a positive price.
- `Product\Slot`: a product, a quantity and a capacity. `withQuantity` respects the capacity; `withOneUnitLess` refuses when empty.
- `Product\Inventory`: the slots by selector. Methods: `slotFor(Selector)` (throws for an unknown selector), `with(Slot)`.

### Domain: cash handling
- `Cash\CoinTube`: a dispensable denomination, a count and a capacity. Methods: `roomLeft`, `withCount`, `withCoinsAdded`, `withCoinsRemoved`.
- `Cash\CoinTubes`: the tubes by denomination. Methods: `availableCoins(): CoinCollection`, `withdraw(CoinCollection)`, `deposit(CoinCollection): CoinDeposit` (the updated tubes plus the overflow).
- `Cash\CashBox`: the collected coins. Methods: `withCoins`, `collected(): CoinCollection`, `emptied()`.

### Domain: change
- `Change\ChangeMaker` (interface): `findFewestCoinsFor(Money $amount, CoinCollection $availableCoins): ?CoinCollection`. It returns `null` when no combination exists (ADR 0002, rule 8).
- `Change\FewestCoinsChangeMaker`: an exact search over bounded stock (dynamic programming over amount × denomination with limited counts). Tie-break as in Q6.

### Domain: the aggregate
- `Machine\MachineId`: a non-empty string identity.
- `Machine\VendingMachine` (`AggregateRoot`):
  - **State**: `MachineId`, `CoinSet`, `Inventory`, `CoinTubes`, `CashBox`, the inserted coins (`CoinCollection`), the maximum balance (`Money`) and `version` (int).
  - `install(MachineId, CoinSet, Inventory, CoinTubes, Money $maximumBalance)`: a new machine with an empty cash box and version 0.
  - `reconstitute(...)`: the full state including the version; records no events.
  - `insertCoin(Coin)`: BR-02, BR-05, BR-16. Records `CoinInserted`.
  - `returnCoins(): CoinCollection`: BR-06. Records `CoinsReturned` when the balance is not empty.
  - `selectProduct(Selector, ChangeMaker): Sale`: BR-08 to BR-15, BR-18. Validates everything first, then settles. Records `ProductVended`.
  - `service(array<string,int> $unitsBySelector, array<int,int> $coinsByDenomination): CoinCollection`: BR-19, BR-20. Validates every capacity first, then sets the counts and returns the collected cash box. Records `MachineServiced`.
  - Read accessors for queries and repositories: `id()`, `balance()`, `insertedCoins()`, `inventory()`, `coinTubes()`, `cashBox()`, `version()`.
- `Machine\Sale`: `final readonly`, a `Product` plus the change (`CoinCollection`); the dispensing order follows BR-15.

### Domain: events (`Event\`)
- `CoinInserted(MachineId, Coin, Money $balance)`, `CoinsReturned(MachineId, CoinCollection)`, `ProductVended(MachineId, Selector, Money $price, CoinCollection $change)`, `MachineServiced(MachineId, CoinCollection $collectedCash)`.

### Domain: exceptions (`Exception\`, ADR 0002)
- `VendingMachineException` (abstract, extends `\DomainException`, `errorCode()`).
- `CannotCreateMoney::becauseAmountIsNegative`.
- `CannotCreateCoin::becauseValueIsNotPositive`.
- `CannotDefineCoinSet::becauseItIsEmpty | becauseDenominationIsRepeated`.
- `CannotCreateSelector::becauseItIsEmpty`.
- `CannotCreateProduct::becausePriceIsNotPositive`.
- `CannotInsertCoin::becauseDenominationIsNotAccepted | becauseMaximumBalanceWouldBeExceeded`.
- `CannotSellProduct::becauseSelectorIsUnknown | becauseProductIsSoldOut | becauseFundsAreInsufficient | becauseExactChangeIsUnavailable`.
- `CannotServiceMachine::becauseSelectorIsUnknown | becauseDenominationHasNoCoinTube | becauseSlotCapacityWouldBeExceeded | becauseCoinTubeCapacityWouldBeExceeded`.

### Tests (`tests/Unit/Core/Component/Vending/Domain`, mirroring `src/`)
- A unit test per value object and collection.
- `FewestCoinsChangeMakerTest`:
  - a table of cases;
  - the explicit greedy dead end (AC-07);
  - a seeded **oracle test** against an exhaustive search on small random stocks: same existence, same minimum count.
- `VendingMachineTest`: one test (or data set) per business rule, named after the behaviour and referencing `BR-nn` in its data-set name.
- A shared `VendingMachineMother` test helper builds the default coin set (0.05, 0.10, 0.25 dispensable; 1 not), the catalogue and the default limits.

### Documentation
- ADR 0003: money as integer minor units and configurable coin sets.
- ADR 0004: change calculation over bounded stock (fewest coins, deterministic tie-break, oracle test).
- ADR 0005: domain events, and why they exist before having many subscribers.

### Design decisions
- **The aggregate holds no services.** The `ChangeMaker` is passed in (Q2), so the aggregate stays a pure state machine that is trivial to reconstitute.
- **Validate, then mutate** (ADR 0002): every refusal leaves the aggregate untouched, which the tests assert by comparing state before and after.
- **Coin tubes and cash box are separate concepts** (BR-04, BR-11, BR-18): only tubes pay change.
- **The `version` is state only in VM-1.** The check happens in the repositories (VM-3).

### Follow-ups (not this PR)
- VM-2: buses, handlers, `Dispenser` port, event publication after save.
- VM-3: configuration presets (default and Euro), repositories with the version check, console adapter and Behat scenarios.

## Implementation Checklist

Each `DOM` item is built red → green (→ refactor), one commit per step.

### Pre-Flight (PRE)
- [ ] PRE-01 Answers to Q1–Q6 recorded in Implementation Nuances
- [ ] PRE-02 Architecture review done and its findings triaged
- [ ] PRE-03 Plan approved (Revision 1)

### Domain (DOM)
- [ ] DOM-01 `AggregateRoot` and `DomainEvent` (SharedKernel)
- [ ] DOM-02 `Money` (BR-01)
- [ ] DOM-03 `Coin`, `Denomination` and `CoinSet` (BR-02, BR-03, BR-04)
- [ ] DOM-04 `CoinCollection`
- [ ] DOM-05 `Selector`, `Product`, `Slot` and `Inventory` (BR-07, BR-17)
- [ ] DOM-06 `CoinTube`, `CoinTubes` and `CashBox` (BR-18)
- [ ] DOM-07 `FewestCoinsChangeMaker`: table, greedy dead end (AC-07) and oracle (BR-12)
- [ ] DOM-08 `VendingMachine::install`, `reconstitute` and `insertCoin` (BR-02, BR-05, BR-16)
- [ ] DOM-09 `returnCoins` (BR-06)
- [ ] DOM-10 `selectProduct` refusals with an untouched state (BR-08, BR-09, BR-13)
- [ ] DOM-11 `selectProduct` success: change from inserted coins and tubes, settlement with overflow to the cash box, dispensing order (BR-10, BR-11, BR-12, BR-14, BR-15, BR-18)
- [ ] DOM-12 `service` (BR-19, BR-20, BR-21 initial state through `install`)
- [ ] DOM-13 Domain events recorded by every operation
- [ ] DOM-14 `version` in the state and in `reconstitute` (prepares BR-22)

### Documentation (DOC)
- [ ] DOC-01 ADR 0003, ADR 0004 and ADR 0005

### Verification & Closure (VER)
- [ ] VER-01 `make qa` green in CI on the pull request
- [ ] VER-02 Pull request review resolved and merged with `--no-ff`

### Definition of Done (DOD)
- [ ] DOD-01 Every BR in this iteration's scope has at least one unit test that names it
- [ ] DOD-02 AC-07 is covered by an explicit unit test
