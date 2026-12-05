---
spec_file: docs/specs/0001-vending-machine.md
key: VM-3
---

# VM-3: Infrastructure and console (JSON repository, configuration, CLI and acceptance scenarios)

## Status & Timestamps

- **Created:** 2026-12-05 01:10 · **Executed:** 2026-12-05 10:45 · **Verified:** 2026-12-05 11:35
- **Branch:** feature/VM-3-infrastructure-cli · **State:** verified · **Verification evidence:** —

## Revision History

### Revision 1 — 2026-12-05 10:30

- **Requested:** answers to Q1–Q7 and the architecture review (REQUEST CHANGES, 2 🛑 · 6 ⚠️ · 3 💡). Findings AR-01 to AR-07 and AR-09 to AR-11 accepted; AR-08 rejected by the developer (Symfony DI is kept, with explicit definitions).
- **Result:**
  - The file repository locks a separate `<id>.lock` file that is never renamed; tested with two repository instances and two processes (AR-01).
  - Presets are built in the composition root; installing on first use is idempotent and lives in the console layer; presets apply only at the first install (AR-02).
  - Named storage exceptions on the port (AR-03).
  - The input grammar is specified; tokens are processed one at a time; the parser fails only by throwing `CannotParseAction` (AR-04).
  - Every refused coin is handed back through the same output buffer (AR-05).
  - One `SERVICE` token grammar with counts; a bare `SERVICE` only collects the cash box; the `service` command and the "restore the preset" rule are dropped (AR-06).
  - Behat: a fresh application per step, stderr captured apart, Givens arranged through the repository where the console cannot, AC-07 through the console, AC-15 as a repository-level scenario recorded as a deviation, a real-process smoke test (AR-07).
  - Exact output contract and exit codes 0/1/2 (AR-09).
  - No interactive command, no intermediate `Action` classes; `run` also reads standard input; the Docker `prod` stage moves to VM-4 (AR-10).
  - Checklist completed (AR-11).
  - Plan approved.

### Revision 2 — 2026-12-05 10:45

- **Requested:** implementation details that the approved plan left open (no change of scope).
- **Result:**
  - `config/machines.php` returns the presets as arrays of scalars; `config/services.php` turns each one into an `InstallMachine` service definition, because container arguments cannot hold objects. `MachineOnFirstUse` still receives `array<string, InstallMachine>`.
  - The composition root is split into `config/services.php` (definitions), `config/container.php` (compiled container for a state directory) and `config/application.php` (console application), shared by `bin/vending` and the tests.
  - Usage errors are named exceptions of the console layer: `CannotUseMachine::becauseItHasNoPreset` (`MACHINE_HAS_NO_PRESET`) and `CannotRunSequence::becauseSequenceIsEmpty` (`SEQUENCE_IS_EMPTY`). `run` without an argument on a terminal treats the input as empty instead of waiting.
  - A storage failure in the middle of a sequence prints the pending response (a refused coin given back) and stops with exit code 1.
  - Exit codes, standard input and the status screen are also covered by a PHPUnit test of the console through the real wiring.

### Revision 3 — 2026-12-05 11:08

- **Requested:** pull request review (REQUEST CHANGES, 0 🛑 · 3 ⚠️ · 5 💡). PRR-01, PRR-03, PRR-05 and PRR-06 accepted; PRR-02 and PRR-04 accepted in part; PRR-07 accepted as documentation; PRR-08 rejected by the developer (the usage errors are caught by class, and ADR 0002 makes them extend the base on purpose; the real defect was PRR-03).
- **Result:**
  - Value objects have `describe()` for messages and logs (`1.50`, `WATER`); every exception message uses it, and `context()` keeps minor units (PRR-01).
  - A `SERVICE` that sets a slot or tube twice is refused with `SERVICE_TARGET_IS_REPEATED`; a comma after `SERVICE` keeps ending the token, as the grammar says (PRR-02).
  - Exit code 1 only for storage failures; an invalid preset propagates as a configuration bug (PRR-03).
  - Storage failures keep the PHP warning as their reason, and a failed write removes its temporary file; no `fsync`, recorded in ADR 0007 (PRR-04).
  - `VendingMachineRepository::save` declares `CannotLoadMachine` (PRR-05).
  - New lines separate actions as commas do (PRR-06).
  - ADR 0007 records that a concurrent conflict refuses the action without retry, and how to evolve it (PRR-07).
  - Test doubles are hand-written stubs, never mocking frameworks; recorded in `conventions.md` with the `describe()` rule.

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

- **Q1 → changed (AR-06, AR-10).** Two commands:
  - `bin/vending run "<sequence>"` processes a comma-separated sequence; with no argument it reads the sequence from standard input (`echo "1, GET-WATER" | bin/vending run`);
  - `bin/vending status` shows the status query.

  Both take `--machine=<id>` (default `default`). There is no interactive command and no separate `service` command.
- **Input grammar (AR-04, AR-06).** The sequence is split on commas; each token is trimmed and read case-insensitively. Empty tokens are ignored. Tokens run **one at a time**, so outputs and errors appear in input order.
  - `^\d{1,4}(\.\d{1,2})?$` → `InsertCoin` with the amount in minor units, parsed from text (`"0.25"` → 25, `"1"` → 100), never through a float (BR-01). Zero reaches the domain and is refused there.
  - `GET-<SELECTOR>` → `SelectProduct`; the selector format is the domain's (`CannotCreateSelector`), so any configured product works (BR-07).
  - `RETURN-COIN` → `ReturnCoins`.
  - `SERVICE` followed by space-separated `<SELECTOR>=<units>` and `<amount>=<coins>` pairs → `ServiceMachine` (`SERVICE WATER=10 0.25=50`). A bare `SERVICE` sets nothing and only collects the cash box (BR-19, BR-20).
  - Anything else → `CannotParseAction::becauseTokenIsNotRecognised` (BR-23). The parser fails only by throwing.
- **Q2 → accepted, made exact (AR-05, AR-09).** Standard output, one line per action that hands something out:
  - a sale: `-> SODA` or `-> WATER, 0.25, 0.10` (product first, change from the most valuable coin, BR-15);
  - returned coins: `-> 0.10, 0.10`;
  - a service: `-> 1, 0.25` (the collected coins; nothing when the cash box was empty);
  - a refused coin of any reason: its error line, then `-> <the coin>` (handed back).

  Amounts print as whole units without decimals (`1`, `2`) and otherwise with two decimals (`0.05`, `0.10`), matching the spec's notation. Everything goes through the `ConsoleDispenser` buffer, flushed after each token.
- **Q3 → accepted, fixed (AR-01, AR-03).** `JsonFileVendingMachineRepository` keeps `<id>.json` and a `<id>.lock` under a configurable state directory (`var/state` by default). `save` takes `LOCK_EX` on the lock file, reads the stored version by path, applies the VM-2 rules (new machine, not found, conflict), writes a temporary file and renames it over `<id>.json`, then releases the lock. `get` reads by path; the rename makes reads atomic. Failures map to named exceptions in the Domain: `CannotLoadMachine::becauseStoredStateIsUnreadable` and `CannotSaveMachine::becauseStorageIsUnavailable`.
- **Q4 → accepted, moved (AR-02).** `config/machines.php` returns the presets as `array<string, InstallMachine>` keyed by machine id (`default`, `euro`); it is composition-root code. The console's `MachineOnFirstUse` dispatches the preset's `InstallMachine` before each command and treats `MACHINE_ALREADY_EXISTS` as success, so two first runs at once are safe. An id without a preset is a usage error. Presets apply only at the first install; `make reset` deletes the state directory.
- **Q5 → Symfony DI kept (AR-08 rejected).** `config/services.php` registers every service explicitly on a `ContainerBuilder` (no autowiring). The buses are built through `MessengerBusFactory` as a service factory, with handler and subscriber maps of service references. `bin/vending` compiles the container and runs the console application.
- **Q6 → accepted with changes (AR-07).** Behat runs the console application in process with `ApplicationTester`, building a **fresh container for every step**, so each step crosses the JSON round trip like a real invocation. Standard output and standard error are captured apart. Givens use the console where it can (`SERVICE …`) and the repository where it cannot (AC-20, coins in the cash box). AC-07 runs through the console: `SERVICE 0.25=1 0.10=3 0.05=0`, then `1, 0.10, 0.10, 0.10, GET-JUICE` → `JUICE, 0.10, 0.10, 0.10`. **Deviation:** AC-15 cannot happen inside one console process, so its scenario drives two repository instances on the same state directory. A PHPUnit smoke test runs the real `bin/vending` for the three challenge examples.
- **Q7 → accepted, exact (AR-09).** Exit code 0 when the sequence ran, refusals included (BR-23); 1 when storage fails (`CannotLoadMachine`, `CannotSaveMachine::becauseStorageIsUnavailable`); 2 for a usage error (unknown machine id, empty input). Refusals go to standard error as `! <message> [<ERROR_CODE>]`.

## Plan of Action

### Configuration (`config/`, composition root)
- `config/machines.php`: `default` (0.05, 0.10, 0.25 dispensable, 1 not; Water 0.65, Juice 1.00, Soda 1.50 in slots of 10 with 10 units; tubes of 50 with 10 coins; maximum balance 5.00) and `euro` (0.05, 0.10, 0.20, 0.50, 1, 2, all dispensable; same catalogue and limits) as `InstallMachine` commands.
- `config/services.php`: explicit Symfony DI definitions; the state directory is a container parameter.

### Domain
- `CannotLoadMachine::becauseStoredStateIsUnreadable` and `CannotSaveMachine::becauseStorageIsUnavailable` (AR-03); the repository interface documents them.

### Infrastructure
- `Persistence\JsonFile\JsonFileVendingMachineRepository` (Q3) and `MachineStateDocument` (state ↔ array, rebuilt through `reconstitute`).

### Presentation (`Presentation\Console`)
- `AmountNotation`: `"0.25"` ↔ 25 without floats, and the output format.
- `ActionParser`: one token → one application command, or `CannotParseAction` (ADR 0002, BR-23).
- `ConsoleDispenser`: implements `Dispenser`, buffers what is handed out, formats it.
- `ErrorPresenter`: the single translation point from a named exception to `! message [CODE]` (ADR 0002, rule 6).
- `MachineOnFirstUse`: idempotent install from the preset (Q4).
- `RunCommand` (`run`) and `StatusCommand` (`status`); `bin/vending`.

### Tests
- Unit: `AmountNotation`, `ActionParser`, `ConsoleDispenser`, `ErrorPresenter`.
- Integration: the abstract `VendingMachineRepositoryContract`, run against the in-memory and JSON adapters (replacing the VM-2 in-memory test); JSON specifics (unreadable state, two instances, two processes); the real-process smoke test.
- Acceptance: `features/*.feature`, one scenario per AC tagged `@AC-nn`, in `VendingMachineContext`.

### Tooling
- `symfony/console` and `symfony/dependency-injection` as runtime dependencies.
- PHPStan and the coding style also cover `bin/` and `config/`; `make reset`.

### Documentation
- ADR 0007: console adapter and file persistence (grammar, output contract, exit codes, lock file, presets, AC-15 deviation).
- ADR 0002 table: the storage exceptions and `CannotParseAction`.
- README: usage section (full README in VM-4).

### Follow-ups (not this PR)
- VM-4: Docker `prod` stage, final README, architecture overview, ADR review.

## Implementation Checklist

### Preparation (PRE)
- [x] PRE-01 Answers to Q1–Q7 recorded in Implementation Nuances (2026-12-05 10:30)
- [x] PRE-02 Architecture review done and its findings triaged (2026-12-05 10:30)
- [x] PRE-03 Plan approved (Revision 1) (2026-12-05 10:30)

### Domain and dependencies (DEP)
- [x] DEP-01 `symfony/console` and `symfony/dependency-injection` added (2026-12-05 10:28)
- [x] DEP-02 `CannotLoadMachine` and `CannotSaveMachine::becauseStorageIsUnavailable` (AR-03) (2026-12-05 10:28)

### Infrastructure (INF)
- [x] INF-01 Shared repository contract test replaces the in-memory test of VM-2 (2026-12-05 10:29)
- [x] INF-02 `JsonFileVendingMachineRepository` passes the contract, with lock file, atomic rename and named storage failures (BR-22, AR-01) (2026-12-05 10:30)
- [x] INF-03 Two instances and two processes on one state directory cannot lose an update (AR-01) (2026-12-05 10:31)

### Presentation (CLI)
- [x] CLI-01 `AmountNotation` (BR-01) (2026-12-05 10:32)
- [x] CLI-02 `ActionParser` and `CannotParseAction` with the grammar of AR-04 (BR-23) (2026-12-05 10:32)
- [x] CLI-03 `ConsoleDispenser` and `ErrorPresenter`, refused coins handed back (AR-05) (2026-12-05 10:33)
- [x] CLI-04 `config/machines.php`, `config/services.php`, `MachineOnFirstUse` and `bin/vending` (Q4, Q5) (2026-12-05 10:40)
- [x] CLI-05 `run` (argument or standard input) and `status`, exit codes 0/1/2 (Q7) (2026-12-05 10:40)

### Acceptance (ACC)
- [x] ACC-01 `VendingMachineContext`: fresh container per step, stdout and stderr apart, repository Givens (2026-12-05 10:40)
- [x] ACC-02 Scenarios AC-01 to AC-20, AC-15 at repository level (deviation recorded) (2026-12-05 10:40)
- [x] ACC-03 Real-process smoke test of the three challenge examples (2026-12-05 10:40)

### Tooling (TOOL)
- [x] TOOL-01 PHPStan and coding style cover `bin/` and `config/`; `make reset` (2026-12-05 10:41)

### Documentation (DOC)
- [x] DOC-01 ADR 0007 (2026-12-05 10:45)
- [x] DOC-02 ADR 0002 table and README usage section (2026-12-05 10:45)

### Pull Request Review Items (PRR)
- [x] PRR-01 Messages describe amounts in units with `describe()` (2026-12-05 11:08)
- [x] PRR-02 A service that sets a target twice is refused (2026-12-05 11:08)
- [x] PRR-03 Exit code 1 for storage failures only (2026-12-05 11:08)
- [x] PRR-04 Storage failures keep their cause; no temporary file left (2026-12-05 11:08)
- [x] PRR-05 `save` declares `CannotLoadMachine` (2026-12-05 11:08)
- [x] PRR-06 New lines separate actions (2026-12-05 11:08)
- [x] PRR-07 Conflict without retry documented in ADR 0007 (2026-12-05 11:08)
- [x] PRR-08 Rejected: usage errors keep extending the base exception (2026-12-05 11:08)

### Verification & Closure (VER)
- [x] VER-01 `make qa` green in CI on the pull request (2026-12-05 11:30)
- [x] VER-02 Pull request review resolved and merged with `--no-ff` (2026-12-05 11:35)

### Definition of Done (DOD)
- [x] DOD-01 Every AC has a test that names it (`@AC-nn` or `#[Group('AC-nn')]`) (2026-12-05 10:45)
- [x] DOD-02 The challenge's example sequences produce the expected output through `bin/vending` (2026-12-05 10:45)
