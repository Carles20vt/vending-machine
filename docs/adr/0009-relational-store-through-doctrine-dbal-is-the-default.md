# ADR 0009 — A relational store through Doctrine DBAL is the default

- **Status:** accepted; supersedes decision 8 of ADR 0007
- **Date:** 2026-12-05

## Context

ADR 0007 stored each machine in a JSON file and rejected SQLite as "one more extension and schema for a single aggregate". The question came back in the code walkthrough: what would a real deployment use? A relational database, for three reasons. Money needs transactions and an audit trail. Reporting crosses machines. And the transactional outbox that ADR 0006 names as the evolution of the event bus lives in the same transaction as the state.

The repository is a port with a contract test (ADR 0001, ADR 0007 decision 11), so a second adapter costs one class and one test class. Keeping the JSON adapter beside it shows the swap that ports and adapters promise.

## Decision

1. **`DbalVendingMachineRepository` is the default store.** One table, `vending_machines (id, version, state)`. The state is the JSON document of `MachineStateDocument`, now shared by both adapters. The version lives only in its column, so the document stored there has none (`stateOf`, `machineAtVersion`), and the two can never disagree.
2. **Doctrine DBAL, not PDO by hand and not the ORM.** DBAL gives one API and one exception hierarchy for every driver, a URL parser and portable statements, at the cost of one library in Infrastructure.
3. **One autocommit statement per save, with the version check inside it.** A new machine is `INSERT … ON CONFLICT (id) DO NOTHING`. A loaded machine is `UPDATE … SET version = version + 1, state = ? WHERE id = ? AND version = ?`. When no row changes, the adapter reads the stored version and throws what `SaveRefusal` returns, or "modified concurrently" if no rule applies. No lock is held between reading and writing, and no explicit transaction is opened: on SQLite, a read-then-write transaction fails at once on the lock upgrade, whatever the timeout.
4. **`SaveRefusal`, in the Domain beside the port, is the version rule of every adapter.** It returns the refusal instead of throwing it, so the in-memory and JSON adapters throw what it returns and the DBAL adapter names the refusal after an `UPDATE` that changed nothing.
5. **The adapter owns its connection.** It receives a database URL (default `pdo-sqlite:///<state directory>/vending.sqlite`, each path segment URL-encoded) and opens the connection on first use, inside each public method's `try`. On SQLite it creates the file's directory first. It creates the table with `CREATE TABLE IF NOT EXISTS` (valid on SQLite and PostgreSQL); the schema API has no "if not exists" and would race between two first processes. The busy timeout is explicit, 5 s by default; the driver's own default is 60 s.
6. **Every failure is named on the port** (ADR 0002). A database that cannot be reached or stays locked is `STORAGE_IS_UNAVAILABLE`, on save (`CannotSaveMachine`) and now on load too (`CannotLoadMachine::becauseStorageIsUnavailable`), not a corrupt state. A row that cannot be read back (not JSON, not an object, a missing field, a version that is not an integer, another machine's state) is `STORED_STATE_IS_UNREADABLE`. A state that cannot be encoded is `STORAGE_IS_UNAVAILABLE`, in both adapters. A stored version that is not an integer is unreadable on save as well. One difference from the JSON adapter is deliberate: the database adapter saves over a row whose state is unreadable when its version matches, because it never reads the state to save (the check lives in the statement); the JSON adapter reads it through `get` and refuses.
7. **`VENDING_STORAGE` chooses the store:** `database` (default) or `json`. `VENDING_DATABASE_URL` replaces the default URL. `bin/vending` reads both beside `VENDING_STATE_DIR` and passes them to `config/application.php` and `config/container.php` as arguments, so the default lives in one place and the tests never read the developer's shell. An unknown value is `CannotChooseStorage::becauseItIsUnknown` (`STORAGE_IS_UNKNOWN`), a usage error: exit 2. `make demo` and `make prod-check` pass the variable to every container.
8. **The JSON adapter stays.** With `VENDING_STORAGE=json`, decisions 8 to 10 of ADR 0007 still describe it; this iteration only gave it the shared version rule, the translation of encoding failures and a fixed temporary file name under its lock. The acceptance scenarios now run on the database, so the "JSON round trip" of ADR 0007 decision 12 is the database's round trip. The repository contract (decision 11) now runs against three adapters.

## Consequences

- The default store gives durability (an SQLite commit is on disk), which the JSON file's rename did not (ADR 0007, "atomic for readers, not durable").
- The same SQL is meant for PostgreSQL by changing the URL (`pdo-pgsql://…`). That portability is DBAL's promise; it is not tested here, and the production image has no `pdo_pgsql`. The busy timeout is SQLite's: on PostgreSQL a save would wait on a row lock until the server's `lock_timeout`, which would have to be set.
- The production image needs `pdo_sqlite`, which `php:8.4-cli-alpine` ships. `composer.json` requires `ext-pdo` and `ext-pdo_sqlite`, and the image's build checks them.
- Behaviour is proven by the repository contract (8 tests per adapter), a deterministic held-lock test (another connection holds `BEGIN IMMEDIATE`: reads still work, the save gives up after the 1 s timeout), the two-process test, and failure tests (a database that cannot be opened, a state that cannot be encoded, five unreadable rows). The two-process script retries only `MACHINE_WAS_MODIFIED_CONCURRENTLY`, so a locked database cannot pass as a retry.
- Schema changes have no tool yet: the table is created on first use. Doctrine Migrations is the production evolution.
- One more dependency, `doctrine/dbal`, in Infrastructure only; Deptrac's Vendor layer gains `Doctrine`.

## Alternatives considered

- **Keep JSON as the default** (ADR 0007). Readable and explicit, but it answers "what would production use?" with "something else".
- **PDO by hand.** No dependency, but driver differences, URL parsing and exception translation are written again. The architecture review prototyped it first; DBAL removes that code.
- **The Doctrine ORM.** It hydrates entities by reflection without `VendingMachine::reconstitute`, so invariants would not be checked on load. The coin and slot collections are value objects that do not map to columns without custom types, and attribute mapping would put vendor code in the Domain (ADR 0001).
- **MongoDB or another document store.** It fits a single aggregate, but adds a server to run, and the money and reporting arguments above favour a relational store.
- **A read-then-write transaction.** It fails on SQLite under contention: in the architecture review's stress test (3 processes × 2000 saves, 5 s timeout) it gave 42 to 92 "database is locked" errors per process, while one conditional statement per save gave none.
