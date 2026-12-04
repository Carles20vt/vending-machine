---
spec_file: docs/specs/0001-vending-machine.md
key: VM-1
---

# VM-1: Domain core (money, coins, change, the VendingMachine aggregate, events and exceptions)

## Status & Timestamps

- **Created:** 2026-12-04 20:20 · **Executed:** 2026-12-04 20:50 · **Verified:** 2026-12-04 23:18
- **Branch:** feature/VM-1-domain-core · **State:** complete · **Verification evidence:** 132 unit tests green, PHPStan max, Deptrac and coding style clean; CI "Quality gates" green on PR #2

## Revision History

### Revision 1 — 2026-12-04 20:31

- **Requested:** answers to Q1–Q6 and the architecture review (APPROVE WITH CHANGES, 0 🛑 · 7 ⚠️ · 7 💡). All findings AR-01 to AR-14 accepted.
- **Result:**
  - Q1 changes to strict CQS (AR-01): aggregate commands return nothing, and domain events drive the `Dispenser` through an application subscriber (VM-2).
  - `service()` takes a `ServiceInstructions` value object (AR-02).
  - `install` validates the coin tubes against the coin set (AR-03).
  - The settlement is specified per denomination (AR-04).
  - Every internal guard gets a named exception (AR-05).
  - The repository owns the version (AR-06).
  - The repository interface and its exceptions move into this iteration and into the Domain (AR-07).
  - The proposed change is verified (AR-08); the tie-break is corrected and tested (AR-09).
  - Euro coin set unit test (AR-10); the port is renamed to `makeChangeFor` (AR-11).
  - Strict `MachineId` and `Selector` formats (AR-12); refusal order fixed (AR-13).
  - `InstallMachine` command planned for VM-2 (AR-14).
  - Plan approved.

### Revision 2 — 2026-12-04 21:20

- **Requested:** pull request review (APPROVE WITH CHANGES, 0 🛑 · 2 ⚠️ · 5 💡). All findings PRR-01 to PRR-07 accepted by the developer.
- **Result:**
  - `reconstitute` checks the stored state (PRR-01).
  - Negative service counts name their slot or coin; ADR 0002 and the conventions document `context()` (PRR-02).
  - One error code per reason, without an action prefix (PRR-03).
  - `CoinTubes::with` only replaces existing tubes (PRR-04); `CoinCollection::ofCount` refuses negative counts (PRR-05).
  - ADR 0004 cost figures and the plan names match the code (PRR-06).
  - Test groups match what each test proves (PRR-07).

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

- **Q1 → strict CQS (revised after AR-01).** Aggregate commands (`insertCoin`, `returnCoins`, `selectProduct`, `service`) return nothing. What leaves the machine is recorded in the domain events:
  - `ProductVended` carries the product and the change;
  - `CoinsReturned` carries the coins;
  - `MachineServiced` carries the collected cash.

  In VM-2 an application subscriber reacts to them and drives the `Dispenser` port, **after** the state is saved. A sale that fails to save (for example on a concurrency conflict) dispenses nothing.
- **Q2 → agreed.** `selectProduct(Selector $selector, ChangeMaker $changeMaker)`. The aggregate verifies the proposed change (AR-08).
- **Q3 → agreed, specified per denomination (AR-04):**
  1. the change search runs over the coin tubes plus the inserted **dispensable** coins;
  2. the coins kept are the inserted coins minus the change, netted per denomination;
  3. the change is withdrawn from the tubes only for what the inserted coins do not cover;
  4. each kept coin goes to its tube while there is room, the rest to the cash box;
  5. non-dispensable coins (the 1) always go to the cash box.
- **Q4 → agreed.** No timestamps in events. ADR 0005 records Vernon's `occurredOn` and a Clock port as the alternative not taken.
- **Q5 → agreed.** `Selector('WATER')`, format `^[A-Z][A-Z0-9_]*$` (AR-12).
- **Q6 → agreed rule, corrected rationale (AR-09).** When several combinations have the same number of coins, prefer larger denominations first. It is deterministic, so tests can assert exact coins. Tested with a real tie: coin set {0.01, 0.02, 0.03}, amount 0.04, expect `0.03, 0.01` (not `0.02, 0.02`).
- **Refusal order of `selectProduct` (AR-13):** unknown selector → sold out → insufficient funds → exact change unavailable.
- **Version (AR-06):** the aggregate carries the version it was loaded at. The repository compares it with the stored one on save, rejects a mismatch and stores the next version. Every use case loads, modifies and saves, so the instance is not reused after a save. The in-memory repository stores copies, never the shared instance, so the conflict test (AC-15) is meaningful.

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
- `Coin\CoinCollection`: an immutable multiset of coins. Methods: `with`, `withAll`, `without(CoinCollection)` (throws `CannotRemoveCoins::becauseTheyAreNotInTheCollection`), `total(): Money`, `count`, `countOf(Coin)`, `isEmpty`, `contains(CoinCollection)`, `inDescendingValue(): list<Coin>`.

### Domain: products
- `Product\Selector`: a code matching `^[A-Z][A-Z0-9_]*$` (`WATER`). Otherwise it throws `CannotCreateSelector::becauseFormatIsInvalid`.
- `Product\Product`: a non-empty name and a positive price.
- `Product\Slot`: a selector, a product, a quantity and a capacity. Invalid values throw `CannotCreateSlot::becauseQuantityIsNegative | becauseQuantityExceedsCapacity | becauseCapacityIsNotPositive`. Methods: `withQuantity`, `withOneUnitLess`, `isEmpty`.
- `Product\Inventory`: the slots by selector. Methods: `findSlotFor(Selector): ?Slot` (the caller decides the exception), `with(Slot)`. Repeated selectors throw `CannotDefineInventory::becauseSelectorIsRepeated`.

### Domain: cash handling
- `Cash\CoinTube`: a coin, a count and a capacity. Invalid values throw `CannotCreateCoinTube::becauseCountIsNegative | becauseCountExceedsCapacity | becauseCapacityIsNotPositive`. Methods: `roomLeft`, `withCount`.
- `Cash\CoinTubes`: the tubes by coin. Methods: `findTubeFor(Coin): ?CoinTube`, `availableCoins(): CoinCollection`, `withdraw(CoinCollection)`, `deposit(CoinCollection): CoinDeposit`, `with(CoinTube)` (replaces an existing tube; an unknown coin throws `CannotReplaceCoinTube::becauseCoinHasNoTube`, PRR-04).
- `Cash\CoinDeposit`: `final readonly`, the updated `CoinTubes` plus the `CoinCollection` that did not fit (the overflow).
- `Cash\CashBox`: the collected coins. Methods: `withCoins`, `coins(): CoinCollection`, `emptied()`.

### Domain: change
- `Change\ChangeMaker` (interface): `makeChangeFor(Money $amount, CoinCollection $availableCoins): ?CoinCollection` (AR-11: the port names the intent, the policy belongs to the implementation). It returns `null` when no combination exists (ADR 0002, rule 8).
- `Change\FewestCoinsChangeMaker`: an exact search over bounded stock (dynamic programming over amount × denomination with limited counts). Tie-break as in Q6.

### Domain: the aggregate
- `Machine\MachineId`: matches `^[a-z0-9][a-z0-9-]{0,63}$`, because it becomes a file name or storage key in VM-3 (AR-12). Otherwise it throws `CannotCreateMachineId::becauseFormatIsInvalid`.
- `Machine\ServiceInstructions`: `final readonly`, the units by `Selector` and the coins by `Coin` to set. `withUnits(Selector, int)` and `withCoins(Coin, int)`; negative counts throw `CannotServiceMachine::becauseUnitsAreNegative | becauseCoinCountIsNegative` (PRR-02). The aggregate reads them through `unitsBySelector()` and `coinCountsByCoin()`. Slots and tubes not mentioned keep their count (AR-02).
- `Machine\VendingMachineRepository` (interface, AR-07): `get(MachineId): VendingMachine` (throws `CannotFindMachine::becauseItDoesNotExist`) and `save(VendingMachine): void` (throws `CannotSaveMachine::becauseItWasModifiedConcurrently`).
- `Machine\VendingMachine` (`AggregateRoot`):
  - **State**: `MachineId`, `CoinSet`, `Inventory`, `CoinTubes`, `CashBox`, the inserted coins (`CoinCollection`), the maximum balance (`Money`) and `version` (int).
  - `install(MachineId, CoinSet, Inventory, CoinTubes, Money $maximumBalance)`: a new machine with an empty cash box and version 0. It refuses (AR-03) when a dispensable coin has no tube, a tube exists for a coin that is not dispensable, or the maximum balance is not positive (`CannotInstallMachine::because…`).
  - `reconstitute(...)`: the full state including the version; records no events. It checks the same configuration rules as `install`, plus inserted coins in the coin set, balance within the maximum and a non-negative version (`CannotReconstituteMachine::because…`, PRR-01).
  - `insertCoin(Coin)`: BR-02, BR-05, BR-16. Records `CoinInserted`.
  - `returnCoins(): void`: BR-06. Records `CoinsReturned` when the balance is not empty.
  - `selectProduct(Selector, ChangeMaker): void`: BR-08 to BR-15, BR-18. Validates everything first in the order of AR-13, verifies the proposed change (AR-08: it adds up to the change due and its coins are available, otherwise `CannotSellProduct::becauseProposedChangeIsInvalid`), then settles as in Q3. Records `ProductVended` with the change in dispensing order (BR-15).
  - `service(ServiceInstructions): void`: BR-19, BR-20. Validates every selector, coin and capacity first, then sets the counts and empties the cash box. Records `MachineServiced` with the collected coins.
  - Read accessors for queries and repositories: `id()`, `balance()`, `insertedCoins()`, `inventory()`, `coinTubes()`, `cashBox()`, `version()`.

### Domain: events (`Event\`)
- `CoinInserted(MachineId, Coin, Money $balance)`, `CoinsReturned(MachineId, CoinCollection)`, `ProductVended(MachineId, Selector, Money $price, CoinCollection $change)`, `MachineServiced(MachineId, CoinCollection $collectedCash)`.

### Domain: exceptions (`Exception\`, ADR 0002)
- `VendingMachineException` (abstract, extends `\DomainException`, `errorCode()`).
- Value objects and collections (AR-05):
  - `CannotCreateMachineId::becauseFormatIsInvalid`;
  - `CannotCreateSlot::because…`;
  - `CannotCreateCoinTube::because…`;
  - `CannotDefineInventory::becauseSelectorIsRepeated`;
  - `CannotRemoveCoins::becauseTheyAreNotInTheCollection`;
  - `CannotCreateCoinCollection::becauseCountIsNegative` (PRR-05);
  - `CannotReplaceCoinTube::becauseCoinHasNoTube` (PRR-04);
  - `CannotCreateProduct::becauseNameIsEmpty | becausePriceIsNotPositive`.
- `CannotInstallMachine::becauseCoinHasNoTube | becauseCoinIsNotDispensable | becauseMaximumBalanceIsNotPositive` (AR-03).
- `CannotReconstituteMachine::becauseCoinHasNoTube | becauseCoinIsNotDispensable | becauseMaximumBalanceIsNotPositive | becauseInsertedCoinIsNotAccepted | becauseBalanceExceedsMaximum | becauseVersionIsNegative` (PRR-01).
- Repository (AR-07, moved from Application to Domain): `CannotFindMachine::becauseItDoesNotExist`, `CannotSaveMachine::becauseItWasModifiedConcurrently`.
- `CannotCreateMoney::becauseAmountIsNegative`.
- `CannotCreateCoin::becauseValueIsNotPositive`.
- `CannotDefineCoinSet::becauseItIsEmpty | becauseDenominationIsRepeated`.
- `CannotCreateSelector::becauseFormatIsInvalid`.
- `CannotInsertCoin::becauseDenominationIsNotAccepted | becauseMaximumBalanceWouldBeExceeded`.
- `CannotSellProduct::becauseSelectorIsUnknown | becauseProductIsSoldOut | becauseFundsAreInsufficient | becauseExactChangeIsUnavailable | becauseProposedChangeIsInvalid`.
- `CannotServiceMachine::becauseSelectorIsUnknown | becauseCoinHasNoTube | becauseUnitsAreNegative | becauseCoinCountIsNegative | becauseUnitsExceedSlotCapacity | becauseCoinsExceedTubeCapacity`.
- Error codes name the reason, not the action, and are shared by every class that refuses for that reason (PRR-03).

### Tests (`tests/Unit/Core/Component/Vending/Domain`, mirroring `src/`)
- A unit test per value object and collection.
- `FewestCoinsChangeMakerTest`:
  - a table of cases;
  - the explicit greedy dead end (AC-07);
  - a real tie, to pin the deterministic tie-break (AR-09);
  - a seeded **oracle test** against an exhaustive search on small random stocks: same existence, same minimum count.
- `VendingMachineTest`: one test (or data set) per business rule, named after the behaviour and referencing `BR-nn` in its data-set name. It includes a sale with the Euro coin set (AC-16 at domain level, AR-10).
- A shared `VendingMachineMother` test helper builds the default coin set (0.05, 0.10, 0.25 dispensable; 1 not), the catalogue and the default limits.

### Documentation
- ADR 0003: money as integer minor units and configurable coin sets.
- ADR 0004: change calculation over bounded stock (fewest coins, deterministic tie-break, oracle test).
- ADR 0005: domain events as the record of what leaves the machine, strict CQS, no timestamps (Vernon's `occurredOn` and a Clock port as alternatives).

### Design decisions
- **Strict CQS in the aggregate (AR-01).** Commands return nothing; domain events record what leaves the machine.
- **The aggregate holds no services.** The `ChangeMaker` is passed in (Q2), so the aggregate stays a pure state machine that is trivial to reconstitute.
- **Validate, then mutate** (ADR 0002): every refusal leaves the aggregate untouched, which the tests assert by comparing state before and after.
- **Coin tubes and cash box are separate concepts** (BR-04, BR-11, BR-18): only tubes pay change.
- **The `version` is state only in VM-1.** The repository owns the check and the increment (VM-3, AR-06).

### Follow-ups (not this PR)
- VM-2: buses, handlers, event publication after save, and the subscriber that drives the `Dispenser` port from `ProductVended`, `CoinsReturned` and `MachineServiced` (AR-01).
- VM-2: an `InstallMachine` command, so a machine exists on first run (AR-14).
- VM-3: configuration presets (default and Euro), repositories with the version check, console adapter and Behat scenarios.

## Implementation Checklist

Each `DOM` item is built red → green (→ refactor), one commit per step.

### Pre-Flight (PRE)
- [x] PRE-01 Answers to Q1–Q6 recorded in Implementation Nuances (2026-12-04 20:31)
- [x] PRE-02 Architecture review done and its findings triaged (2026-12-04 20:31)
- [x] PRE-03 Plan approved (Revision 1) (2026-12-04 20:31)

### Domain (DOM)
- [x] DOM-01 `AggregateRoot` and `DomainEvent` (SharedKernel) (2026-12-04 20:50)
- [x] DOM-02 `Money` (BR-01) (2026-12-04 20:50)
- [x] DOM-03 `Coin`, `Denomination` and `CoinSet` (BR-02, BR-03, BR-04) (2026-12-04 20:50)
- [x] DOM-04 `CoinCollection` (2026-12-04 20:50)
- [x] DOM-05 `Selector`, `Product`, `Slot` and `Inventory` (BR-07, BR-17) (2026-12-04 20:50)
- [x] DOM-06 `CoinTube`, `CoinTubes` and `CashBox` (BR-18) (2026-12-04 20:50)
- [x] DOM-07 `FewestCoinsChangeMaker`: table, greedy dead end (AC-07) and oracle (BR-12) (2026-12-04 20:50)
- [x] DOM-08 `VendingMachine::install`, `reconstitute` and `insertCoin` (BR-02, BR-05, BR-16) (2026-12-04 20:50)
- [x] DOM-09 `returnCoins` (BR-06) (2026-12-04 20:50)
- [x] DOM-10 `selectProduct` refusals with an untouched state (BR-08, BR-09, BR-13) (2026-12-04 20:50)
- [x] DOM-11 `selectProduct` success: change from inserted coins and tubes, settlement with overflow to the cash box, dispensing order (BR-10, BR-11, BR-12, BR-14, BR-15, BR-18) (2026-12-04 20:50)
- [x] DOM-12 `service` (BR-19, BR-20, BR-21 initial state through `install`) (2026-12-04 20:50)
- [x] DOM-13 Domain events recorded by every operation (2026-12-04 20:50)
- [x] DOM-14 `version` in the state and in `reconstitute` (prepares BR-22) (2026-12-04 20:50)
- [x] DOM-15 `VendingMachineRepository` interface with `CannotFindMachine` and `CannotSaveMachine` (AR-07) (2026-12-04 20:50)

### Architecture Review Items (AR)
Each item is implemented inside the DOM item it names and checked when that item is done.
- [x] AR-01 Strict CQS: void aggregate commands, events record what leaves (DOM-09, DOM-11, DOM-12, DOM-13) (2026-12-04 20:50)
- [x] AR-02 `ServiceInstructions` value object, negative counts refused, unmentioned counts kept (DOM-12) (2026-12-04 20:50)
- [x] AR-03 `install` validates coin tubes against the coin set and the maximum balance (DOM-08) (2026-12-04 20:50)
- [x] AR-04 Settlement per denomination; non-dispensable coins to the cash box; `CoinDeposit` (DOM-06, DOM-11) (2026-12-04 20:50)
- [x] AR-05 Named exceptions for every internal guard; `find…(): ?T` lookups (DOM-03 to DOM-06) (2026-12-04 20:50)
- [x] AR-06 Version semantics documented for VM-3 (Implementation Nuances, DOM-14) (2026-12-04 20:50)
- [x] AR-07 Repository interface and its exceptions in the Domain; ADR 0002 corrected (DOM-15) (2026-12-04 20:50)
- [x] AR-08 The aggregate verifies the proposed change (DOM-11) (2026-12-04 20:50)
- [x] AR-09 Tie-break rationale corrected and tested with a real tie (DOM-07) (2026-12-04 20:50)
- [x] AR-10 Euro coin set sale at domain level (DOM-11) (2026-12-04 20:50)
- [x] AR-11 `ChangeMaker::makeChangeFor` (DOM-07) (2026-12-04 20:50)
- [x] AR-12 Strict `MachineId` and `Selector` formats (DOM-05, DOM-08) (2026-12-04 20:50)
- [x] AR-13 Refusal order of `selectProduct` (DOM-10) (2026-12-04 20:50)
- [x] AR-14 `InstallMachine` command recorded as a VM-2 follow-up (plan) (2026-12-04 20:50)

### Documentation (DOC)
- [x] DOC-01 ADR 0003, ADR 0004 and ADR 0005 (2026-12-04 20:50)

### Verification & Closure (VER)
### Pull Request Review Items (PRR)
- [x] PRR-01 `reconstitute` refuses state that breaks an invariant (2026-12-04 21:20)
- [x] PRR-02 Negative service counts name their target; `context()` documented (2026-12-04 21:20)
- [x] PRR-03 One error code per reason (2026-12-04 21:20)
- [x] PRR-04 `CoinTubes::with` only replaces existing tubes (2026-12-04 21:20)
- [x] PRR-05 `CoinCollection::ofCount` refuses negative counts (2026-12-04 21:20)
- [x] PRR-06 ADR 0004 figures and plan names match the code (2026-12-04 21:20)
- [x] PRR-07 Test groups match what each test proves (2026-12-04 21:20)

- [x] VER-01 `make qa` green in CI on the pull request (2026-12-04 23:18)
- [x] VER-02 Pull request review resolved and merged with `--no-ff` (2026-12-04 23:18)

### Definition of Done (DOD)
- [x] DOD-01 Every BR in this iteration's scope has at least one unit test that names it (2026-12-04 20:50)
- [x] DOD-02 AC-07 is covered by an explicit unit test (2026-12-04 20:50)
