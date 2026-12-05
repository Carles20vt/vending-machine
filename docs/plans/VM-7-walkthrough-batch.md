---
spec_file: docs/specs/0001-vending-machine.md
key: VM-7
---

# VM-7: Code walkthrough batch (relational store, hybrid wiring, IDE findings)

## Status & Timestamps

- **Created:** 2026-12-05 14:17 · **Executed:** — · **Verified:** —
- **Branch:** feature/VM-7-walkthrough-batch · **State:** draft · **Verification evidence:** —

## Revision History

_None yet._

## Table of Contents

1. Description · 2. Relevant Facts · 3. Implementation Nuances · 4. Plan of Action · 5. Implementation Checklist

## Description

No business rule changes. The developer walked through the code after VM-6 and decided a batch of changes, applied together (2026-12-05):

- **B1:** a relational store, as a real deployment would use, through a PDO adapter. It becomes the default (SQLite file, no server); in production the same SQL runs on PostgreSQL by DSN. The JSON file adapter stays as a second adapter: swapping the default without touching the Core is the proof that ports and adapters work.
- **B2:** `InMemoryVendingMachineRepository::copyOf` is renamed to say what it does.
- **B3:** the composition root moves to hybrid autowiring, as production Symfony does: autowiring for plain constructor injection, explicit where a decision is made, no framework attributes in the Core.
- **A:** the PhpStorm inspection findings the developer accepted (A2–A8, A12–A16 of the walkthrough notes).

## Relevant Facts

- **Persistence today.** `VendingMachineRepository` (Domain port) has two adapters: `JsonFileVendingMachineRepository` (default; one file per machine, a `.lock` file, atomic rename) and `InMemoryVendingMachineRepository` (tests). `MachineStateDocument` maps the aggregate to primitives and back through `VendingMachine::reconstitute`; it lives under `Infrastructure/Persistence/JsonFile`. `VendingMachineRepositoryContract` (abstract test) runs against both; a two-process test (`insert-coins-concurrently.php`) proves the JSON lock.
- **The version rules** (new machine at version 0, existing must match the stored version) are written twice, in both adapters (PhpStorm: duplicated code).
- **Environment.** `php:8.4-cli-alpine` (dev and prod images) ships `PDO`, `pdo_sqlite` and `sqlite3`. The host PHP of the developer has `pdo_mysql` only, so SQLite tests need Docker (`make test`), or the extension on the host.
- **Wiring today.** `config/services.php` registers 23 services explicitly on a `ContainerBuilder` (ADR 0007, decision 7). `config/container.php` compiles it per state directory; `bin/vending` and Behat use it. `symfony/config` (needed for `PhpFileLoader`/`ContainerConfigurator` and `load()`) is installed only as a dev transitive dependency.
- **Messenger's `#[AsMessageHandler]`** is a vendor attribute: on a handler in `Application` it would break ADR 0001 (Deptrac `--fail-on-uncovered`).
- **PhpStorm findings accepted** (notes: `vending-machine-prep/reviews/code-walkthrough-findings.md`, section A):
  - A2 `ServiceInstructions` generators with object keys (6 type warnings in `VendingMachine`);
  - A3 bus adapters rethrow without `@throws`;
  - A4 JSON adapter: `random_bytes()` (RandomException), `json_encode` (JsonException), missing `@throws`;
  - A5 `RunCommand::giveBackIfACoin` not narrowed; A6 `CoinCollection::contains` → `array_all`;
  - A7 duplicated version rules; A8 dead `Coin::of(Money)`;
  - A12 "install" used as a noun in `MachineOnFirstUse`;
  - A13 `RecordingCommandBus::dispatch` lacks `@throws`; A14 un-narrowed `$events[0]` in `VendingMachineSaleTest`; A15 fully qualified names in two tests; A16 unused `$process` loop variable.
  - Not code: A1 "multiple definitions" comes from `vendor/jetbrains/phpstorm-stubs` (required by Deptrac) indexed beside PhpStorm's stubs; excluded in the developer's local IDE settings.
- ADR 0007 decisions 7 (explicit composition root) and 8–11 (JSON file storage) are the records this batch changes.

**Questions for the developer (one batch), each with a recommended answer:**

| # | Question | Recommendation |
|---|---|---|
| Q1 | What is the schema? | One table, `vending_machines (id TEXT PRIMARY KEY, version INTEGER NOT NULL, state TEXT NOT NULL)`, with `state` the `MachineStateDocument` as JSON (`JSONB` on PostgreSQL). The aggregate is the unit of consistency, so it is stored whole; reporting tables (sales, collected cash) would be read models fed by events, not this table. `MachineStateDocument` moves to `Infrastructure/Persistence` (shared by both adapters). |
| Q2 | How is concurrency kept? | In SQL, atomically, with no lock file: a new machine is an `INSERT` (a duplicate key means it already exists); a known one is `UPDATE … SET version = version + 1, state = ? WHERE id = ? AND version = ?`. Zero rows updated → read the stored version to name the refusal (missing or modified concurrently). SQLite gets `PRAGMA busy_timeout` so two processes wait instead of failing. The two-process test runs against the PDO adapter too. |
| Q3 | Who creates the table? | The adapter, with `CREATE TABLE IF NOT EXISTS` before its first statement, as the JSON adapter creates its directory. ADR 0009 says production would use migrations instead. |
| Q4 | How is the store chosen? | Environment, like the state directory: `VENDING_STORAGE` = `sqlite` (default) or `json`; SQLite file `<state dir>/vending.sqlite`. The composition root aliases `VendingMachineRepository` to the chosen adapter. `VENDING_DSN` for PostgreSQL is documented as the evolution, not built (no `pdo_pgsql` in the image, no server in the demo). |
| Q5 | Where do the shared version rules live? | A domain rule beside the port: `StoredVersion::assertMachineCanBeSaved(VendingMachine $machine, ?int $storedVersion)` (name open), used by the JSON and in-memory adapters to decide, and by the PDO adapter to name a refusal after zero rows updated. |
| Q6 | How far does autowiring go? | `ContainerConfigurator` with `defaults()->autowire()`; `load()` of the handlers, the Infrastructure adapters and the console services; the Domain and the commands are excluded (value objects, messages). Explicit: the Messenger handler and subscriber maps (bus factories), the state directory and storage parameters, the machine presets, the aliases for `VendingMachineRepository`, `Dispenser`, `ChangeMaker`, and which services are public. No `autoconfigure` attributes in `src/`. `symfony/config` moves to `require`. |
| Q7 | How is each change test-driven? | PDO adapter: the repository contract and the concurrency test first (red), then the adapter. Version rule: unit tests of the rule, then the adapters use it (contract stays green). Wiring: the console, process smoke and Behat suites are the safety net (no behaviour change), plus one test that the storage switch selects each adapter. PhpStorm fixes: refactors under the existing suite; `tempnam` and the encoding translation get a failing test first where a behaviour is added. |
| Q8 | Which records change? | ADR 0009 "A relational store through PDO is the default" supersedes ADR 0007 decision 8 (the default store) and keeps 9–11 for the JSON adapter. ADR 0010 "Hybrid autowiring in the composition root" supersedes decision 7. Statuses use the template's partial forms. |

## Implementation Nuances

_Filled in after the developer answers the questions._

## Plan of Action

### Domain
- The shared version rule (Q5); `Coin::of(Money)` removed (A8); `ServiceInstructions` returns lists of pairs (A2); `CoinCollection::contains` with `array_all` (A6).

### Infrastructure
- `PdoVendingMachineRepository` (Q1–Q3); `MachineStateDocument` moved to `Infrastructure/Persistence`.
- JSON adapter: `tempnam()`, encoding failure translated, `@throws` (A4); uses the shared rule (Q5).
- In-memory adapter: `copyOf` → `asStored` with a docblock (B2); uses the shared rule.
- Bus adapters and ports: `@throws` (A3).

### Presentation and composition root
- `config/services.php` as a `ContainerConfigurator` with hybrid autowiring (Q6); `config/container.php` loads it; storage switch (Q4).
- `RunCommand::giveBackIfACoin` narrowed (A5); `MachineOnFirstUse` wording (A12).

### Tests
- Contract and concurrency tests for the PDO adapter; storage switch test; version rule tests.
- A13–A16 in the tests.

### Documentation
- ADR 0009, ADR 0010, ADR 0007 status, index; `architecture.md` (storage, wiring); README (storage, `VENDING_STORAGE`, eight iterations); `process.md` VM-7 row; VM-6 plan VER-02 marked.

## Implementation Checklist

### Preparation (PRE)
- [ ] PRE-01 Answers to Q1–Q8 recorded in Implementation Nuances
- [ ] PRE-02 Architecture review done and its findings triaged
- [ ] PRE-03 Plan approved

### Shared version rule (RUL)
- [ ] RUL-01 Unit tests of the rule (red), the rule (green); JSON and in-memory adapters use it (Q5, A7)

### Relational store (PDO)
- [ ] PDO-01 Contract test and two-process test for the PDO adapter (red) (Q2, Q7)
- [ ] PDO-02 `PdoVendingMachineRepository` and the shared `MachineStateDocument` (green) (Q1–Q3)
- [ ] PDO-03 Storage failures named on the port (`PDOException` never reaches the Core) (Q2)

### Composition root (DI)
- [ ] DI-01 Storage switch test (red), `VENDING_STORAGE` and the alias (green) (Q4)
- [ ] DI-02 Hybrid autowiring; `symfony/config` in `require`; the console, smoke and Behat suites unchanged and green (Q6)

### IDE findings (IDE)
- [ ] IDE-01 Domain: A2, A6, A8
- [ ] IDE-02 Infrastructure: A3, A4 (failing test first for the new translation), B2
- [ ] IDE-03 Presentation and tests: A5, A12, A13–A16

### Documentation (DOC)
- [ ] DOC-01 ADR 0009, ADR 0010, ADR 0007 status, index (Q8)
- [ ] DOC-02 `architecture.md`, README, `process.md`; VM-6 plan VER-02 marked

### Verification & Closure (VER)
- [ ] VER-01 `make qa` and `make prod-check` green in CI on the pull request
- [ ] VER-02 Pull request review resolved and merged with `--no-ff`

### Definition of Done (DOD)
- [ ] DOD-01 `make demo` and `make prod-check` run on SQLite by default and on JSON with `VENDING_STORAGE=json`, with the same output
- [ ] DOD-02 PhpStorm inspections re-run over `src/` and `tests/`: none of A2–A8, A12–A16 remain
- [ ] DOD-03 `tools/control-flow-scan.php` 0 breaches; Deptrac 0 violations; no framework attribute in `src/`
