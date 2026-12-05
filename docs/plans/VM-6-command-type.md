---
spec_file: docs/specs/0001-vending-machine.md
key: VM-6
---

# VM-6: Commands have a type

## Status & Timestamps

- **Created:** 2026-12-05 12:48 · **Executed:** 2026-12-05 13:00 · **Verified:** —
- **Branch:** feature/VM-6-command-type · **State:** executed · **Verification evidence:** CI green on pull request #7 (`make qa`, `make prod-check`); `tools/control-flow-scan.php` 0 breaches

## Revision History

### Revision 1 — 2026-12-05 12:58

- **Requested:** answers to Q1–Q6 (recommendations accepted) and the architecture review (APPROVE WITH CHANGES, 0 🛑 · 3 ⚠️ · 5 💡). All findings AR-01 to AR-08 accepted by the developer.
- **Result:**
  - The inventory adds `MessengerBusTest::SampleCommand`, `VendingApplication` and two data-provider docblocks typed `object` (AR-01).
  - The red step types the port and its implementations together, so the suite really fails (AR-02).
  - Q5 states what each check really covers: PHP's `TypeError` at the port, PHPStan at call sites; PHPStan does not check the factory arguments in `config/services.php` (AR-03).
  - `RunCommand` imports the interface as `ApplicationCommand` (AR-04).
  - Messenger also routes by interface; written down in the factory and ADR 0008, no guard (AR-05).
  - ADR 0006 becomes "accepted; decision 1 superseded by ADR 0008", the template gains that partial form, ADR 0008 argues the location from the layer rules, `architecture.md` names both markers (AR-06).
  - The factory's query and event maps are typed too (AR-07).
  - A mutation is recorded as evidence; phpstan-phpunit's `dataProviderData` is turned on (AR-08).
  - Plan approved.

### Revision 2 — 2026-12-05 13:18

- **Requested:** pull request review (APPROVE WITH CHANGES, 0 🛑 · 2 ⚠️ · 3 💡). PRR-01 to PRR-05 accepted.
- **Result:**
  - The mutation evidence gives both PHPStan counts, before and after `dataProviderData` (PRR-01).
  - ADR 0008 and Q5 say what a wrong factory key really does: a key that is not a command never fails; a command without its handler fails at its first dispatch (PRR-02).
  - ADR 0006's decision 1 is back to its original text; only its status line changed. Both statuses use the template's forms, and the template gains the superseding side (PRR-03).
  - `Command`'s docblock cites ADR 0002 and 0006 for what a command returns (PRR-04).
  - DOD-01 and CMD-02 evidence say exactly what the grep prints and which files changed (PRR-05).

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
  - `MessengerBusFactory::commandBus(array<class-string, callable>)`, and its query and event maps (AR-07);
  - tests: `RecordingCommandBus` (`dispatch(object)`, `list<object>`), `MessengerBusTest::SampleCommand`, `VendingApplication` (factory and two dispatches), the `object $command` parameters of `ActionParserTest` and `VendingMachineCommandsTest` and their providers' `array{…, object}` docblocks, which PHPStan does not report (AR-01).
- Five commands: `InsertCoin`, `ReturnCoins`, `SelectProduct`, `ServiceMachine` (from a token) and `InstallMachine` (from a preset, through `MachineOnFirstUse`).
- ADR 0006, decision 1, states `CommandBus::dispatch(object): void`. The ADR index says a decision changes only through a new record that supersedes it.
- Other loose types found and kept, with the reason:
  - `QueryBus::ask(): mixed`: the template returns the exact `TResult` to PHPStan.
  - `VendingMachineContext::service(): object` (Behat): templated, `class-string<T>` → `T`.
  - `callable` handlers in `MessengerBusFactory`: the composition root wires them; Messenger checks them at dispatch. Messenger also routes by parent class and interface, so a `Command::class` key would reach every command (AR-05).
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

- **Q1 → accepted.** Empty `App\Core\Port\Command` next to `Query`. In `RunCommand`, which already imports Symfony's console `Command`, it is imported as `ApplicationCommand` (AR-04).
- **Q2 → accepted, made precise (AR-06).** ADR 0008 supersedes decision 1 of ADR 0006. ADR 0006's status: "accepted; decision 1 superseded by ADR 0008"; the template lists that form. ADR 0008 argues the location: the port lives in `Port`, which may use only `SharedKernel`, so the type cannot live in `Application`; and it states that Messenger routes by interface too (AR-05). `architecture.md` names `Command` and `Query` in the `Port` box.
- **Q3 → accepted.** `commandFor(): Command`.
- **Q4 → changed (AR-02).** Red: the port, `MessengerCommandBus` and `RecordingCommandBus` take `Command`; PHPStan, PHPUnit and Behat fail. Green: the five commands and `SampleCommand` implement `Command`, and every other signature follows.
- **Q5 → changed (AR-03, AR-08).** No new test. What guards it: PHP throws a `TypeError` at the port for anything that is not a `Command`; PHPStan reports a non-command at any typed call site; `dataProviderData` makes PHPStan check provider rows against the `Command` parameters. PHPStan does not check the factory arguments in `config/services.php`: a key that is not a command is dead configuration and never fails; a command left without its handler fails at its first dispatch, which `VendingProcessSmokeTest` and Behat exercise (PRR-02). Mutation evidence: dropping `implements Command` from `ServiceMachine` fails PHPStan and the suite.
- **Q6 → accepted, extended (AR-01, AR-07).** Every site in the inventory, plus `class-string<Query<*>>` and `class-string<DomainEvent>` for the other two maps.

## Plan of Action

### Core
- `Core/Port/Command.php` (Q1); `CommandBus::dispatch(Command)`.
- `InsertCoin`, `ReturnCoins`, `SelectProduct`, `ServiceMachine`, `InstallMachine` implement `Command`.

### Infrastructure
- `MessengerCommandBus::dispatch(Command)`; `MessengerBusFactory` maps typed `class-string<Command>`, `class-string<Query<*>>`, `class-string<DomainEvent>`; a docblock on routing by interface (AR-05, AR-07).

### Presentation
- `ActionParser::commandFor(): Command` (Q3); `RunCommand::giveBackIfACoin(Command)`.

### Tests
- `RecordingCommandBus`, `MessengerBusTest::SampleCommand`, `VendingApplication`; `object $command` parameters and provider docblocks in `ActionParserTest`, `VendingMachineCommandsTest`; `VendingMachineLifecycleTest` uses `DomainEvent` (Q6).
- `phpstan.neon`: `dataProviderData` on (AR-08).

### Documentation
- ADR 0008, ADR 0006 status, ADR template, ADR index (Q2); `architecture.md` `Port` box; `architecture.md` if it names the signature; `process.md` VM-6 row; README "seven iterations"; VM-5 plan VER-02 marked.

## Implementation Checklist

### Preparation (PRE)
- [x] PRE-01 Answers to Q1–Q6 recorded in Implementation Nuances (2026-12-05 12:58)
- [x] PRE-02 Architecture review done and its findings triaged (2026-12-05 12:58)
- [x] PRE-03 Plan approved (Revision 1) (2026-12-05 12:58)

### Command type (CMD)
- [x] CMD-01 Red: the port and its two implementations take `Command`; PHPStan, PHPUnit and Behat fail (Q4, AR-02) (2026-12-05 12:58) — PHPStan 18 errors, PHPUnit 41 tests and Behat 21 scenarios failing (`35f7669`)
- [x] CMD-02 Green: the five commands and `SampleCommand` implement `Command`; factory, parser and `RunCommand` follow (`VendingApplication` needed no edit) (Q1, Q3, Q5, AR-04, AR-07) (2026-12-05 12:59)
- [x] CMD-03 The other `object` in tests and provider docblocks replaced; `dataProviderData` on (Q6, AR-01, AR-08) (2026-12-05 12:59)

### Documentation (DOC)
- [x] DOC-01 ADR 0008, ADR 0006 status, template, index, `architecture.md` (Q2, AR-05, AR-06) (2026-12-05 13:00)
- [x] DOC-02 README (seven iterations), `process.md` VM-6 row, `architecture.md` if needed; VM-5 plan VER-02 marked (2026-12-05 13:00)

### Pull Request Review Items (PRR)
- [x] PRR-01 Mutation evidence with both PHPStan counts (2026-12-05 13:18)
- [x] PRR-02 What a wrong factory key does, stated truly (2026-12-05 13:18)
- [x] PRR-03 ADR 0006 body untouched; statuses in the template's forms (2026-12-05 13:18)
- [x] PRR-04 `Command` docblock cites the right ADRs (2026-12-05 13:18)
- [x] PRR-05 DOD-01 and CMD-02 evidence exact (2026-12-05 13:18)

### Verification & Closure (VER)
- [x] VER-01 `make qa` and `make prod-check` green in CI on the pull request (2026-12-05 13:34)
- [x] VER-02 Pull request review resolved and merged with `--no-ff` (PR #7, 2026-12-05 13:34)

### Definition of Done (DOD)
- [x] DOD-01 `grep -rnw object src tests` finds no parameter or return type standing for a command (2026-12-05 13:00) — the grep prints seven lines, none a command: a comment in `MachineStatusView`, three error messages, two `@template … of object` bounds and the templated Behat helper `service()`
- [x] DOD-02 Mutation recorded: no `implements Command` on `ServiceMachine` fails PHPStan and the suite (AR-08). No test changed its assertions; `tools/control-flow-scan.php` still reports 0 breaches (2026-12-05 13:00) — 6 PHPStan errors at CMD-02, 12 since CMD-03 turned on `dataProviderData` (4 provider rows and their parameters), 6 PHPUnit errors, 8 Behat scenarios failing; the scan reports 314 functions and closures, 0 breaches; the only test edits are types
