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

The named volume keeps the machine between runs. To store it in a host directory instead, add `--user "$(id -u):$(id -g)"` so the container can write there. With PHP 8.4 and Composer on the host, `bin/vending` works directly (`composer install` first).

- **Actions:** coins (`0.05`, `0.10`, `0.25`, `1`), `GET-WATER`, `GET-JUICE`, `GET-SODA`, `RETURN-COIN`, and `SERVICE [<SELECTOR>=units …] [<coin>=count …]`, separated by commas or new lines.
- **Output:** what leaves the machine on standard output (`-> …`), refusals on standard error (`! <message> [<ERROR_CODE>]`). A refused action does not stop the sequence; a refused coin is given back.
- **Storage:** an SQLite database, `vending.sqlite` in the state directory, by default. `VENDING_STORAGE=json` keeps one JSON file per machine instead (`docker run -e VENDING_STORAGE=json …`, or `make demo VENDING_STORAGE=json`), and `VENDING_DATABASE_URL` points the database elsewhere. On the host, `VENDING_STATE_DIR` sets the state directory.
- **Exit codes:** `0` the sequence ran (refusals included), `2` usage error (unknown machine, empty input, unknown storage), anything else a failure: `1` for storage, or for an unexpected error such as an invalid preset.
- **Machines:** `default` (the challenge's coins) and `euro`, installed from `config/machines.php` the first time they are used; `make reset` forgets them on the host.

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

Spec-driven, in eight iterations, each a pull request with its plan in [docs/plans/](docs/plans/) ([process](docs/process.md)):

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
