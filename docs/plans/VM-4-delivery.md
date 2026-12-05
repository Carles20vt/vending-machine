---
spec_file: docs/specs/0001-vending-machine.md
key: VM-4
---

# VM-4: Delivery (production image, README, architecture overview, ADR review)

## Status & Timestamps

- **Created:** 2026-12-05 11:45 · **Executed:** — · **Verified:** —
- **Branch:** feature/VM-4-delivery · **State:** draft · **Verification evidence:** —

## Revision History

_No revisions yet._

## Table of Contents

1. Description · 2. Relevant Facts · 3. Implementation Nuances · 4. Plan of Action · 5. Implementation Checklist

## Description

Quoted from spec 0001; this text is never edited. This iteration adds no business rule: it makes the delivered machine easy to run, to review and to extend.

> The vending machine is simple today, but the code is meant as a foundation that many engineers will extend for years.
>
> - **AC-01 … AC-20:** every acceptance criterion, each as a Behat scenario with the same identifier.
> - Out of scope: interfaces other than the command line (an HTTP adapter is a documented future extension).

And from [`docs/process.md`](../process.md): *VM-4 — Final README, architecture overview, ADR review and polish.*

## Relevant Facts

- The Docker image has only a `dev` stage (PHP CLI, pcov, Composer, git). The `prod` stage was moved here from VM-0 and VM-3 (VM-3 AR-10).
- The runtime dependencies are `symfony/console`, `symfony/dependency-injection` and `symfony/messenger`; everything else is dev-only. `bin/vending` stores state under `var/state` unless `VENDING_STATE_DIR` is set.
- The README is a placeholder ("Work in progress") plus the usage section of VM-3. There is no architecture overview; the design lives in seven ADRs and the plans.
- 🚧 **Stale comments** written before the code they describe existed:
  - `MessengerBusFactory` ("later the DI container"), `VendingApplication` test helper ("as the console will compose it in VM-3");
  - unit tests that point to VM-3 as future (`VendingMachineReconstituteTest`, `VendingMachineRepositoryExceptionsTest`, `VendingMachineInstallTest`, `VendingMachineLifecycleTest`);
  - ADR 0003, 0005 and 0006 mention iterations ("VM-2", "VM-3") as future work.
- DOD-01 of every plan ("every AC has a test that names it") is checked by hand today.
- The VM-3 plan still has VER-02 open, because the merge commit cannot be followed by a commit on `main`.
- The repository history contains no company names (checked over every commit and message on 2026-12-05). Delivery means making the repository public, which the developer does outside this PR.
- The CI runs `make build`, `make install` and `make qa` on every pull request and on `main`.

**Questions for the developer (one batch), each with a recommended answer:**

| # | Question | Recommendation |
|---|---|---|
| Q1 | What goes in the production image, and how is it run? | A `prod` stage from `php:8.4-cli-alpine`: `composer install --no-dev --classmap-authoritative` in a build stage, then only `bin/`, `config/`, `src/` and `vendor/` copied in; non-root user; `ENTRYPOINT ["bin/vending"]`; state in a volume at `/app/var/state`. Run with `docker run --rm -v vending-state:/app/var/state vending-machine run "1, GET-WATER"`. |
| Q2 | How do reviewers try it in one command? | `make demo`: builds the `prod` image and runs the three challenge examples plus `status` against a throwaway volume. `make prod` builds the image only. |
| Q3 | Is the production image tested? | Yes: CI builds the `prod` stage and runs `make demo`, asserting the three expected outputs, so a broken image fails the pull request. |
| Q4 | What does the final README contain? | For a reviewer with ten minutes: what it is and the one-line demo; usage; a short design tour (layers, the sale flow, change making, concurrency) linking to the ADRs; how it is tested and how to read the history (`git log --first-parent main`); trade-offs and what comes next. Detail stays in the ADRs and `docs/architecture.md`. |
| Q5 | What does `docs/architecture.md` contain? | Mermaid diagrams GitHub renders: the layers and their allowed dependencies (Deptrac), the components of the Vending context, the sequence of a sale from the console to the dispenser, and the save with its lock. Then ports and adapters as a table, the extension points (HTTP adapter, database repository, outbox, asynchronous subscribers, retry on conflict) and where each would go. |
| Q6 | What does the ADR review cover? | Consistency only, no new decisions: statuses, cross-references, statements made stale by later iterations, and names that changed. Plus `docs/adr/README.md`, an index with one line per ADR. |
| Q7 | Should traceability be automated? | Yes: a PHPUnit test reads the spec and fails if an `AC-nn` has no Behat scenario tagged `@AC-nn`, or a scenario tags an AC the spec does not have. DOD-01 becomes a gate instead of a checkbox. |
| Q8 | And the VM-0 "later" items (pinned images and actions, CI caching, staged-only pre-commit)? | Left out; listed under "What comes next" in the README. They help a team, not the review. |

## Implementation Nuances

_Filled in after the developer answers Q1–Q8 and the architecture review is triaged._

## Plan of Action

### Delivery (Docker, Makefile, CI)
- `Dockerfile`: `vendor` stage (Composer, no dev dependencies, authoritative class map) and `prod` stage (runtime files only, non-root, entry point `bin/vending`, state volume). `.dockerignore` keeps tests, docs and caches out of the context.
- `Makefile`: `prod` and `demo` (Q2).
- CI: build the `prod` stage and run `make demo` with its expected output (Q3).

### Traceability
- `tests/Integration/Specification/AcceptanceCriteriaTraceabilityTest.php`: spec ↔ `features/*.feature` tags (Q7).

### Documentation
- `README.md`: final version (Q4).
- `docs/architecture.md`: overview and diagrams (Q5).
- ADR review and `docs/adr/README.md` (Q6).
- Stale comments in code and tests rewritten to describe what is, not what will be.
- `CLAUDE.md` commands list `make demo` and `bin/vending`; `process.md` links the architecture overview.
- VM-3 plan: VER-02 marked.

### Follow-ups (not this PR)
- The developer makes the repository public and shares the link.
- Pinned images and actions, CI caching, staged-only pre-commit hook (Q8).

## Implementation Checklist

### Preparation (PRE)
- [ ] PRE-01 Answers to Q1–Q8 recorded in Implementation Nuances
- [ ] PRE-02 Architecture review done and its findings triaged
- [ ] PRE-03 Plan approved

### Delivery (DEL)
- [ ] DEL-01 `prod` image: no dev dependencies, runtime files only, non-root, `bin/vending` entry point, state volume (Q1)
- [ ] DEL-02 `make prod` and `make demo` (Q2)
- [ ] DEL-03 CI builds the `prod` image and checks the demo output (Q3)

### Traceability (TRC)
- [ ] TRC-01 Spec ↔ Behat traceability test (Q7)

### Documentation (DOC)
- [ ] DOC-01 Final README (Q4)
- [ ] DOC-02 `docs/architecture.md` (Q5)
- [ ] DOC-03 ADR review and `docs/adr/README.md` (Q6)
- [ ] DOC-04 Stale comments in code, tests and ADRs; `CLAUDE.md` and `process.md` updated
- [ ] DOC-05 VM-3 plan VER-02 marked

### Verification & Closure (VER)
- [ ] VER-01 `make qa` green in CI on the pull request
- [ ] VER-02 Pull request review resolved and merged with `--no-ff`

### Definition of Done (DOD)
- [ ] DOD-01 A reviewer can run the three challenge examples with one command and Docker only
- [ ] DOD-02 Every document describes the code as it is; no "later" or "VM-n" promise left unkept
