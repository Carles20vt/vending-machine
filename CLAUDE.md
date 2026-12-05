# CLAUDE.md

Guidance for AI coding agents working in this repository.

## Read first

- [`docs/specs/0001-vending-machine.md`](docs/specs/0001-vending-machine.md): business rules (`BR-nn`) and acceptance criteria (`AC-nn`).
- [`docs/conventions.md`](docs/conventions.md): naming, errors, style, tests and git rules.
- [`docs/process.md`](docs/process.md): the spec-driven workflow and its human checkpoints.
- [`docs/adr/`](docs/adr/): architecture decisions. Follow them; propose a new ADR to change one.
- [`docs/architecture.md`](docs/architecture.md): the design tour.
- The plan of the current iteration in [`docs/plans/`](docs/plans/).

## Non-negotiable rules

- **Semantic names**: every name says what, never how.
- **Named exceptions**: `CannotDoSomething::becauseReason(...)`, each with its own message, `errorCode()` and `context()`.
- **Layers**: `Presentation → Core ← Infrastructure`. The Core never uses vendor code. Check with `make arch`.
- **Money** is integer minor units in `Money`, never `float`.
- **Control flow**: guard clauses first, `match` (with boolean, named arms) to choose among cases, one level of nesting per method, named conditions. See [`docs/conventions.md`](docs/conventions.md#control-flow).
- **TDD**: red → green → refactor, one commit per step, on feature branches only.
- **Human checkpoints**: stop at every checkpoint of the plan and wait for explicit approval. Never commit to `main` directly, merge without approval, or rebase or force-push shared branches.
- **No company names** anywhere in code, docs or commit messages.
- Everything in the repository is written in English.

## Commands

```bash
make build      # build the Docker dev image
make install    # composer install
make qa         # composer audit + coding style + PHPStan + Deptrac + all tests (what CI runs)
make test       # unit, integration, specification and acceptance suites
make cs-fix     # fix the coding style
make hooks      # install the pre-commit hook
make demo       # build the production image and run the challenge examples
make prod-check # check the production image's exact output (CI runs it)
```

Append `RUN=` to run a target on the host instead of Docker, for example `make test RUN=`. On the host, `bin/vending run "1, GET-WATER"` drives the machine (`VENDING_STATE_DIR` sets where it is stored).
