# Vending Machine

A vending machine model built as a long-lived, extensible foundation: Domain-Driven Design, ports & adapters (Explicit Architecture) and command–query separation, driven from the command line.

> 🚧 Work in progress. The full README (usage, design overview, trade-offs) arrives with the final iteration.

## Requirements

- Docker with Compose v2, and GNU Make.
- Optional, to run the tools on the host: PHP 8.4 and Composer 2. The pre-commit hook (`make hooks`) runs on the host, so it needs them.

## Getting started

```bash
make build      # build the Docker dev image
make install    # install the Composer dependencies
make qa         # coding style, static analysis, architecture rules and every test suite
```

Run `make help` to list every target. Append `RUN=` to run a target on the host instead of Docker, for example `make test RUN=`.

## Usage

```bash
bin/vending run "1, 0.25, 0.25, GET-SODA"     # -> SODA
bin/vending run "0.10, 0.10, RETURN-COIN"     # -> 0.10, 0.10
bin/vending run "1, GET-WATER"                # -> WATER, 0.25, 0.10
echo "1, GET-JUICE" | bin/vending run         # the sequence can come from standard input
bin/vending run "SERVICE WATER=10 0.25=20"    # set stock and coin tubes, collect the cash box
bin/vending status                            # balance, products, coin tubes and cash box
bin/vending --machine=euro run "0.50, 0.20, GET-WATER"   # the same machine with Euro coins
make reset                                    # forget every machine
```

In Docker, prefix the commands with `docker compose run --rm app`.

- **Actions:** coin amounts (`0.05`, `0.10`, `0.25`, `1`), `GET-WATER`, `GET-JUICE`, `GET-SODA`, `RETURN-COIN` and `SERVICE [<SELECTOR>=units …] [<coin>=count …]`, separated by commas or new lines.
- **Output:** what leaves the machine on standard output (`-> …`), refusals on standard error (`! <message> [<ERROR_CODE>]`). A refused action does not stop the sequence.
- **Exit codes:** `0` the sequence ran (refusals included), `1` storage failure, `2` usage error.
- **State:** each machine is stored in `var/state/<id>.json` (`VENDING_STATE_DIR` to change it) and installed from its preset in `config/machines.php` the first time it is used.

## Documentation

- [Specification](docs/specs/0001-vending-machine.md): business rules and acceptance criteria.
- [Architecture decisions](docs/adr/).
- [Conventions](docs/conventions.md) and [development process](docs/process.md).
