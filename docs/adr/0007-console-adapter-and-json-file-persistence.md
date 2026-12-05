# ADR 0007 — Console adapter and JSON file persistence

- **Status:** accepted; decision 1 extended by ADR 0011; decision 7 superseded by ADR 0010; decision 8 superseded by ADR 0009
- **Date:** 2026-12-05

## Context

The challenge drives the machine from text sequences such as `1, 0.25, 0.25, GET-SODA`. Each command-line invocation is a new process, so the machine must survive between runs, and two invocations can run at the same time on the same machine. The domain and the use cases already exist behind ports (ADR 0001, ADR 0006); this iteration adds the first driving adapter and the first durable repository.

## Decision

### Console

1. **Two commands**, both with `--machine=<id>` (default `default`):
   - `bin/vending run "<sequence>"` runs a sequence; with no argument it reads it from standard input.
   - `bin/vending status` prints the balance, the slots, the coin tubes and the cash box.
2. **Grammar.** Tokens are separated by commas or new lines, trimmed and read case-insensitively; empty tokens are ignored.

   | Token | Command |
   |---|---|
   | an amount, `^\d{1,4}(\.\d{1,2})?$` | `InsertCoin` |
   | `GET-<SELECTOR>` | `SelectProduct` |
   | `RETURN-COIN` | `ReturnCoins` |
   | `SERVICE [<SELECTOR>=n …] [<amount>=n …]` | `ServiceMachine`; a bare `SERVICE` only collects the cash box; setting a slot or tube twice is refused (`SERVICE_TARGET_IS_REPEATED`) |
   | anything else | `CannotParseAction::becauseTokenIsNotRecognised` |

   A comma always ends a token, so `SERVICE, WATER=5` is a bare `SERVICE` followed by an unrecognised `WATER=5`. The parser only knows the grammar. Values it accepts but the domain refuses (a zero coin, an unknown selector) are refused by the domain, with the same exceptions as any other adapter.
3. **One token at a time.** Each token is dispatched on its own, so a refused action is reported and the sequence goes on (BR-23).
4. **Output contract.**
   - What leaves the machine goes to standard output, one line per action: `-> SODA`, `-> WATER, 0.25, 0.10`, `-> 0.10, 0.10`; a service prints the collected cash box, `-> 1, 0.25`.
   - Amounts are written like the spec: whole units without decimals (`1`), everything else with two (`0.05`).
   - Refusals go to standard error as `! <message> [<ERROR_CODE>]` (`ErrorPresenter`, the single translation point of ADR 0002).
   - A refused coin is given back through the same dispenser tray as change, so it prints `-> <coin>` after its error line.
5. **Exit codes.** `0` when the sequence ran, refusals included; `1` when storage fails (`STORED_STATE_IS_UNREADABLE`, `STORAGE_IS_UNAVAILABLE`), which stops the sequence; `2` for a usage error (`MACHINE_HAS_NO_PRESET`, `SEQUENCE_IS_EMPTY`). Any other refusal while the machine is prepared means its preset is invalid: a configuration bug that propagates instead of passing for a storage failure.
6. **Presets and first use.** `config/machines.php` lists the machines by id: `default` (the challenge coin set) and `euro`. Before each command, `MachineOnFirstUse` dispatches the preset's `InstallMachine` and treats `MACHINE_ALREADY_EXISTS` as success. Installing is therefore idempotent and safe when two first runs race; a preset applies only at the first install, and `make reset` deletes the stored machines.
7. **Composition root outside `src`.** `config/services.php` registers every service explicitly on a Symfony DI `ContainerBuilder`, without autowiring; the buses are built through `MessengerBusFactory` as a service factory. `config/container.php` compiles it for a state directory, and `config/application.php` builds the console application. `bin/vending` and the acceptance tests use the same files.

### JSON file repository

8. **One file per machine**, `<state directory>/<id>.json` (`var/state` by default, `VENDING_STATE_DIR` to change it). `MachineStateDocument` maps the aggregate to primitives and back through `VendingMachine::reconstitute`, so a stored state that breaks an invariant is refused on load.
9. **Optimistic concurrency, made safe by a lock.** `save` takes an exclusive `flock` on a separate `<id>.lock` file, checks the version rules of the repository contract, writes a temporary file and renames it over the state file. The rename makes the write atomic for readers. The lock lives in its own file because a rename replaces the state file's inode, and a lock on the old inode would protect nothing.
10. **Storage failures are named on the port** (ADR 0002): `CannotLoadMachine::becauseStoredStateIsUnreadable` and `CannotSaveMachine::becauseStorageIsUnavailable`. No I/O or JSON exception reaches the Core. File functions are silenced, and the warning they raised becomes the `reason` of the exception; a failed write removes its temporary file.
11. **One contract for every repository.** The abstract `VendingMachineRepositoryContract` test runs against the in-memory and the JSON adapters; a two-process test proves the lock.

### Acceptance tests

12. **One Behat scenario per acceptance criterion**, tagged `@AC-nn`, written with the spec's words. Each step builds a fresh application on the same temporary state directory, so every step crosses the JSON round trip like a new process; standard output and standard error are captured apart. Givens use the console where it can arrange the state, and the repository where it cannot (coins already in the cash box).
13. **Deviation, AC-15.** Two operations loaded from the same version cannot happen inside one synchronous console process. Its scenario drives two repository instances on the same state directory instead; the two-process test covers the real race.

## Consequences

- The challenge examples run unchanged: `bin/vending run "1, 0.25, 0.25, GET-SODA"` prints `-> SODA`.
- Scripts can separate responses from refusals, and tell a refused action (exit 0) from a broken invocation (1 or 2).
- Adding an HTTP adapter means a new presentation layer on the same buses and the same `ErrorPresenter`-style translation of error codes; nothing in the Core changes.
- **A conflict refuses the action.** When two invocations change the same machine at once, the later save is refused (`MACHINE_WAS_MODIFIED_CONCURRENTLY`), the refused coin is given back and nothing is dispensed; there is no automatic retry. Under heavy contention some actions are refused this way. Retrying the command a bounded number of times (load, run, save) is the natural evolution, safe because a refused save changed nothing.
- **Atomic for readers, not durable.** The rename guarantees that a reader sees the old state or the new one, never half of it. Without `fsync`, a power loss right after a save can lose that save; acceptable for this model, not for real money. The evolution is to `fsync` the temporary file before the rename and the directory after it, or to move to a store that guarantees durability (a database transaction).
- The JSON file suits one host. Several hosts need a repository on a shared store (a database row with a version column, or Redis with `WATCH`); the contract test is ready for it.
- Rebuilding the container on every invocation costs a few milliseconds. A dumped, cached container is the next step if start-up time ever matters.

## Alternatives considered

- **An interactive prompt.** Closer to a physical machine, but harder to script and to test. Standard input gives the same use without a second mode.
- **SQLite.** Transactions for free, but one more extension and schema for a single aggregate. The JSON file with a lock keeps the storage readable and the concurrency explicit.
- **Locking the state file itself.** The atomic rename replaces it, so the lock would be lost.
- **Autowiring.** Less configuration, but the wiring of ports to adapters would be implicit. With a dozen services, explicit definitions read better and are easy to review.
- **Restoring a preset on every run.** It would erase the machine's state; presets apply only at the first install.
