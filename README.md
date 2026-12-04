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

## Documentation

- [Specification](docs/specs/0001-vending-machine.md): business rules and acceptance criteria.
- [Architecture decisions](docs/adr/).
- [Conventions](docs/conventions.md) and [development process](docs/process.md).
