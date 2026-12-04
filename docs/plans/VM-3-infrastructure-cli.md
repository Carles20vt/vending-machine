---
spec_file: docs/specs/0001-vending-machine.md
key: VM-3
---

# VM-3: Infrastructure and console (JSON repository, configuration, CLI and acceptance scenarios)

## Status & Timestamps

- **Created:** 2026-12-05 01:10 · **Executed:** — · **Verified:** —
- **Branch:** feature/VM-3-infrastructure-cli · **State:** draft · **Verification evidence:** —

## Revision History

_None yet._

## Table of Contents

1. Description · 2. Relevant Facts · 3. Implementation Nuances · 4. Plan of Action · 5. Implementation Checklist

## Description

Quoted from spec 0001; this text is never edited. This iteration makes the machine usable from the command line and proves every acceptance criterion end to end.

> | Actor | Action | Input (CLI) | Response |
> |---|---|---|---|
> | Customer | Insert coin | `0.05`, `0.10`, `0.25`, `1` | — (or the coin back, if rejected) |
> | Customer | Return coins | `RETURN-COIN` | the inserted coins |
> | Customer | Select product | `GET-WATER`, `GET-JUICE`, `GET-SODA` | the product, then the change coins |
> | Service person | Service the machine | `SERVICE` (with item counts and coin counts) | the collected cash box |
>
> - **BR-03:** The coin set is configuration, not code. Switching to another coin set (for example Euro […]) must not require changing the domain logic.
> - **BR-07:** The product catalogue is configuration, not code […]
> - **BR-21:** A new machine starts from a configured initial state. By default: 10 units of each product; 10 coins in each coin tube; an empty cash box. `SERVICE` can override it.
> - **BR-22:** An operation based on an outdated state is rejected.
> - **BR-23:** An input token the machine does not recognise is reported as an error. Processing continues with the next token, and the machine state does not change because of the invalid token.
> - **AC-01 … AC-20:** every acceptance criterion, each as a Behat scenario with the same identifier.

## Relevant Facts

- ⚠️ **Friction point: output.** Commands return nothing; the console learns what left the machine through its `Dispenser` adapter, which the subscriber calls during the dispatch (ADR 0005, ADR 0006). The adapter buffers what it receives and the console prints it after each action.
- ⚠️ **Friction point: state between invocations.** Each `bin/vending` call is a new process, so the machine must be stored on disk (JSON file). Two processes can run at once, so the file adapter needs a lock around "read version, compare, write" (BR-22).
- 🚧 **Boundary risk: input format.** `0.25`, `GET-WATER`, `RETURN-COIN` and `SERVICE` are console syntax. The parser lives in `Presentation/Console`; amounts are parsed from text to minor units without floats (BR-01). The Core never sees a token.
- 🚧 **Boundary risk: configuration.** Coin sets, catalogue and initial counts are PHP configuration files in `config/`, translated into an `InstallMachine` command. The domain never names a currency (BR-03, BR-07).
- ADR 0001 puts the composition root in `bin/` and `config/`, outside `src/`.
- The in-memory repository tests of VM-2 become the shared repository contract test, run against both adapters.
- AC-15 (concurrency) cannot be produced from one console process; it stays proven at integration level (contract test plus the VM-2 handler test). The other 19 criteria are console scenarios.

**Questions for the developer (one batch), each with a recommended answer:**

| # | Question | Recommendation |
|---|---|---|
| Q1 | What is the console interface? | `bin/vending run "1, 0.25, 0.25, GET-SODA"` processes a sequence (the challenge's format); `bin/vending` with no arguments opens an interactive prompt; `bin/vending status` shows the status query; `bin/vending service --item WATER=10 --coin 0.25=20` services the machine. Inside a sequence, `SERVICE` alone restores the configured initial counts (BR-21). All of them accept `--machine=<id>`. |
| Q2 | What does the output look like? | One line per action that hands something out, as in the challenge: `-> SODA`, `-> WATER, 0.25, 0.10`, `-> 0.10, 0.10`. A service prints `-> collected: 1.00, 0.25`. A refusal prints `! <message> [<ERROR_CODE>]`. A rejected coin is also handed back: `-> 2` after its error line. |
| Q3 | Where is the state stored, and how is concurrency handled? | `JsonFileVendingMachineRepository`, one file per machine id under `var/state/`. `save` takes an exclusive `flock`, re-reads the stored version, applies the VM-2 rules (new machine, not found, conflict), writes to a temporary file and renames it (atomic). Redis stays out of scope. |
| Q4 | How does a machine come to exist, and how is the Euro machine chosen? | Machine ids map to presets in `config/machines.php`: `default` (challenge coin set) and `euro`. The first time a machine id is used, the console installs it from its preset (`InstallMachine`). `bin/vending --machine=euro run "0.50, 0.20, GET-WATER"` runs the Euro machine. `make reset` deletes `var/state/`. |
| Q5 | How is the application wired? | Symfony DependencyInjection with explicit service definitions in `config/services.php` (no autowiring magic), built by `bin/vending`. Handler and subscriber maps are passed to `MessengerBusFactory` there. |
| Q6 | How do the acceptance scenarios drive the machine? | In process, through Symfony Console's `ApplicationTester`, with a temporary state directory per scenario. Steps read like the spec: `When the customer enters "1, 0.25, 0.25, GET-SODA"` / `Then the machine responds "SODA"`. One scenario per AC, tagged `@AC-nn`. |
| Q7 | Where do errors and responses go? | Responses on standard output, refusals on standard error, so a script can separate them. The process exits 0 when the sequence ran, even with refused actions (BR-23: processing continues); it exits non-zero only for an unusable invocation (unknown machine preset, unreadable state). |

## Implementation Nuances

_To be filled with the answers to Q1–Q7 and the architecture review._

## Plan of Action

### Configuration (`config/`)
- `config/machines.php`: the presets by machine id. `default`: coin set 0.05, 0.10, 0.25 dispensable and 1 not; Water 0.65, Juice 1.00, Soda 1.50 in slots of 10, 10 units each; tubes of 50 with 10 coins each; maximum balance 5.00. `euro`: coins 0.05, 0.10, 0.20, 0.50, 1, 2, all dispensable, same catalogue and limits.
- `config/services.php`: the container definitions.

### Infrastructure
- `Persistence\JsonFile\JsonFileVendingMachineRepository` (Q3) and its `MachineStateSerializer` (state ↔ JSON, through `reconstitute`; corrupt or incompatible files throw a named exception from the port).
- `Configuration\MachinePresets`: reads `config/machines.php` and builds the `InstallMachine` command for a machine id.

### Presentation (`Presentation\Console`)
- `ActionParser`: tokens → `Action` values (`InsertCoinAction`, `SelectProductAction`, `ReturnCoinsAction`, `ServiceAction`) or `UnrecognisedToken` (BR-23). `CannotParseAction::becauseTokenIsNotRecognised` (ADR 0002).
- `AmountParser` / `AmountFormatter`: `"0.25"` ↔ 25 without floats.
- `ConsoleDispenser`: implements `Dispenser`, buffers outputs per action.
- `ErrorPresenter`: one place that turns a named exception into `! message [CODE]` (ADR 0002, rule 6).
- Symfony Console commands: `RunCommand` (sequence), `InteractiveCommand` (prompt), `StatusCommand`, `ServiceCommand`.
- `bin/vending`: builds the container and runs the console application.

### Tests
- Unit: `ActionParser`, `AmountParser`, `AmountFormatter`, `ErrorPresenter`, `ConsoleDispenser`.
- Integration: `VendingMachineRepositoryContract` (abstract) run against the in-memory and JSON adapters; JSON specifics (atomic write, corrupt file, lock); `MachinePresets`; console commands through `CommandTester`.
- Acceptance: `features/*.feature`, one scenario per AC (except AC-15, Relevant Facts), in `VendingMachineContext`.

### Tooling
- PHPStan and the coding style also cover `bin/` and `config/`.
- Dockerfile `prod` stage (no dev dependencies, `bin/vending` as entrypoint) and `make run`.

### Documentation
- ADR 0007: console adapter and file persistence (output contract, error presentation, file lock, presets).
- README: usage section (full README polish in VM-4).

### Follow-ups (not this PR)
- VM-4: final README, architecture overview, ADR review, defence notes.

## Implementation Checklist

### Preparation (PRE)
- [ ] PRE-01 Answers to Q1–Q7 recorded in Implementation Nuances
- [ ] PRE-02 Architecture review done and its findings triaged
- [ ] PRE-03 Plan approved

### Infrastructure (INF)
- [ ] INF-01 Shared repository contract test, run against the in-memory adapter
- [ ] INF-02 `JsonFileVendingMachineRepository` and its serializer pass the contract, with atomic write and lock (BR-22)
- [ ] INF-03 `config/machines.php` presets and `MachinePresets` (BR-03, BR-07, BR-21)
- [ ] INF-04 `config/services.php` container and `bin/vending`

### Presentation (CLI)
- [ ] CLI-01 `AmountParser` and `AmountFormatter` (BR-01)
- [ ] CLI-02 `ActionParser` and `CannotParseAction` (BR-23)
- [ ] CLI-03 `ConsoleDispenser` and `ErrorPresenter`
- [ ] CLI-04 `run` command with auto-install of the preset
- [ ] CLI-05 `status` and `service` commands, `SERVICE` token
- [ ] CLI-06 Interactive prompt

### Acceptance (ACC)
- [ ] ACC-01 `VendingMachineContext` steps
- [ ] ACC-02 Scenarios AC-01 to AC-20 (AC-15 at integration level)

### Tooling (TOOL)
- [ ] TOOL-01 PHPStan and coding style cover `bin/` and `config/`
- [ ] TOOL-02 Dockerfile `prod` stage and `make run`

### Documentation (DOC)
- [ ] DOC-01 ADR 0007
- [ ] DOC-02 README usage section

### Verification & Closure (VER)
- [ ] VER-01 `make qa` green in CI on the pull request
- [ ] VER-02 Pull request review resolved and merged with `--no-ff`

### Definition of Done (DOD)
- [ ] DOD-01 Every AC has a test that names it (`@AC-nn` or `#[Group('AC-nn')]`)
- [ ] DOD-02 The challenge's example sequences produce the expected output through `bin/vending`
