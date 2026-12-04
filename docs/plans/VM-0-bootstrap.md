---
spec_file: docs/specs/0001-vending-machine.md
key: VM-0
---

# VM-0: Bootstrap the project (spec, tooling, Docker, CI and conventions)

## Status & Timestamps

- **Created:** 2026-12-04 19:30 · **Executed:** 2026-12-04 20:10 · **Verified:** —
- **Branch:** feature/VM-0-bootstrap · **State:** executed · **Verification evidence:** `make qa` green locally; CI run on the pull request.

## Revision History

### Revision 1 — 2026-12-04 19:50

- **Requested:** initial plan, approved together with spec 0001.
- **Result:** scope and checklist below.

## Description

No business rules are implemented in this iteration. It prepares everything the business iterations need:

- the approved specification;
- a reproducible environment;
- the quality gates;
- the conventions;
- the base architecture decisions.

## Relevant Facts

- Behat 4 reads its configuration only from `behat.php` or `behat.dist.php`. YAML configuration is no longer loaded.
- PHPUnit 13 fails on empty test suites by default. `failOnEmptyTestSuite="false"` is set until the first tests land in VM-1, where it is switched back.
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
- The production image stage is added in VM-3, together with the console entry point it runs.

### Follow-ups (not this PR)
- Switch PHPUnit back to `failOnEmptyTestSuite="true"` in VM-1.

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

### Verification & Closure (VER)
- [ ] VER-01 `make qa` green in CI on the pull request
- [ ] VER-02 Pull request reviewed and merged with `--no-ff`
