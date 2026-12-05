---
spec_file: docs/specs/0001-vending-machine.md
key: VM-7
---

# VM-7: Code walkthrough batch (relational store on Doctrine DBAL, hybrid wiring, IDE findings)

## Status & Timestamps

- **Created:** 2026-12-05 14:17 · **Executed:** 2026-12-05 15:01 · **Verified:** 2026-12-05 17:03
- **Branch:** feature/VM-7-walkthrough-batch · **State:** verified · **Verification evidence:** CI green on pull request #8 (`make qa`, `make prod-check`); review PRR-01 to PRR-07 resolved; merged with `--no-ff` (`c14c3e5`)

## Revision History

### Revision 1 — 2026-12-05 15:00

- **Requested:** answers to Q1–Q8 and the architecture review (REQUEST CHANGES, 1 🛑 · 6 ⚠️ · 3 💡). AR-01 to AR-09 accepted. AR-10 (split into three pull requests) rejected: one pull request in three phases; the date is indicative and the batch closes when it is mature. After the review the developer asked about Doctrine and chose **Doctrine DBAL** over raw PDO (and over the ORM).
- **Result:**
  - The relational adapter is `DbalVendingMachineRepository` on Doctrine DBAL: portable SQL and schema, typed exceptions; the ORM is rejected in ADR 0009 (Q1–Q3 changed).
  - The adapter receives a database URL, connects lazily inside its own `try`, creates the SQLite file's directory, and names every failure (AR-01).
  - One statement per save, a short explicit busy timeout, a deterministic held-lock test, retries only on version conflicts (AR-02).
  - The storage switch reaches `make demo`, `prod-check`, the smoke test and Behat; an unknown value is a named usage error; JSON-specific tests pin their adapter; platform requirements declared; the host now has `pdo_sqlite` (AR-03).
  - `@throws` only on the adapters, not on the Core ports (AR-04).
  - The JSON adapter's temporary file gets a fixed name, safe under the exclusive lock, instead of `tempnam()` or `random_bytes()` (AR-05).
  - `load()` without `**` globs, `symfony/config: ^8.2`, every alias explicit (AR-06).
  - The version rule returns the refusal; the version lives in the column only (AR-07).
  - ADR wording: two partial supersessions of ADR 0007, the rejected alternatives revisited, portability stated as DBAL's, not as tested on PostgreSQL (AR-08).
  - IDE items: new method names for A2, two flat guards for A5, "the Core" in DOD-03 (AR-09).
  - Plan approved.

## Table of Contents

1. Description · 2. Relevant Facts · 3. Implementation Nuances · 4. Plan of Action · 5. Implementation Checklist

## Description

No business rule changes. The developer walked through the code after VM-6 and decided a batch of changes, applied together (2026-12-05):

- **B1:** a relational store, as a real deployment would use, through a Doctrine DBAL adapter (chosen over raw PDO and over the ORM after the architecture review). It becomes the default (SQLite file, no server); in production DBAL targets PostgreSQL by database URL. The JSON file adapter stays as a second adapter: swapping the default without touching the Core is the proof that ports and adapters work.
- **B2:** `InMemoryVendingMachineRepository::copyOf` is renamed to say what it does.
- **B3:** the composition root moves to hybrid autowiring, as production Symfony does: autowiring for plain constructor injection, explicit where a decision is made, no framework attributes in the Core.
- **A:** the PhpStorm inspection findings the developer accepted (A2–A8, A12–A16 of the walkthrough notes).

## Relevant Facts

- **Persistence today.** `VendingMachineRepository` (Domain port) has two adapters: `JsonFileVendingMachineRepository` (default; one file per machine, a `.lock` file, atomic rename) and `InMemoryVendingMachineRepository` (tests). `MachineStateDocument` maps the aggregate to primitives and back through `VendingMachine::reconstitute`; it lives under `Infrastructure/Persistence/JsonFile`. `VendingMachineRepositoryContract` (abstract test) runs against both; a two-process test (`insert-coins-concurrently.php`) proves the JSON lock.
- **The version rules** (new machine at version 0, existing must match the stored version) are written twice, in both adapters (PhpStorm: duplicated code).
- **Environment.** `php:8.4-cli-alpine` (dev and prod images) ships `PDO`, `pdo_sqlite` and `sqlite3`. The developer's host PHP has `pdo_sqlite` since 2026-12-05 14:22, so `RUN=` mode runs the SQLite tests too.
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

- **Q1 → changed (Doctrine DBAL, AR-07).** One table, `vending_machines (id, version, state)`, defined with DBAL's schema API (portable DDL; `state` is a JSON column, `JSONB` on PostgreSQL). The aggregate is stored whole; reporting would be read models fed by events. `MachineStateDocument` moves to `Infrastructure/Persistence` and is shared; the DBAL adapter keeps the version in the column only and passes it to `reconstitute`. The ORM is rejected in ADR 0009: it hydrates without `reconstitute` (the load-time invariant check would be lost), collections of value objects (`Inventory`, `CoinTubes`, `CoinCollection`) do not map without custom types or invented identities, and attribute mapping would put vendor code in the Core.
- **Q2 → changed (AR-02).** One autocommit statement per save: a new machine is `INSERT … ON CONFLICT DO NOTHING` (zero rows: it already exists); a known one is `UPDATE … SET version = version + 1, state = ? WHERE id = ? AND version = ?`. Zero rows → read the stored version and throw the refusal the version rule returns, or `becauseItWasModifiedConcurrently` if it returns none. SQLite gets an explicit short `busy_timeout`; lock waits beyond it are `STORAGE_IS_UNAVAILABLE`. Tests: the repository contract, a deterministic test that holds the database lock from a second connection, and the two-process test whose retry loop retries only `MACHINE_WAS_MODIFIED_CONCURRENTLY`.
- **Q3 → changed (AR-01).** The adapter receives a database URL (`pdo-sqlite:///<state dir>/vending.sqlite` by default), parses it with DBAL's `DsnParser`, and opens the connection lazily in a private method that every public method calls inside its own `try`; it creates the SQLite file's directory and the table (`CREATE TABLE IF NOT EXISTS` through the schema API) before the first statement. Every DBAL exception and `JsonException` becomes `CannotLoadMachine` or `CannotSaveMachine`. ADR 0009 names Doctrine Migrations as the production evolution.
- **Q4 → changed (AR-03).** `VENDING_STORAGE` = `database` (default) or `json`, read where `VENDING_STATE_DIR` is read and passed as a container parameter; `VENDING_DATABASE_URL` overrides the SQLite default (PostgreSQL documented, not built: no `pdo_pgsql` in the image). An unknown storage is a named usage error (exit 2). `make demo`, `scripts/check-prod-image.sh` and the process smoke test pass the variable through; Behat runs on the default; tests that read JSON files pin the JSON adapter. `composer.json` requires `ext-pdo` and `ext-pdo_sqlite`; `check-platform-reqs` checks them in the image.
- **Q5 → changed (AR-07).** A domain rule beside the port that returns the refusal: `SaveRefusal::for(VendingMachine $machine, ?int $storedVersion): ?VendingMachineException` (name to settle in RUL-01: it names the rule, not a value). The JSON and in-memory adapters throw what it returns; the DBAL adapter uses it to name the refusal after zero rows.
- **Q6 → changed (AR-06).** `ContainerConfigurator` with `defaults()->autowire()`; `load()` with single-level patterns (no `**`, which needs `symfony/finder` on Alpine); every alias explicit; the Messenger maps, parameters, presets and public services explicit; no `autoconfigure` attributes in the Core. `symfony/config: ^8.2` in `require`.
- **Q7 → accepted, with the tests above.**
- **Q8 → changed (AR-08).** ADR 0009 "A relational store through Doctrine DBAL is the default" and ADR 0010 "Hybrid autowiring in the composition root" each supersede one decision of ADR 0007 (8 and 7); ADR 0007's status lists both, and the template gains that form. Both new records explain why the alternatives ADR 0007 rejected that morning (SQLite, autowiring) are now chosen. Portability is DBAL's promise, not tested on PostgreSQL.
- **A items (AR-04, AR-05, AR-09).** A2: `ServiceInstructions::slotSettings()` and `coinTubeSettings()` return lists of pairs (names open in IDE-01). A3: `@throws Throwable` on the bus adapters only. A4: the JSON adapter writes `<id>.json.tmp` (a fixed name: the exclusive lock serialises writers) and drops `random_bytes()`. A5: two flat guards (`instanceof`, then the amount).
- **AR-10 → rejected.** One pull request, three phases in this order, each green before the next: (1) IDE fixes, B2 and the version rule; (2) DBAL adapter and storage switch; (3) hybrid autowiring.

## Plan of Action

### Domain
- The shared version rule (Q5); `Coin::of(Money)` removed (A8); `ServiceInstructions` returns lists of pairs (A2); `CoinCollection::contains` with `array_all` (A6).

### Infrastructure
- `DbalVendingMachineRepository` on Doctrine DBAL (Q1–Q3); `MachineStateDocument` moved to `Infrastructure/Persistence`; `doctrine/dbal` in `require`.
- JSON adapter: fixed temporary name under the lock, encoding failure translated, `@throws` (A4, AR-05); uses the shared rule (Q5).
- In-memory adapter: `copyOf` → `asStored` with a docblock (B2); uses the shared rule.
- Bus adapters: `@throws Throwable` (A3, AR-04).

### Presentation and composition root
- `config/services.php` as a `ContainerConfigurator` with hybrid autowiring (Q6); `config/container.php` loads it; storage switch (Q4).
- `RunCommand::giveBackIfACoin` narrowed (A5); `MachineOnFirstUse` wording (A12).

### Tests
- Contract, held-lock and two-process tests for the DBAL adapter; storage switch tests; version rule tests.
- A13–A16 in the tests.

### Documentation
- ADR 0009, ADR 0010, ADR 0007 status, template, index; `architecture.md` (storage, wiring); README (storage, `VENDING_STORAGE`, eight iterations); `process.md` VM-7 row; VM-6 plan VER-02 marked.

## Implementation Checklist

### Preparation (PRE)
- [x] PRE-01 Answers to Q1–Q8 recorded in Implementation Nuances (2026-12-05 15:00)
- [x] PRE-02 Architecture review done and its findings triaged (2026-12-05 15:00)
- [x] PRE-03 Plan approved (Revision 1) (2026-12-05 15:00)

### Phase 1 — IDE findings, B2, version rule
- [x] IDE-01 Domain: A2, A6, A8
- [x] IDE-02 Infrastructure: A3, A4 (failing test first for the encoding translation), B2
- [x] IDE-03 Presentation and tests: A5, A12, A13–A16
- [x] RUL-01 Unit tests of the version rule (red), the rule (green); JSON and in-memory adapters throw what it returns (Q5, A7)
  - Phase 1 notes: the rule is `SaveRefusal::for(VendingMachine, ?int): CannotSaveMachine|CannotFindMachine|null`, with a sixth case (a machine loaded ahead of the stored version) found by mutation. A4 kept a fixed `<id>.json.tmp` name under the lock instead of `tempnam`. A5's weakened value guard is an equivalent mutant at the console (the give-back throws the same refusal), so the zero coin got a console test; a first attempt as a second AC-11 scenario broke the one-scenario-per-criterion rule and was committed red, then fixed (`df7be48`).

### Phase 2 — Relational store (DBAL)
- [x] DB-01 Contract, held-lock and two-process tests for the DBAL adapter (red) (Q2, Q7)
- [x] DB-02 `DbalVendingMachineRepository`, the shared `MachineStateDocument`, `doctrine/dbal` and platform requirements (green) (Q1–Q3)
- [x] DB-03 Every DBAL exception and `JsonException` named on the port; missing directory and unreachable database tested (AR-01)
- [x] DB-04 Storage switch: tests (red), `VENDING_STORAGE`, `VENDING_DATABASE_URL`, alias, usage error for an unknown value (green); `make demo`, `prod-check` and the smoke test pass it through (Q4, AR-03)
  - Phase 2 notes: the table is created with `CREATE TABLE IF NOT EXISTS` in SQL, not through the schema API, which has no "if not exists" and would race between two first processes. AR-01's optional `CannotLoadMachine::becauseStorageIsUnavailable` was taken (a database that cannot be opened is not a corrupt state). `config/container.php` and `config/application.php` take the storage without a default, so the default lives only in `bin/vending` (a mutation of a duplicated default survived). The row checks of DB-03 were written in DB-02, because PHPStan max refused `mixed` row values; DB-03's tests prove each by mutation.

### Phase 3 — Composition root
- [x] DI-01 Hybrid autowiring; `symfony/config: ^8.2` in `require`; the console, smoke and Behat suites unchanged and green; `prod-check` green (Q6, AR-06)
  - Phase 3 note: dropping the explicit `Dispenser` alias is an equivalent mutant (`load()` aliases a single implementation); it stays explicit, as ADR 0010 says.

### Documentation (DOC)
- [x] DOC-01 ADR 0009, ADR 0010, ADR 0007 status, index (Q8)
- [x] DOC-02 `architecture.md`, README, `process.md`; VM-6 plan VER-02 marked

  - Pull request review (2026-12-05, `pr-review_VM-7_2026-12-05.md`), all accepted by the developer and applied: PRR-01 the default database URL encodes the state directory and the container escapes "%"; PRR-02 an unreadable stored version is unreadable on save too, and ADR 0009 records that the database adapter saves over an unreadable state when the version matches; PRR-03 the held-lock test proves the wait (and `$startedAt`, from the DOD-02 re-run); PRR-04 `pdo-pgsql://` and the SQLite-only busy timeout; PRR-05 ADR wording (the DI-01 commit's "16 tests each" was 14 to 16); PRR-06 the JSON encoding test asserts what it can prove; PRR-07 named match arms in `storedVersionOf`.

### Verification & Closure (VER)
- [x] VER-01 `make qa` and `make prod-check` green in CI on the pull request (PR #8, Quality gates passed)
- [x] VER-02 Pull request review resolved and merged with `--no-ff` (PR #8, 2026-12-05 17:03)

### Definition of Done (DOD)
- [x] DOD-01 `make demo` and `make prod-check` run on the database by default and on JSON with `VENDING_STORAGE=json`, with the same output
- [x] DOD-02 PhpStorm inspections re-run over `src/` and `tests/`: none of A2–A8, A12–A16 remain
- [x] DOD-03 `tools/control-flow-scan.php` 0 breaches; Deptrac 0 violations; no framework attribute in the Core
