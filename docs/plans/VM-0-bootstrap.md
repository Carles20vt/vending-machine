---
spec_file: docs/specs/0001-vending-machine.md
key: VM-0
---

# VM-0: Bootstrap the project (spec, tooling, Docker, CI and conventions)

## Status & Timestamps

- **Created:** 2026-12-04 19:30 · **Executed:** 2026-12-04 20:10 · **Verified:** 2026-12-04 20:19
- **Branch:** feature/VM-0-bootstrap · **State:** complete · **Verification evidence:** `make qa` green locally and in CI (https://github.com/Carles20vt/vending-machine/actions/runs/47406854015).

## Revision History

### Revision 1 — 2026-12-04 19:50

- **Requested:** initial plan, approved together with spec 0001.
- **Result:** scope and checklist below.

### Revision 2 — 2026-12-04 20:15

- **Requested:** pull request review (APPROVE WITH CHANGES), PRR-01 to PRR-12, all accepted. PRR-05 and PRR-11 are accepted in part.
- **Result:** added the *PR Review Items* section. Moved the `failOnEmptyTestSuite` switch from VM-1 to VM-3 (PRR-07). Added follow-ups for `bin/` coverage, image pinning and CI caching.

## Description

No business rules are implemented in this iteration. It prepares everything the business iterations need:

- the approved specification;
- a reproducible environment;
- the quality gates;
- the conventions;
- the base architecture decisions.

## Relevant Facts

- Behat 4 reads its configuration only from `behat.php` or `behat.dist.php`. YAML configuration is no longer loaded.
- PHPUnit 13 fails on empty test suites by default. `failOnEmptyTestSuite="false"` is set until every suite has tests: the integration suite only gets tests in VM-3, so it is switched back there (PRR-07).
- Deptrac and PHP-CS-Fixer caches are written under `var/cache/`, which is ignored by git.

## Plan of Action

### Tooling
- Composer project for PHP 8.4 with PSR-4 autoload (`App\` → `src/`, `App\Tests\` → `tests/`).
- PHPUnit (unit and integration suites), Behat (acceptance), PHPStan at level max with strict rules, PHP-CS-Fixer (PER-CS 3.0) and Deptrac (Explicit Architecture layers).

### Operations
- Docker dev image (PHP 8.4 CLI, pcov, Composer, non-root user) and a compose service.
- Makefile with the quality gates. `make qa` is what CI runs.
- Pre-commit hook: lint and coding style, no tests.
- GitHub Actions running `make qa` on pushes to `main` and on pull requests.

### Documentation
- Conventions, development process, ADR 0001 (Explicit Architecture) and ADR 0002 (named exceptions).

### Design decisions
- The production image stage is added in VM-3, together with the console entry point it runs. Moved to VM-4 (VM-3 plan, AR-10).

### Follow-ups (not this PR)
- VM-3: switch PHPUnit back to `failOnEmptyTestSuite="true"` (PRR-07). Done earlier, in VM-2 (DOD-02).
- VM-3: add `bin/` to PHPStan and to the PHP-CS-Fixer finder when the console entry point exists (PRR-06). Done in VM-3 (TOOL-01).
- Later: pin base images and actions to digests or SHAs, and add Composer and Docker layer caching to CI (PRR-11, part not taken).
- Later: check only the staged content in the pre-commit hook (PRR-05, part not taken).

## Implementation Checklist

### Pre-Flight (PRE)
- [x] PRE-01 Spec 0001 approved and committed (2026-12-04 19:54)

### Setup (SET)
- [x] SET-01 Composer project and dev dependencies (2026-12-04 20:00)
- [x] SET-02 PHPUnit, Behat, PHPStan, PHP-CS-Fixer and Deptrac configuration (2026-12-04 20:02)

### Operations (OPS)
- [x] OPS-01 Docker dev image and compose service (2026-12-04 20:03)
- [x] OPS-02 Makefile quality gates and pre-commit hook (2026-12-04 20:03)
- [x] OPS-03 GitHub Actions CI (2026-12-04 20:03)

### Documentation (DOC)
- [x] DOC-01 Conventions, process, ADR 0001, ADR 0002, CLAUDE.md and README (2026-12-04 20:10)

### PR Review Items (PRR)
- [x] PRR-01 Allow Presentation → Domain in Deptrac (adapters catch domain exceptions) (2026-12-04 20:17)
- [x] PRR-02 Fail Deptrac on uncovered vendor dependencies; drop the dead `Redis` pattern (2026-12-04 20:17)
- [x] PRR-03 Fix the contradiction about `Port` in ADR 0001 (2026-12-04 20:17)
- [x] PRR-04 Export UID/GID from the Makefile; reuse an existing group in the Dockerfile (2026-12-04 20:17)
- [x] PRR-05 Pre-commit hook: NUL-safe file list, clear message without `vendor/`, README note (2026-12-04 20:17)
- [x] PRR-06 PHPStan also analyses `config/` and the root PHP config files (2026-12-04 20:17)
- [x] PRR-07 Document the empty-suite switch for VM-3 (plan) (2026-12-04 20:17)
- [x] PRR-08 CI: read-only `permissions`; cancel in-progress runs only on pull requests (2026-12-04 20:17)
- [x] PRR-09 Align process.md, conventions.md and CLAUDE.md wording (2026-12-04 20:17)
- [x] PRR-10 ADR 0002: the Messenger detail is conditional on the bus decision (VM-2) (2026-12-04 20:17)
- [x] PRR-11 Composer: `php: ~8.4.0` with `config.platform.php` (2026-12-04 20:17)
- [x] PRR-12 Remove the empty `tests/Architecture`, document Deptrac as the architecture test level; add `composer validate --strict` and `composer audit` to `qa` (2026-12-04 20:17)

### Verification & Closure (VER)
- [x] VER-01 `make qa` green in CI on the pull request (2026-12-04 20:19)
- [x] VER-02 Pull request reviewed (APPROVE WITH CHANGES, PRR-01..12 applied) and merged with `--no-ff` (2026-12-04 20:19)
