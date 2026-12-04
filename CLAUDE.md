# CLAUDE.md

Guidance for AI coding agents working in this repository.

## Read first

- [`docs/specs/0001-vending-machine.md`](docs/specs/0001-vending-machine.md): business rules (`BR-nn`) and acceptance criteria (`AC-nn`).
- [`docs/conventions.md`](docs/conventions.md): naming, errors, style, tests and git rules.
- [`docs/process.md`](docs/process.md): the spec-driven workflow and its human checkpoints.
- [`docs/adr/`](docs/adr/): architecture decisions. Follow them; propose a new ADR to change one.
- The plan of the current iteration in [`docs/plans/`](docs/plans/).

## Non-negotiable rules

- **Semantic names**: every name says what, never how.
- **Named exceptions**: `CannotDoSomething::becauseReason(...)`, each with its own message, context getters and `errorCode()`.
- **Layers**: `Presentation → Core ← Infrastructure`. The Core never uses vendor code. Check with `make arch`.
- **Money** is integer minor units in `Money`, never `float`.
- **TDD**: red → green → refactor, one commit per step, on feature branches only.
- **Human checkpoints**: stop at every checkpoint of the plan and wait for explicit approval. Never commit to `main` directly, merge without approval, or rebase or force-push shared branches.
- **No company names** anywhere in code, docs or commit messages.
- Everything in the repository is written in English.

## Commands

```bash
make build      # build the Docker dev image
make install    # composer install
make qa         # coding style + PHPStan + Deptrac + all tests (what CI runs)
make test       # unit, integration and acceptance suites
make cs-fix     # fix the coding style
make hooks      # install the pre-commit hook
```

Append `RUN=` to run a target on the host instead of Docker, for example `make test RUN=`.
