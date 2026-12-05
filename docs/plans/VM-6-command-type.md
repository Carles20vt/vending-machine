---
spec_file: docs/specs/0001-vending-machine.md
key: VM-6
---

# VM-6: Commands have a type

## Status & Timestamps

- **Created:** 2026-12-05 12:48 · **Executed:** — · **Verified:** —
- **Branch:** feature/VM-6-command-type · **State:** draft · **Verification evidence:** —

## Revision History

_None yet._

## Table of Contents

1. Description · 2. Relevant Facts · 3. Implementation Nuances · 4. Plan of Action · 5. Implementation Checklist

## Description

No business rule changes. Requested by the developer on 2026-12-05, after reading `ActionParser`:

> `ActionParser::commandFor` returns an `object`: a "magic box" that can be anything. Can it return a known type, an interface? If we apply a solution here, look for similar cases.

Option A of the proposal was chosen: a marker interface `Command` in `Core/Port`, next to the existing `Query`. Commands and queries each get their own type, and each bus accepts only its own.

## Relevant Facts

- Queries already have a type: `App\Core\Port\Query` is an empty interface with a PHPStan template (`Query<TResult>`), and `QueryBus::ask(Query): TResult`. Commands have none.
- 🚧 Where `object` stands for a command:
  - `CommandBus::dispatch(object $command)` (port) and `MessengerCommandBus::dispatch(object)` (adapter);
  - `ActionParser::commandFor(): object`;
  - `RunCommand::giveBackIfACoin(object $command)`;
  - `MessengerBusFactory::commandBus(array<class-string, callable>)`;
  - tests: `RecordingCommandBus` (`dispatch(object)`, `list<object>`), the `object $command` parameters of `ActionParserTest` and `VendingMachineCommandsTest`.
- Five commands: `InsertCoin`, `ReturnCoins`, `SelectProduct`, `ServiceMachine` (from a token) and `InstallMachine` (from a preset, through `MachineOnFirstUse`).
- ADR 0006, decision 1, states `CommandBus::dispatch(object): void`. The ADR index says a decision changes only through a new record that supersedes it.
- Other loose types found and kept, with the reason:
  - `QueryBus::ask(): mixed`: the template returns the exact `TResult` to PHPStan.
  - `VendingMachineContext::service(): object` (Behat): templated, `class-string<T>` → `T`.
  - `callable` handlers in `MessengerBusFactory`: the composition root wires them; Messenger checks them at dispatch.
  - `array<string, mixed>` in the JSON document: untyped input at the boundary, which `MachineStateDocument` turns into types.
  - `object` in `VendingMachineLifecycleTest` (a closure over domain events) is replaced by `DomainEvent` only if it reads better; events already have their interface.

**Questions for the developer (one batch), each with a recommended answer:**

| # | Question | Recommendation |
|---|---|---|
| Q1 | Where does `Command` live, and what does it contain? | `App\Core\Port\Command`, an empty interface next to `Query`, with a docblock: "An instruction to the application. It returns nothing; a refusal is a named exception." No method: nothing reads a common field today (YAGNI; a `machineId()` contract waits for a middleware that needs it). |
| Q2 | How is the decision recorded? | A new ADR 0008, "Commands are typed by a marker interface", which supersedes decision 1 of ADR 0006 only; ADR 0006 keeps `accepted` with a line "Decision 1 amended by ADR 0008"; the index lists 0008. Rejected alternatives in the ADR: a union type in the parser, an interface with behaviour, `object`. |
| Q3 | What does the parser return? | `Command`. A union of the four token commands would be more precise, but it ties the signature to the list of actions and the caller only needs "a command for the bus". The parser's tests still assert the exact command for each token. |
| Q4 | How is it test-driven when the change is a type? | PHPStan is the failing check. Red: change the port to `dispatch(Command)`; `make stan` reports every implementation and call site. Green: the commands implement `Command`, every signature follows. One red commit (PHPStan red, tests green) and one green commit. |
| Q5 | Is anything enforced beyond PHPStan? | No new test. A command class that does not implement `Command` cannot be dispatched without a PHPStan error at the call site, and `MessengerBusFactory::commandBus` takes `array<class-string<Command>, callable>`, so the composition root is checked too. |
| Q6 | Where else is `object` replaced? | Every place in the 🚧 list above. `VendingMachineLifecycleTest` moves to `DomainEvent`. Nothing else: the kept cases are typed by a template or are the input boundary. |

## Implementation Nuances

_Filled in after the developer answers the questions._

## Plan of Action

### Core
- `Core/Port/Command.php` (Q1); `CommandBus::dispatch(Command)`.
- `InsertCoin`, `ReturnCoins`, `SelectProduct`, `ServiceMachine`, `InstallMachine` implement `Command`.

### Infrastructure
- `MessengerCommandBus::dispatch(Command)`; `MessengerBusFactory::commandBus(array<class-string<Command>, callable>)`.

### Presentation
- `ActionParser::commandFor(): Command` (Q3); `RunCommand::giveBackIfACoin(Command)`.

### Tests
- `RecordingCommandBus`; `object $command` parameters in `ActionParserTest`, `VendingMachineCommandsTest`; `VendingMachineLifecycleTest` uses `DomainEvent` (Q6).

### Documentation
- ADR 0008, ADR 0006 note, ADR index (Q2); `architecture.md` if it names the signature; `process.md` VM-6 row; README "seven iterations"; VM-5 plan VER-02 marked.

## Implementation Checklist

### Preparation (PRE)
- [ ] PRE-01 Answers to Q1–Q6 recorded in Implementation Nuances
- [ ] PRE-02 Architecture review done and its findings triaged
- [ ] PRE-03 Plan approved

### Command type (CMD)
- [ ] CMD-01 Red: `CommandBus::dispatch(Command)`, PHPStan reports every site (Q4)
- [ ] CMD-02 Green: the five commands implement `Command`; adapter, factory, parser, `RunCommand` and test doubles follow (Q1, Q3, Q5)
- [ ] CMD-03 The other `object` in tests replaced (Q6)

### Documentation (DOC)
- [ ] DOC-01 ADR 0008, ADR 0006 note, index (Q2)
- [ ] DOC-02 README (seven iterations), `process.md` VM-6 row, `architecture.md` if needed; VM-5 plan VER-02 marked

### Verification & Closure (VER)
- [ ] VER-01 `make qa` and `make prod-check` green in CI on the pull request
- [ ] VER-02 Pull request review resolved and merged with `--no-ff`

### Definition of Done (DOD)
- [ ] DOD-01 `grep -rnw object src tests` finds no parameter or return type standing for a command
- [ ] DOD-02 No test changed its assertions; `tools/control-flow-scan.php` still reports 0 breaches
