# Vending Machine

A vending machine model built as a long-lived foundation for other engineers: Domain-Driven Design, ports and adapters (Explicit Architecture) and command–query separation, driven from the command line. PHP 8.4 with Symfony components (Console, Messenger, DependencyInjection) and Doctrine DBAL, not a framework.

## Try it

With Docker and GNU Make only:

```bash
make demo
```

It builds the production image and runs the three examples of the challenge:

```text
$ vending run "1, 0.25, 0.25, GET-SODA"
-> SODA
$ vending run "0.10, 0.10, RETURN-COIN"
-> 0.10, 0.10
$ vending run "1, GET-WATER"
-> WATER, 0.25, 0.10
```

## Usage

```bash
make prod                                    # build the image vending-machine:prod
docker run --rm -v vending-state:/app/var/state vending-machine:prod run "1, GET-WATER"
echo "1, GET-JUICE" | docker run --rm -i -v vending-state:/app/var/state vending-machine:prod run
docker run --rm -v vending-state:/app/var/state vending-machine:prod status
docker run --rm -v vending-state:/app/var/state vending-machine:prod --machine=euro run "0.50, 0.20, GET-WATER"
```

The named volume keeps the machine between runs. To store it in a host directory instead, add `--user "$(id -u):$(id -g)"` so the container can write there. With PHP 8.4 and Composer on the host, `bin/vending` works directly (`composer install` first); [Try every option](#try-every-option) runs each action that way.

- **Actions:** coins (`0.05`, `0.10`, `0.25`, `1`), `GET-WATER`, `GET-JUICE`, `GET-SODA`, `RETURN-COIN`, and `SERVICE [<SELECTOR>=units …] [<coin>=count …]`, separated by commas or new lines.
- **Output:** what leaves the machine on standard output (`-> …`), refusals on standard error (`! <message> [<ERROR_CODE>]`). A refused action does not stop the sequence; a refused coin is given back.
- **Storage:** an SQLite database, `vending.sqlite` in the state directory, by default. `VENDING_STORAGE=json` keeps one JSON file per machine instead (`docker run -e VENDING_STORAGE=json …`, or `make demo VENDING_STORAGE=json`), and `VENDING_DATABASE_URL` points the database elsewhere. On the host, `VENDING_STATE_DIR` sets the state directory.
- **Exit codes:** `0` the sequence ran (refusals included), `2` usage error (unknown machine, empty input, unknown storage), anything else a failure: `1` for storage, or for an unexpected error such as an invalid preset.
- **Machines:** `default` (the challenge's coins) and `euro`, installed from `config/machines.php` the first time they are used; `make reset` forgets them on the host.

## Try every option

On the host, with PHP 8.4 (with `pdo_sqlite`) and Composer. Start from an empty state directory so the output matches, and run the examples in order: each one continues from the machine the previous one left.

```bash
composer install
export VENDING_STATE_DIR="$(mktemp -d)"
```

In the output, `->` lines are standard output (what leaves the machine), `!` lines are standard error (a refusal), and `# exit N` is the exit code.

**The challenge's examples.**

```text
$ bin/vending run "1, 0.25, 0.25, GET-SODA"
-> SODA
# exit 0
$ bin/vending run "0.10, 0.10, RETURN-COIN"
-> 0.10, 0.10
# exit 0
$ bin/vending run "1, GET-WATER"
-> WATER, 0.25, 0.10
# exit 0
```

**A refusal does not stop the sequence.** A refused coin is given back at once; an unknown selector or token is reported and skipped.

```text
$ bin/vending run "0.01, 2, 0.25, GET-COFFEE, HELLO, RETURN-COIN"
! The machine does not accept coins of 0.01. [COIN_DENOMINATION_IS_NOT_ACCEPTED]
-> 0.01
! The machine does not accept coins of 2.00. [COIN_DENOMINATION_IS_NOT_ACCEPTED]
-> 2
! The machine has no product under the selector COFFEE. [SELECTOR_IS_UNKNOWN]
! The input "HELLO" is not recognised. [TOKEN_IS_NOT_RECOGNISED]
-> 0.25
# exit 0
```

**Standard input**, one action per line, when `run` has no argument.

```text
$ printf '0.25\n0.25\nRETURN-COIN\n' | bin/vending run
-> 0.25, 0.25
# exit 0
```

**The balance stays in the machine between runs.** Coins inserted and not spent wait for the next run, as they would in a real machine; `RETURN-COIN` gives them back, and `status` shows them.

```text
$ bin/vending run "0.25, 0.25"
# exit 0
$ bin/vending status
Machine default
Balance 0.50 of 5
Inserted coins: 0.25, 0.25
Products:
  WATER  Water      0.65  9/10
  JUICE  Juice         1  10/10
  SODA   Soda       1.50  9/10
In stock: WATER, JUICE, SODA
Coin tubes:
    0.25  11/50
    0.10  9/50
    0.05  10/50
Cash box: 1, 1
# exit 0
$ bin/vending run "1, GET-SODA"
-> SODA
# exit 0
$ bin/vending run "1, GET-SODA"
! A balance of 1.00 does not cover the price of 1.50. [FUNDS_ARE_INSUFFICIENT]
# exit 0
$ bin/vending run "RETURN-COIN"
-> 1
# exit 0
```

**`SERVICE`** sets the units of each slot and the coins in each tube, and gives out the cash box; a bare `SERVICE` only collects the cash box. A count above the capacity is refused and nothing changes. With the tubes empty, a sale that needs change is refused, and `status` marks the sold-out product and lists what is in stock: SODA is listed although, with no change in the tubes, its sale above was refused. Anyone at the console can run `SERVICE`: the challenge asks for no authentication, and an HTTP adapter would protect it by role without touching the Core.

```text
$ bin/vending run "SERVICE WATER=0 0.25=0 0.10=0 0.05=0"
-> 1, 1, 1
# exit 0
$ bin/vending run "1, 1, GET-WATER, GET-SODA, RETURN-COIN"
! The product WATER is sold out. [PRODUCT_IS_SOLD_OUT]
! The machine cannot make exact change of 0.50. [EXACT_CHANGE_IS_UNAVAILABLE]
-> 1, 1
# exit 0
$ bin/vending run "SERVICE WATER=11"
! The slot WATER holds at most 10 units, 11 given. [SLOT_QUANTITY_EXCEEDS_CAPACITY]
# exit 0
$ bin/vending run "1, GET-JUICE, SERVICE"
-> JUICE
-> 1
# exit 0
$ bin/vending status
Machine default
Balance 0 of 5
Inserted coins: none
Products:
  WATER  Water      0.65  0/10  SOLD OUT
  JUICE  Juice         1  9/10
  SODA   Soda       1.50  8/10
In stock: JUICE, SODA
Coin tubes:
    0.25  0/50
    0.10  0/50
    0.05  0/50
Cash box: none
# exit 0
```

**The maximum balance** refuses a coin that would exceed it, and gives the coin back.

```text
$ bin/vending run "1, 1, 1, 1, 1, 1, RETURN-COIN"
! A coin of 1.00 would raise the balance of 5.00 above the maximum of 5.00. [MAXIMUM_BALANCE_WOULD_BE_EXCEEDED]
-> 1
-> 1, 1, 1, 1, 1
# exit 0
```

**Another machine**, with Euro coins, from its preset in `config/machines.php`.

```text
$ bin/vending --machine=euro run "0.50, 0.20, GET-WATER"
-> WATER, 0.05
# exit 0
```

**The JSON store** instead of the database, beside it in the same state directory: each store keeps its own machines.

```text
$ ls "$VENDING_STATE_DIR"
vending.sqlite
$ VENDING_STORAGE=json bin/vending run "0.25"
# exit 0
$ ls "$VENDING_STATE_DIR"
default.json
default.lock
vending.sqlite
$ VENDING_STORAGE=json bin/vending run "RETURN-COIN"
-> 0.25
# exit 0
```

**Exit codes:** `2` for a usage error, `1` for a storage failure, here a state file that is not JSON.

```text
$ bin/vending run ""
! The sequence of actions is empty. [SEQUENCE_IS_EMPTY]
# exit 2
$ bin/vending --machine=nope status
! There is no machine "nope" to install. [MACHINE_HAS_NO_PRESET]
# exit 2
$ VENDING_STORAGE=redis bin/vending status
! There is no storage "redis"; use "database" or "json". [STORAGE_IS_UNKNOWN]
# exit 2
$ echo '{not json' > "$VENDING_STATE_DIR/default.json"
$ VENDING_STORAGE=json bin/vending status
! The stored state of the machine default cannot be read: Syntax error [STORED_STATE_IS_UNREADABLE]
# exit 1
```

`VENDING_DATABASE_URL` points the database elsewhere, for example `pdo-sqlite:////tmp/other.sqlite`. To start again, delete the state directory (`rm -rf "$VENDING_STATE_DIR"`); without `VENDING_STATE_DIR`, the machines live in `var/state` and `make reset` deletes them.

## How the statement was read

The challenge leaves several points open. Each answer is a business rule in the [specification](docs/specs/0001-vending-machine.md), and an acceptance criterion tests it:

| Open point | Decision | Rule |
|---|---|---|
| Can the 1 coin be given as change? | No: it is accepted, never dispensed, and always ends in the cash box. | BR-04, AC-09 |
| Where does change come from? | The coin tubes plus the coins of the current sale; never the cash box. | BR-11, AC-20 |
| What if exact change is impossible? | The sale is refused and nothing changes; change is computed over the coins really in stock, where greedy fails. | BR-12, AC-06, AC-07 |
| What does `SERVICE` do? | Sets (not adds) stock and coin counts within capacities, empties the cash box, keeps the customer's balance. | BR-19, BR-20, AC-10, AC-19 |
| Physical limits? | Slot and tube capacities, and a maximum balance. | BR-16 to BR-18, AC-17 to AC-19 |
| Unknown input? | Reported, skipped, and the sequence goes on. | BR-23, AC-11, AC-14 |

## Design in five minutes

- **The Core knows no framework.** `Presentation → Core ← Infrastructure`, checked by Deptrac on every build ([ADR 0001](docs/adr/0001-explicit-architecture.md)).
- **One aggregate, `VendingMachine`,** validates every rule before it changes anything, so a refusal leaves it untouched. Money is integer minor units ([ADR 0003](docs/adr/0003-money-and-configurable-coin-sets.md)); change is the fewest coins over bounded stock by dynamic programming ([ADR 0004](docs/adr/0004-change-calculation-over-bounded-stock.md)).
- **Commands return nothing.** What leaves the machine is a domain event, dispensed only after the save, so a failed save dispenses nothing ([ADR 0005](docs/adr/0005-domain-events-record-what-leaves-the-machine.md), [ADR 0006](docs/adr/0006-lightweight-cqrs-with-three-buses.md)).
- **Failures are named:** `CannotSellProduct::becauseExactChangeIsUnavailable`, with a stable error code per reason for any adapter to translate ([ADR 0002](docs/adr/0002-named-exceptions-for-error-handling.md)).
- **Concurrent runs lose no update:** optimistic versioning, checked inside one conditional `UPDATE` in the database, or under a lock file with an atomic rename in the JSON adapter ([ADR 0009](docs/adr/0009-relational-store-through-doctrine-dbal-is-the-default.md), [ADR 0007](docs/adr/0007-console-adapter-and-json-file-persistence.md)).

The full tour, with diagrams, is in [docs/architecture.md](docs/architecture.md); every decision is indexed in [docs/adr/](docs/adr/README.md).

### Reading path

Follow one token through the code:

1. [`bin/vending`](bin/vending) and [`config/services.php`](config/services.php): the composition root.
2. [`RunCommand`](src/Presentation/Console/RunCommand.php) and [`ActionParser`](src/Presentation/Console/ActionParser.php): text to commands.
3. [`SelectProductHandler`](src/Core/Component/Vending/Application/Command/SelectProductHandler.php): load, act, save, publish.
4. [`VendingMachine::selectProduct`](src/Core/Component/Vending/Domain/Machine/VendingMachine.php) and [`FewestCoinsChangeMaker`](src/Core/Component/Vending/Domain/Change/FewestCoinsChangeMaker.php): the rules.
5. [`DispenseWhatLeavesTheMachine`](src/Core/Component/Vending/Application/Subscriber/DispenseWhatLeavesTheMachine.php) and [`ConsoleDispenser`](src/Presentation/Console/ConsoleDispenser.php): what comes out.

## Tests

```bash
make build && make install
make qa          # composer audit, coding style, PHPStan (max), Deptrac, every test suite
```

| Level | Proves |
|---|---|
| Unit | value objects, the change maker (the cases where greedy fails, and an exhaustive search over random stocks that must pick the same coins), every invariant of the aggregate |
| Integration | use cases through the real buses; one repository contract run against the three adapters; a held database lock; two processes racing on one machine, on each store; the console's output and exit codes; the real `bin/vending` process |
| Specification | every acceptance criterion of the spec has exactly one scenario |
| Acceptance | one Behat scenario per acceptance criterion (`@AC-01` … `@AC-20`), written in the spec's words |
| Architecture | Deptrac: allowed dependencies, vendor-free Core |

Test doubles are hand-written stubs; no mocking framework. CI runs `make qa` and checks the production image's output (`make prod-check`) on every pull request. Run `make help` for every target, and append `RUN=` to run one on the host instead of Docker.

## How it was built

Spec-driven, in nine iterations, each a pull request with its plan in [docs/plans/](docs/plans/) ([process](docs/process.md)):

- The specification and each plan were written and approved before any code.
- From the domain iteration on, each plan went through an architecture review, and every pull request through a code review, by a reviewer without prior context; every finding was accepted or rejected by the developer, and the plans record which.
- Implementation was test-driven, with a commit per red and green step.

AI coding agents wrote much of the code and the reviews under that process. Every plan, every review outcome and every merge was a human decision. After the specification, `git log --first-parent main` shows one merge per iteration, each green.

## Trade-offs

- **More structure than five use cases need.** Buses, ports and a composition root cost files. They are what lets an HTTP API, a database or asynchronous dispensing arrive without touching the rules.
- **SQLite by default, PostgreSQL only by promise.** The SQL is portable and DBAL speaks both, but only SQLite is tested, and the table is created on first use instead of by migrations ([ADR 0009](docs/adr/0009-relational-store-through-doctrine-dbal-is-the-default.md)).
- **Two durable adapters for one port.** The JSON adapter stays beside the database one to show that a store is swapped by configuration alone.
- **A conflict refuses the action instead of retrying,** and the file write is atomic but not `fsync`ed. ADR 0007 states both and how each would evolve.
- **Dispensing after the save is not transactional.** If dispensing fails after a save, the sale is stored; the evolution is a transactional outbox (ADR 0006).

## What comes next

- An HTTP adapter on the same buses; PostgreSQL in the image, with Doctrine Migrations; retry on conflict as a bus middleware; an outbox for dispensing ([extension points](docs/architecture.md#extension-points)).
- Team hygiene left out of this delivery: base images and CI actions pinned to digests, Composer and Docker caching in CI, a pre-commit hook that checks only staged content.

## Licence

[MIT](LICENSE).
