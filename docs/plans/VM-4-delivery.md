---
spec_file: docs/specs/0001-vending-machine.md
key: VM-4
---

# VM-4: Delivery (production image, README, architecture overview, ADR review)

## Status & Timestamps

- **Created:** 2026-12-05 11:40 · **Executed:** 2026-12-05 11:47 · **Verified:** 2026-12-05 12:10
- **Branch:** feature/VM-4-delivery · **State:** verified · **Verification evidence:** CI green on the pull request (`make qa`, `make prod-check`); review PRR-01 to PRR-08 resolved; merged with `--no-ff` (`9f5cf1e`)

## Revision History

### Revision 1 — 2026-12-05 11:43

- **Requested:** answers to Q1–Q8 and the architecture review (APPROVE WITH CHANGES, 0 🛑 · 5 ⚠️ · 3 💡). All findings AR-01 to AR-08 accepted by the developer; licence holder confirmed.
- **Result:**
  - The `prod` build installs without the autoloader, copies `src/`, then dumps the authoritative class map, all on the runtime's PHP 8.4 base, and checks the platform requirements (AR-01).
  - The image creates `var/state` owned by the runtime user; the README documents `-i` for standard input and `--user` for a host mount (AR-02).
  - `make demo` is for people; `make prod-check` compares the exact output, standard error and exit code on a throwaway volume, and runs in CI (AR-03).
  - The README adds how the statement was read, a reading path through the code, and the AI-assisted process with human checkpoints (AR-04).
  - Traceability: exactly one scenario tagged `@AC-nn` per `AC-nn` of the spec, in its own `specification` suite; `conventions.md` and `process.md` corrected (AR-05).
  - `docs/architecture.md` is the single design tour with two diagrams; the ADR review fixes only false statements (AR-06).
  - `.dockerignore` becomes an allow-list; MIT `LICENSE` (AR-07).
  - Checklist completed (AR-08).
  - Plan approved. The control-flow refactor agreed on the same day is a separate iteration, VM-5, after this one.

### Revision 2 — 2026-12-05 12:06

- **Requested:** pull request review (APPROVE WITH CHANGES, 0 🛑 · 2 ⚠️ · 6 💡). PRR-01 to PRR-04 and PRR-06 to PRR-08 accepted; PRR-05 accepted in part (the base image's extra PHP tools stay).
- **Result:**
  - The traceability reader scans features recursively, counts every scenario keyword (`Example` included), refuses a criterion tag on a Feature or an Examples table, and refuses a criterion line written in another format; its own tests prove each case (PRR-01).
  - README claims match the repository: architecture reviews from the domain iteration on, exit codes beyond 1 and 2, the `fsync` evolution now in ADR 0007, one merge per iteration after the specification (PRR-02).
  - `make demo` stops on the first failure; `make prod-check` also covers standard input, the Euro machine and `status` (PRR-03, PRR-04).
  - The image uses the production `php.ini` with errors on standard error, and an absolute entry point (PRR-05).
  - `CoinInserted` is described as a recorded fact without a subscriber (PRR-06).
  - Stale statements fixed in `RunCommand`, ADR 0003, this plan and `CLAUDE.md` (PRR-07).
  - Every row of "How the statement was read" cites the criterion that tests it (PRR-08).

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

- **Q1 → accepted, fixed (AR-01, AR-02).** Stages: `vendor` on `php:8.4-cli-alpine` with the Composer binary: `composer install --no-dev --no-autoloader --no-scripts`, copy `src/`, `composer dump-autoload --no-dev --classmap-authoritative`, `composer check-platform-reqs --no-dev`. `prod` on `php:8.4-cli-alpine`: copies `bin/`, `config/`, `src/`, `vendor/` and `composer.json`; creates a non-root `app` user and `var/state` owned by it; `VOLUME /app/var/state`; `ENTRYPOINT ["bin/vending"]`. `config/*.php` are loaded by path, so the class map does not affect them.
- **Q2 → accepted (AR-03).** `make prod` builds the image `vending-machine:prod`; `make demo` runs the three challenge examples and `status` on a throwaway volume and prints them.
- **Q3 → changed (AR-03).** `make prod-check` runs the three examples on a uniquely named volume, compares each standard output exactly, requires an empty standard error and exit code 0, and removes the volume. CI runs it after `make qa`. It catches packaging faults; behaviour stays proven by Behat and `VendingProcessSmokeTest`.
- **Q4 → accepted with additions (AR-04, AR-06).** Short README: what it is, `make demo`, usage (with `docker run -i` and `--user`), how the statement was read (links to the BRs that settle the open points), a reading path (`bin/vending` → `RunCommand` → `ActionParser` → command bus → handler → aggregate → event → `Dispenser`), how it is tested, the process (spec-driven, AI-assisted, every plan and pull request approved by a human, `git log --first-parent main`), trade-offs and what comes next. Design detail links to `docs/architecture.md` and the ADRs.
- **Q5 → reduced (AR-06).** `docs/architecture.md` is the single design tour: a layers diagram (with the Deptrac rules) and a sequence diagram of a sale from the console to the dispenser, including the locked save; then ports and adapters, concurrency, and extension points.
- **Q6 → narrowed (AR-06).** The ADR review fixes statements that are false today; dated references to iterations in accepted ADRs stay as history. `docs/adr/README.md` indexes them.
- **Q7 → accepted, exact (AR-05).** Rule: every `- **AC-nn:**` line of the spec has exactly one Behat scenario tagged `@AC-nn` (a Scenario Outline counts once; tags on a Feature do not count), and no scenario tags an AC the spec lacks. The test lives in `tests/Specification/` as its own PHPUnit suite, `specification`, run by `make test`.
- **Q8 → accepted.** Pinned images and actions, CI caching and a staged-only pre-commit hook stay out, listed in the README.

## Plan of Action

### Delivery (Docker, Makefile, CI)
- `Dockerfile`: `vendor` stage (Composer, no dev dependencies, authoritative class map) and `prod` stage (runtime files only, non-root, entry point `bin/vending`, state volume). `.dockerignore` keeps tests, docs and caches out of the context.
- `Makefile`: `prod` and `demo` (Q2).
- CI: build the `prod` stage and run `make prod-check` (Q3, AR-03).

### Traceability
- `tests/Specification/AcceptanceCriteriaTraceabilityTest.php`, its own `specification` suite: spec ↔ `features/**/*.feature` tags (Q7, AR-05).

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
- VM-5: control-flow refactor (`match`, guard clauses, one level of nesting, named conditions), approved on 2026-12-05.

## Implementation Checklist

### Preparation (PRE)
- [x] PRE-01 Answers to Q1–Q8 recorded in Implementation Nuances (2026-12-05 11:43)
- [x] PRE-02 Architecture review done and its findings triaged (2026-12-05 11:43)
- [x] PRE-03 Plan approved (Revision 1) (2026-12-05 11:43)

### Delivery (DEL)
- [x] DEL-01 `prod` image: no dev dependencies, authoritative class map built after `src/` on PHP 8.4, platform check, runtime files only, non-root, writable `var/state` volume, `bin/vending` entry point (Q1, AR-01, AR-02) (2026-12-05 11:47)
- [x] DEL-02 `make prod` and `make demo` (Q2) (2026-12-05 11:47)
- [x] DEL-03 `make prod-check` with exact output, empty stderr and exit code 0 on a throwaway volume; run in CI (Q3, AR-03) (2026-12-05 11:47)
- [x] DEL-04 `.dockerignore` as an allow-list; MIT `LICENSE` (AR-07) (2026-12-05 11:47)

### Traceability (TRC)
- [x] TRC-01 Spec ↔ Behat traceability test in the `specification` suite (Q7, AR-05) (2026-12-05 11:47)

### Documentation (DOC)
- [x] DOC-01 Final README with the statement's reading, a code reading path and the process (Q4, AR-04) (2026-12-05 11:47)
- [x] DOC-02 `docs/architecture.md` (Q5) (2026-12-05 11:47)
- [x] DOC-03 ADR review and `docs/adr/README.md` (Q6) (2026-12-05 11:47)
- [x] DOC-04 Stale comments in code and tests; false statements in ADRs; `CLAUDE.md`, `conventions.md` (scenarios are tagged) and `process.md` (test levels, AC-15) updated (AR-05, AR-06) (2026-12-05 11:47)
- [x] DOC-05 VM-3 plan VER-02 marked (2026-12-05 11:47)

### Pull Request Review Items (PRR)
- [x] PRR-01 Traceability reader as strict as Behat (2026-12-05 12:06)
- [x] PRR-02 README claims match the repository (2026-12-05 12:06)
- [x] PRR-03 `make demo` stops on failure (2026-12-05 12:06)
- [x] PRR-04 `prod-check` covers stdin, euro and status (2026-12-05 12:06)
- [x] PRR-05 Production `php.ini`, errors on stderr, absolute entry point (2026-12-05 12:06)
- [x] PRR-06 `CoinInserted` described accurately (2026-12-05 12:06)
- [x] PRR-07 Stale statements fixed (2026-12-05 12:06)
- [x] PRR-08 Every reading of the statement cites its criterion (2026-12-05 12:06)

### Verification & Closure (VER)
- [x] VER-01 `make qa` green in CI on the pull request (2026-12-05 12:07)
- [x] VER-02 Pull request review resolved and merged with `--no-ff` (2026-12-05 12:10)

### Definition of Done (DOD)
- [x] DOD-01 `make demo` runs the three challenge examples with Docker and Make only (2026-12-05 11:47)
- [x] DOD-02 Every document describes the code as it is; no "later" or "VM-n" promise left unkept (2026-12-05 11:47)
