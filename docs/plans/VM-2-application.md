---
spec_file: docs/specs/0001-vending-machine.md
key: VM-2
---

# VM-2: Application layer (buses, use cases, the Dispenser port and event publication)

## Status & Timestamps

- **Created:** 2026-12-04 23:30 · **Executed:** 2026-12-05 00:02 · **Verified:** 2026-12-05 00:14
- **Branch:** feature/VM-2-application · **State:** complete · **Verification evidence:** 137 unit and 40 integration tests green, PHPStan max, Deptrac 0 violations and 0 uncovered, coding style clean; CI "Quality gates" green on PR #3

## Revision History

### Revision 1 — 2026-12-04 23:56

- **Requested:** answers to Q1–Q7 and the architecture review (APPROVE WITH CHANGES, 0 🛑 · 5 ⚠️ · 6 💡). All findings AR-01 to AR-11 accepted.
- **Result:**
  - Events are pulled before `save` and published after it; the in-memory repository stores reconstituted copies at the next version (AR-01).
  - Version 0 means a new machine; `CannotSaveMachine::becauseItAlreadyExists`; `InstallMachine` fields specified (AR-02).
  - `Dispenser::dispenseCoins(Coin ...$coins)` receives the coins already in dispensing order (AR-03).
  - The in-memory repository gets its own tests; AC-15 through the buses uses a test repository that saves a newer version between load and save (AR-04).
  - Every bus adapter unwraps `HandlerFailedException` and rethrows the first original exception; ADR 0006 records the risk of a subscriber failing after the save and the outbox as the evolution (AR-05).
  - Generic bus factory; the handler map is built by the composition (tests now, the DI container in VM-3) (AR-06).
  - `Query<TResult>` template so `ask()` is typed (AR-07).
  - Integration tests cover what the Application adds, plus the refusal side of AC-11 and AC-17 (AR-08).
  - `version` dropped from the status view; references corrected (AR-09).
  - Subscribers live in `Application\Subscriber\` (AR-10).
  - Checklist completed (AR-11).
  - Plan approved.

### Revision 2 — 2026-12-05 00:13

- **Requested:** pull request review (APPROVE WITH CHANGES, 0 🛑 · 4 ⚠️ · 4 💡). All findings PRR-01 to PRR-08 accepted by the developer.
- **Result:**
  - Saving a loaded machine whose id is not stored throws `CannotFindMachine` (PRR-01).
  - `ServiceMachine` carries lists of pairs, so a selector such as `11` reaches the domain's validation (PRR-02).
  - A save conflict dispenses nothing for every operation, and invalid input never loads the machine; both checked by mutation (PRR-03, PRR-04).
  - Accurate alias comment; `HandlerFailure::originalExceptionOf`; nested unwrapping proven on hand-built failures (PRR-05 to PRR-07).
  - ADR 0006, ADR 0002 and this plan match the code (PRR-08).

## Table of Contents

1. Description · 2. Relevant Facts · 3. Implementation Nuances · 4. Plan of Action · 5. Implementation Checklist

## Description

Quoted from spec 0001; this text is never edited. This iteration turns the domain rules of VM-1 into use cases that a driving adapter (the console, VM-3) can call through buses. It adds no new business rule.

> - **BR-06:** `RETURN-COIN` returns exactly the coins that were inserted […] With an empty balance it returns nothing.
> - **BR-14:** A sale is atomic. […] When it is refused, nothing changes.
> - **BR-15:** A successful sale dispenses the product first, then the change coins in descending order of value.
> - **BR-19 / BR-20:** `SERVICE` sets the counts […] empties the cash box and reports the collected coins.
> - **BR-21:** A new machine starts from a configured initial state.
> - **BR-22:** An operation based on an outdated state is rejected (the repository checks it; the in-memory repository does so from this iteration).

## Relevant Facts

- ⚠️ **Friction point: what leaves the machine.** Commands return nothing (ADR 0005). The `Dispenser` port is driven by an application subscriber reacting to `ProductVended`, `CoinsReturned` and `MachineServiced`, **after** the machine is saved. A failed save dispenses nothing.
- ⚠️ **Friction point: vendor code.** The buses are implemented with Symfony Messenger, but the Core only sees its own interfaces in `Core/Port` (ADR 0001, Deptrac). Messenger wraps handler exceptions in `HandlerFailedException`; the adapter must rethrow the original (ADR 0002, rule 7).
- 🚧 **Boundary risk: input types.** Commands and queries cross the boundary from the console, so they carry primitives (`int` minor units, `string` codes). The handler builds the value objects; an invalid value throws the domain's named exception.
- 🚧 **Boundary risk: repositories.** The handlers need a `VendingMachineRepository`. The JSON file adapter, the contract test and the version check are VM-3. See Q2.
- The `ChangeMaker` is a domain service; the `SelectProduct` handler receives it by constructor injection and passes it to the aggregate (double dispatch, VM-1 Q2).
- A coin refused by `insertCoin` never entered the machine, so it is not dispensed by the subscriber. Giving it back is the console's job (VM-3, AC-11, AC-17).

**Questions for the developer (one batch), each with a recommended answer:**

| # | Question | Recommendation |
|---|---|---|
| Q1 | Where are domain events published? | In each command handler, explicitly: load, run the command, `save`, then `eventBus->publish(...$machine->pullDomainEvents())`. It reads top to bottom and makes "publish after save" visible. A bus middleware would hide it. |
| Q2 | Which repository do the integration tests of VM-2 use? | Bring the **in-memory repository** forward into this iteration (`Infrastructure/Persistence/InMemory`), storing **copies** and checking the version, so the conflict path (AC-15) can already be exercised. The JSON file adapter and the shared contract test stay in VM-3. |
| Q3 | What does the `Dispenser` port look like? | `Core/Component/Vending/Application/Port/Dispenser` with `dispenseProduct(Selector)`, `dispenseCoins(CoinCollection)` (change and returned coins, in descending value) and `handOverCollectedCash(CoinCollection)` (service). It speaks domain types; the console adapter formats them (VM-3). |
| Q4 | What do commands carry? | Primitives only, as `final readonly` classes: `InstallMachine`, `InsertCoin(machineId, coinMinorUnits)`, `SelectProduct(machineId, selectorCode)`, `ReturnCoins(machineId)`, `ServiceMachine(machineId, slotUnits, coinTubeCounts)` as lists of pairs (PRR-02). |
| Q5 | What does the status query return? | `GetMachineStatus(machineId)` → `MachineStatusView`, a `final readonly` read model of primitives (balance, inserted coins, slots with name, price, quantity and capacity, tubes with count and capacity, cash box coins). The handler maps the aggregate's read accessors and calls no command (a direct read view). |
| Q6 | How are the buses wired in VM-2? | A small factory in `Infrastructure/Bus/Messenger` builds the three Messenger buses from a handler map. The Symfony DI container arrives with the console in VM-3, so VM-2 adds only `symfony/messenger` as a runtime dependency. |
| Q7 | Besides the `Dispenser` subscriber, any other subscriber? | No. The `Dispenser` subscriber is the real one the design needs; a sales log or a low-stock alert is a documented evolution (ADR 0006). |

## Implementation Nuances

- **Q1 → agreed, refined (AR-01).** Every command handler does: build the value objects from the primitives → `get` → command on the aggregate → `$events = $machine->pullDomainEvents()` → `save` → `eventBus->publish(...$events)`. Pulling before the save keeps events out of any stored copy; publishing after it keeps "a failed save dispenses nothing".
- **Q2 → agreed, refined (AR-01, AR-02, AR-04).** `InMemoryVendingMachineRepository` stores the machine's state and returns a fresh `VendingMachine::reconstitute(...)` on every `get`, so no instance or event is shared. On `save`:
  - a machine at version 0 is new: if the id is already stored, `CannotSaveMachine::becauseItAlreadyExists`;
  - otherwise the loaded version must equal the stored one, or `CannotSaveMachine::becauseItWasModifiedConcurrently`;
  - it stores the state at version + 1.

  It has its own integration tests now; VM-3 turns them into the shared contract test for the JSON adapter.
- **Q3 → agreed, refined (AR-03).** `Dispenser`: `dispenseProduct(Selector)`, `dispenseCoins(Coin ...$coins)` (already in dispensing order) and `handOverCollectedCash(CoinCollection)`. The subscriber passes `$change->inDescendingValue()`, so BR-15 is tested in the Core.
- **Q4 → agreed, specified (AR-02).** Commands are `final readonly` messages of primitives. `InstallMachine`:
  - `machineId: string`;
  - `denominations: list<array{minorUnits: int, dispensable: bool}>`;
  - `slots: list<array{selector: string, name: string, priceMinorUnits: int, quantity: int, capacity: int}>`;
  - `coinTubes: list<array{minorUnits: int, count: int, capacity: int}>`;
  - `maximumBalanceMinorUnits: int`.

  Handlers build every value object **before** loading the machine, so an invalid input never touches storage.
- **Q5 → agreed, without `version` (AR-09).** `MachineStatusView` carries the balance, the inserted coins, the slots, the coin tubes and the cash box, all as primitives. The handler only reads accessors (a direct read view, no separate read store).
- **Q6 → agreed, generic factory (AR-06).** `MessengerBusFactory` builds the three buses from handler maps it receives; it knows no use case. The integration tests compose the map; the DI container does it in VM-3.
- **Q7 → agreed.** The `Dispenser` subscriber is the only one; a sales log or a low-stock alert are documented evolutions.
- **Exceptions through the buses (AR-05).** The command, query and event bus adapters all unwrap `HandlerFailedException` and rethrow the **first** original exception (nested wrapping included), so the caller always sees the domain's named exception. A subscriber that fails after the save leaves the sale stored and nothing dispensed: ADR 0006 states it, and the outbox pattern is the evolution.
- **Typed queries (AR-07).** `Query<TResult>` is a marker interface with a PHPStan template; `QueryBus::ask(Query $query): mixed` is annotated `@template TResult` / `@return TResult`, so callers get the view type without a runtime check.

## Plan of Action

Namespace root: `App\Core\Component\Vending\Application` (abbreviated `Application\` below).

### Ports (`App\Core\Port`)
- `CommandBus::dispatch(object $command): void`.
- `Query<TResult>` marker interface and `QueryBus::ask(Query $query)` returning `TResult` (AR-07).
- `EventBus::publish(DomainEvent ...$events): void`.

### Application: commands and handlers (`Application\Command\`)
- `InstallMachine` + `InstallMachineHandler` (AR-14 of VM-1): builds `CoinSet`, `Inventory` and `CoinTubes` from primitives, calls `VendingMachine::install` and saves. An id that already exists is refused by the repository (`CannotSaveMachine::becauseItAlreadyExists`, AR-02).
- `InsertCoin` + handler (BR-02, BR-05, BR-16).
- `SelectProduct` + handler, with the `ChangeMaker` injected (BR-08 to BR-15).
- `ReturnCoins` + handler (BR-06).
- `ServiceMachine` + handler, building `ServiceInstructions` (BR-19, BR-20).
- Every handler: value objects → `get` → command → pull events → `save` → publish (Q1, AR-01).

### Application: query (`Application\Query\`)
- `GetMachineStatus` + `GetMachineStatusHandler` → `MachineStatusView` (Q5).

### Application: dispensing (`Application\Port\`, `Application\Subscriber\`)
- `Port\Dispenser` (Q3, AR-03).
- `Subscriber\DispenseWhatLeavesTheMachine`: on `ProductVended` → `dispenseProduct` then `dispenseCoins(...$change->inDescendingValue())` (BR-15); on `CoinsReturned` → `dispenseCoins`; on `MachineServiced` → `handOverCollectedCash`.

### Infrastructure
- `Bus\Messenger\MessengerCommandBus`, `MessengerQueryBus`, `MessengerEventBus`: adapters that unwrap `HandlerFailedException` and rethrow the first original exception (AR-05). The event bus allows events without subscribers.
- `Bus\Messenger\MessengerBusFactory`: builds the buses from the handler maps it receives (Q6, AR-06).
- `Persistence\InMemory\InMemoryVendingMachineRepository`: stores state and reconstitutes on `get`; version 0 = new; version check; stores version + 1 (Q2, AR-01, AR-02).

### Tests
- Unit: `DispenseWhatLeavesTheMachine` with a `Dispenser` spy (order of BR-15).
- Integration: `GetMachineStatus` through the query bus, mapping to `MachineStatusView` (PRR-08).
- Integration (`tests/Integration`), through the real Messenger buses, the in-memory repository and a `Dispenser` spy:
  - each use case end to end: what is saved and what is dispensed (AC-01, AC-02, AC-03, AC-10 as the main paths);
  - a refused command dispenses nothing and saves nothing (AC-04, AC-06, AC-11, AC-17);
  - a save conflict dispenses nothing, through a test repository that stores a newer version between load and save (AC-15, AR-04);
  - installing an existing id is refused;
  - a domain exception reaches the caller unwrapped, also when raised in a subscriber (AR-05).
- Integration: `InMemoryVendingMachineRepository` on its own (new machine, existing id, conflict, next version, no shared instance or events).

### Documentation
- ADR 0006: lightweight CQRS with three buses (own ports, Messenger adapters, synchronous, unwrapped exceptions, publication after save; outbox as the evolution).

### Design decisions
- **Explicit publication after save** (Q1): the order "save, then publish" is the guarantee that a failed save dispenses nothing.
- **The Application depends only on `Core/Port`**: Messenger can be swapped without touching a handler, which Deptrac enforces.
- **Commands are messages of primitives**: the Core validates by building value objects, so there is one validation path for every adapter.

### Follow-ups (not this PR)
- VM-3: JSON file repository, shared repository contract test, DI container, console adapter (`ConsoleDispenser`, action parser, error presenter), default and Euro configuration, Behat scenarios.

## Implementation Checklist

### Preparation (PRE)
- [x] PRE-01 Answers to Q1–Q7 recorded in Implementation Nuances (2026-12-04 23:56)
- [x] PRE-02 Architecture review done and its findings triaged (2026-12-04 23:56)
- [x] PRE-03 Plan approved (Revision 1) (2026-12-04 23:56)

### Ports and application (APP)
- [x] APP-00 `CannotSaveMachine::becauseItAlreadyExists` in the Domain (AR-02) (2026-12-05 00:02)
- [x] APP-01 `CommandBus`, typed `QueryBus` with `Query<TResult>`, and `EventBus` ports (AR-07) (2026-12-05 00:02)
- [x] APP-02 `Dispenser` port and `DispenseWhatLeavesTheMachine` subscriber (BR-15) (2026-12-05 00:02)
- [x] APP-03 `InstallMachine` command and handler (BR-21) (2026-12-05 00:02)
- [x] APP-04 `InsertCoin` command and handler (2026-12-05 00:02)
- [x] APP-05 `SelectProduct` command and handler (2026-12-05 00:02)
- [x] APP-06 `ReturnCoins` command and handler (2026-12-05 00:02)
- [x] APP-07 `ServiceMachine` command and handler (2026-12-05 00:02)
- [x] APP-08 `GetMachineStatus` query, handler and `MachineStatusView` (2026-12-05 00:02)

### Infrastructure (INF)
- [x] INF-00 `symfony/messenger` added as a runtime dependency (AR-11) (2026-12-05 00:02)
- [x] INF-01 Messenger bus adapters with unwrapped exceptions, and the generic bus factory (AR-05, AR-06) (2026-12-05 00:02)
- [x] INF-02 `InMemoryVendingMachineRepository` with reconstituted copies, new-machine rule and version check, and its own tests (BR-22, AR-01, AR-02, AR-04) (2026-12-05 00:02)

### Integration (INT)
- [x] INT-01 Use cases through the real buses: what is saved and what is dispensed (AR-08) (2026-12-05 00:02)
- [x] INT-02 Refusals, an existing id and a save conflict dispense nothing; exceptions arrive unwrapped (BR-14, AC-11, AC-15, AC-17, AR-05) (2026-12-05 00:02)

### Documentation (DOC)
- [x] DOC-01 ADR 0006 (buses, publication after save, subscriber failure risk, outbox) (2026-12-05 00:02)
- [x] DOC-02 ADR 0002 rule 7 and the iterations table of `process.md` updated (AR-11) (2026-12-05 00:02)

### Verification & Closure (VER)
### Pull Request Review Items (PRR)
- [x] PRR-01 A loaded machine whose id is not stored cannot be saved (2026-12-05 00:13)
- [x] PRR-02 `ServiceMachine` takes lists of pairs (2026-12-05 00:13)
- [x] PRR-03 Save conflicts dispense nothing for every operation (2026-12-05 00:13)
- [x] PRR-04 Invalid input never loads the machine (2026-12-05 00:13)
- [x] PRR-05 Accurate alias comment, no redundant conversion (2026-12-05 00:13)
- [x] PRR-06 `HandlerFailure::originalExceptionOf` (2026-12-05 00:13)
- [x] PRR-07 Nested unwrapping tested (2026-12-05 00:13)
- [x] PRR-08 Docs match the code (2026-12-05 00:13)

- [x] VER-01 `make qa` green in CI on the pull request (2026-12-05 00:14)
- [x] VER-02 Pull request review resolved and merged with `--no-ff` (2026-12-05 00:14)

### Definition of Done (DOD)
- [x] DOD-01 Deptrac proves the Core has no vendor dependency (2026-12-05 00:02)
- [x] DOD-02 `failOnEmptyTestSuite` enabled for the unit and integration suites (AR-11) (2026-12-05 00:02)
