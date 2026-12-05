# Development process

This project follows a **spec-driven development** (SDD) workflow with human checkpoints. AI agents speed up the implementation, but every decision and every step is reviewed by a human before it lands.

## Spec-first and spec-anchored

- **Spec-first, per iteration.** The business specification ([spec 0001](specs/0001-vending-machine.md)) and the iteration plan are written and approved before any code. The plan quotes the part of the spec it covers.
- **Spec-anchored, for the product.** The spec stays in the repository as the living source of truth. Each acceptance criterion (`AC-nn`) is a Behat scenario with the same identifier. When a business rule changes, the spec and its tests change in the same pull request.
- It is not *spec-as-source*: code is written and reviewed, not generated from the spec.

## Test levels

| Level | Tool | Scope |
|---|---|---|
| Unit | PHPUnit (`tests/Unit`) | value objects, domain services and aggregate invariants |
| Integration | PHPUnit (`tests/Integration`) | use cases through the buses, repository adapters against a shared contract |
| Specification | PHPUnit (`tests/Specification`) | every acceptance criterion of the spec has exactly one tagged scenario |
| Acceptance | Behat (`features/`) | one scenario per acceptance criterion of the spec, through the console (AC-15 through two repositories, ADR 0007) |
| Architecture | Deptrac (`deptrac.yaml`) | allowed dependencies between layers, vendor-free Core |

## Iterations

Each iteration is one pull request with its plan in [`docs/plans/`](plans/):

| Key | Branch | Scope |
|---|---|---|
| VM-0 | `feature/VM-0-bootstrap` | Specification, tooling, Docker, CI, conventions and base ADRs. No business logic. |
| VM-1 | `feature/VM-1-domain-core` | Domain model: value objects, change maker, `VendingMachine` aggregate, domain events and exceptions. |
| VM-2 | `feature/VM-2-application` | Command and query buses, use cases, the `Dispenser` port, event publication and the in-memory repository with optimistic concurrency. |
| VM-3 | `feature/VM-3-infrastructure-cli` | JSON file repository with a shared contract test, console adapter, configuration presets and acceptance scenarios. |
| VM-4 | `feature/VM-4-delivery` | Production image, final README, [architecture overview](architecture.md), ADR review and polish. |
| VM-5 | `feature/VM-5-control-flow` | The *Control flow* convention (guard clauses, `match`, one level of nesting) and a behaviour-preserving refactor to it, guarded by characterisation tests. |
| VM-6 | `feature/VM-6-command-type` | Commands typed by a `Command` marker interface beside `Query` (ADR 0008); no `object` left standing for a command. |
| VM-7 | `feature/VM-7-walkthrough-batch` | The developer's code walkthrough in one batch: IDE inspection fixes, the shared version rule, a Doctrine DBAL store as the default beside the JSON one (ADR 0009), and hybrid autowiring (ADR 0010). |
| VM-8 | `feature/VM-8-walkthrough-round-2` | The walkthrough's second round: a map of where each concept lives, the Specification pattern in one real case, `SlotIsSoldOut`, used by the sale and by the status (ADR 0011), and a README section that tries every console option. |

## Cycle of an iteration

1. **Plan.** A single plan file per iteration (`docs/plans/VM-<n>-<slug>.md`), with:
   - the quoted spec;
   - relevant facts and open questions;
   - the plan of action by layer;
   - design decisions;
   - a checklist with stable item IDs (`DOM-03`, `APP-02`…).

   Changes to an approved plan are appended to its *Revision History*.
2. **Architecture review.** A reviewer with no prior context checks the plan against the architecture rules, DDD modelling, boundaries, input validation, concurrency and the project conventions. Each finding is accepted, downgraded or rejected by the developer.
3. **Plan approval.** Human checkpoint.
4. **Test-driven implementation.** Each checklist item is built red → green → refactor, with a commit per step on the feature branch.
5. **Documentation.** ADRs and the architecture overview are updated with the decisions taken.
6. **Pull request review.** A reviewer with no prior context reviews only the diff, the spec and the plan. Accepted findings become new checklist items.
7. **Merge.** Human checkpoint, then `git merge --no-ff` into `main`.

## Why red commits are fine

Failing tests are committed only on feature branches, as the visible red step of TDD. `main` only receives `--no-ff` merges of green pull requests. As a result, `git log --first-parent main` is always green and `git bisect --first-parent` keeps working.
