---
spec_file: docs/specs/0001-vending-machine.md
key: VM-5
---

# VM-5: Readable control flow (`match`, guard clauses, one level of nesting)

## Status & Timestamps

- **Created:** 2026-12-05 12:15 · **Executed:** 2026-12-05 12:27 · **Verified:** 2026-12-05 12:46
- **Branch:** feature/VM-5-control-flow · **State:** verified · **Verification evidence:** CI green on pull request #6 (`make qa`, `make prod-check`); `tools/control-flow-scan.php` 0 breaches

## Revision History

### Revision 1 — 2026-12-05 12:18

- **Requested:** answers to Q1–Q7 and the architecture review (APPROVE WITH CHANGES, 0 🛑 · 6 ⚠️ · 2 💡). All findings AR-01 to AR-08 accepted by the developer.
- **Result:**
  - Q7 changed: the exhaustive-search test already exists (VM-1); it is extended to compare the exact coins, tie-break included (AR-01).
  - The change maker is split into two methods with a named tie-break predicate, reading only the previous table (AR-02).
  - `ErrorPresenter::exitCodeFor()` returns `?int`; the commands `?? throw`, write the error line only after the decision, and the token loop keeps `isStorageFailure()` (AR-03).
  - The parser computes the amount once before the `match`; which error wins in a malformed `SERVICE` is pinned before the refactor (AR-04).
  - The rule defines what counts as a level of nesting; the candidate list is corrected; DOD-01 is evidenced by a one-off AST scan (AR-05).
  - `match (true)` arms must be booleans; the claim about PHPStan is corrected (AR-06).
  - Each refactor item names its hand-made mutations and the test that kills each (AR-07).
  - Optional items marked; no extraction of single expressions just to reduce depth; `array_values` where a list is promised (AR-08).
  - Plan approved.

### Revision 2 — 2026-12-05 12:42

- **Requested:** pull request review (APPROVE WITH CHANGES, 0 🛑 · 3 ⚠️ · 4 💡). PRR-01 to PRR-07 accepted; PRR-06 resolved by simplifying instead of reverting, because the version on `main` is not a guard under the agreed rule.
- **Result:**
  - The nesting rule says what the scan checks: a guard never adds a level, a `try` whose every `catch` is a single `throw` adds none, a closure is measured on its own. The scan is committed as `tools/control-flow-scan.php` and also checks rules 4 and 5 (PRR-01).
  - The nine unnamed compound conditions in `src/` have names; a new test pins that a list field stored as an object is unreadable (PRR-02).
  - The exhaustive search draws amounts the stock can pay, runs 1000 cases and asserts at least 50 ties (PRR-03).
  - The statements about green commits name the planned red step (PRR-04).
  - `SERVICE` glued to its first pair is pinned as unrecognised (PRR-05).
  - `CoinTubes::deposit` decides once that a coin without a tube has no room (PRR-06).
  - This plan and the VM-4 plan are consistent (PRR-07).

## Table of Contents

1. Description · 2. Relevant Facts · 3. Implementation Nuances · 4. Plan of Action · 5. Implementation Checklist

## Description

No business rule changes. This iteration makes the control flow read like the rules it implements, and records the style as a project convention. Requested by the developer on 2026-12-05, after reviewing `ActionParser`:

> Many nested `if`s, for example in `ActionParser`. Use `match (true)` and similar patterns. Propose a project rule and refactor the existing code: more readable and semantic.

The behaviour stays exactly as spec 0001 describes it; every refactor is covered by the existing unit, integration, specification and acceptance tests.

## Relevant Facts

- Two patterns live in the code, and they need different treatment:
  - **Guard clauses** (`if (…) { throw …; }` at the top of a method, or `?? throw`). They dominate the domain (`VendingMachine::insertCoin`, `selectProduct`) and are already flat: validate, then mutate (ADR 0002, rule 5). `match` would not improve them.
  - **Decision chains and real nesting**, which this iteration removes.
- Candidates found:
  - `ActionParser::commandFor`: a chain of `if … return` choosing the command; `serviceFor`: three `if`s inside a `foreach`.
  - `RunCommand::execute` and `StatusCommand::execute`: the same decision "which exit code for this failure" written twice; `RunCommand`'s loop holds a `try` and three `if`s.
  - `FewestCoinsChangeMaker::makeChangeFor`: three nested loops with `if`s inside (the dynamic programme).
  - `MessengerBusFactory::messageBus` (a loop inside a loop).
  - `CoinCollection::without` (`if/else` inside a loop), `CoinSet::dispensableCoins` (a filtering loop).
  - Already compliant, refactored only if clearer (optional): `AmountNotation::of`, `VendingMachine::service`, `CoinTubes::deposit` (AR-05, AR-08).
- `JsonFileVendingMachineRepository::assertMachineCanBeSaved` is three guards that throw; it stays guards (its conditions get names in PRR-02).
- PHP 8.4: `match` compares strictly (`===`) and throws `UnhandledMatchError` on an unhandled value. In `match (true)` an arm that returns `1` (as `preg_match` does) never matches; PHPStan does not report it (AR-06).
- The change maker already has an exhaustive-search test (VM-1, 300 seeded cases) comparing the number of coins; the tie-break among equally short combinations is pinned by one example only (AR-01).

**Questions for the developer (one batch), each with a recommended answer:**

| # | Question | Recommendation |
|---|---|---|
| Q1 | What is the rule? | A *Control flow* section in `docs/conventions.md`: (1) guard clauses first, never turned into `match`; (2) choosing a value among cases is a `match` — `match ($value)` for discrete values, `match (true)` for classifications whose arms are named conditions; `default` only when it is a real case, often `throw`; (3) one level of nesting per method — a loop may hold a guard, anything deeper is a private method named after what it computes; (4) no `else` after `return` or `throw`, no `elseif` chains; (5) compound conditions get a name (a private predicate or a variable). |
| Q2 | Is it enforced by a tool? | No new tool (phpmd or similar). The rule is reviewed in pull requests, like semantic naming; `CLAUDE.md` lists it among the non-negotiable rules. |
| Q3 | How is the parser's grammar expressed? | `match (true)` over named predicates (`isCoin`, `isCoinReturn`, `isProductSelection`, `isService`) with `default => throw CannotParseAction::…`, so it reads like the grammar table of ADR 0007. A backed enum of action kinds would be exhaustive but adds a type the parser alone uses. |
| Q4 | Where does the exit-code decision live? | `ErrorPresenter::exitCodeFor(VendingMachineException): int` with `match (true)`: usage errors → 2, storage failures → 1, anything else is rethrown by the command. Both commands use it. |
| Q5 | Is the change maker refactored? | Yes, by extraction only: the inner loop becomes `fewestCoinsToPay(...)`, so `makeChangeFor` keeps one level of nesting. The algorithm and its tie-breaking do not change, and `FewestCoinsChangeMakerTest` (including the greedy dead ends) guards it. |
| Q6 | How is "no behaviour change" proven? | Every step is a refactor commit with the whole suite green (`make qa`), no test edited except to follow a renamed private seam. Guards that move are re-checked by mutation. |
| Q7 | Add the brute-force oracle test for the change maker, which the original proposal mentioned and was never built? | Yes, as one test item: for every amount up to 2.00 over small random stocks, compare `FewestCoinsChangeMaker` with an exhaustive search (fewest coins, and `null` exactly when no combination exists). It protects the refactor of Q5 better than examples alone. |

## Implementation Nuances

- **Q1 → accepted, made precise (AR-05, AR-06, AR-08).** The *Control flow* rule:
  1. Guard clauses first (`if (…) { throw …; }`, `?? throw`); they never become `match`.
  2. Choosing a value among cases is a `match`: `match ($value)` for discrete values; `match (true)` for classifications, whose arms are **boolean** expressions evaluated in order, each a named condition (a predicate method or a named variable). No arm exists only for its side effect; `default` only when it is a real case, often `throw`.
  3. One level of nesting per method. A level is a loop, an `if`/`else`, a `switch` or a `try`. A guard (`if` whose body only throws, returns, `continue`s or `break`s) never adds a level; a `try` whose every `catch` only translates or rethrows does not either; a closure is measured on its own (Revision 2). Anything deeper becomes a private method named after what it computes.
  4. No `else` after `return` or `throw`; no `elseif` chains.
  5. Compound conditions get a name. Single expressions are not extracted just to lower the nesting.
- **Q2 → accepted.** Reviewed in pull requests; one line in `CLAUDE.md`. DOD-01 is evidenced once by an AST scan run outside the suite (AR-05).
- **Q3 → accepted, fixed (AR-04).** `$coinMinorUnits = AmountNotation::minorUnitsOf($action)` once, then `match (true)` with `null !== $coinMinorUnits`, `self::isCoinReturn()`, `self::isProductSelection()`, `self::isService()` and `default => throw`. `serviceFor` keeps checking each pair in order (format, then repetition), so the first faulty pair still decides the error; a characterisation test pins it first.
- **Q4 → changed (AR-03).** `ErrorPresenter::exitCodeFor(VendingMachineException): ?int` — 2 for usage errors, 1 for storage failures, `null` for anything else. Before the loop the commands do `$exitCode = exitCodeFor($failure) ?? throw $failure`, then write the line. Inside the loop refusals are reported and the sequence goes on; only `isStorageFailure()` stops it. A characterisation test first pins that a rethrown failure writes nothing to stderr.
- **Q5 → changed (AR-02).** `makeChangeFor` loops over coins and calls `fewestCoinsTableWith(coin, previous table)`; that method loops over partial amounts and calls `fewestCoinsToPay(partialAmount, coin, previous table)`, which loops over counts with the named predicate `isShorterOrEquallyShortWithLargerCoins()`. Each method reads only the previous table. Identical results, verified by the extended oracle.
- **Q6 → accepted, concrete (AR-07).** Refactor commits with `make qa` green, except the planned red step of REF-02; assertions unchanged. Each REF item lists its mutations and the killing test in its commit message.
- **Q7 → changed (AR-01).** The existing exhaustive-search test compares the exact coins: the brute force picks, among the shortest combinations, the one ADR 0004 prefers (larger coins first). Seeded, bounded stock, under two seconds. Revision 2: amounts up to what the stock holds plus 0.10, 1000 cases, at least 50 of them with a tie (PRR-03).

## Plan of Action

### Convention
- `docs/conventions.md`: *Control flow* section (Q1); `CLAUDE.md`: one line among the rules (Q2).

### Presentation
- `ActionParser`: `match (true)` over named predicates; `SERVICE` pairs read by `pairOf()` and checked by `assertTargetIsNotRepeated()` (Q3).
- `ErrorPresenter::exitCodeFor()`; `RunCommand` and `StatusCommand` use it; `RunCommand`'s loop calls `runToken()` (Q4).
- `AmountNotation::of`: one expression.

### Domain
- `VendingMachine::service`: `inventoryAfter()` and `coinTubesAfter()`.
- `FewestCoinsChangeMaker`: `fewestCoinsToPay()` extracted (Q5).
- `CoinCollection::without`, `CoinTubes::deposit`, `CoinSet::dispensableCoins`: flattened (`match`, extracted methods or `array_filter`).

### Tests
- Oracle test for the change maker (Q7), written first.

### Documentation
- `README.md` "How it was built": six iterations; `process.md`: VM-5 row; VM-4 plan VER-02 marked.

## Implementation Checklist

### Preparation (PRE)
- [x] PRE-01 Answers to Q1–Q7 recorded in Implementation Nuances (2026-12-05 12:18)
- [x] PRE-02 Architecture review done and its findings triaged (2026-12-05 12:18)
- [x] PRE-03 Plan approved (Revision 1) (2026-12-05 12:18)

### Convention (CNV)
- [x] CNV-01 *Control flow* rule in `conventions.md` and `CLAUDE.md` (Q1, Q2) (2026-12-05 12:20)

### Tests (TST)
- [x] TST-01 Exhaustive-search test compares the exact coins, tie-break included (Q7, AR-01) (2026-12-05 12:19)
- [x] TST-02 Characterisation: the first faulty `SERVICE` pair decides the error (AR-04) (2026-12-05 12:19)
- [x] TST-03 Characterisation: a rethrown failure writes nothing to standard error (AR-03) (2026-12-05 12:19)

### Refactor (REF)
- [x] REF-01 `ActionParser` (Q3) (2026-12-05 12:21)
- [x] REF-02 `ErrorPresenter::exitCodeFor`, `RunCommand`, `StatusCommand` (Q4) (2026-12-05 12:23)
- [x] REF-03 `FewestCoinsChangeMaker` (Q5, AR-02) (2026-12-05 12:24)
- [x] REF-04 `MessengerBusFactory::messageBus`, `CoinCollection::without`, `CoinSet::dispensableCoins` (AR-05, AR-08) (2026-12-05 12:24)
- [x] REF-05 Optional, only if clearer: `AmountNotation::of`, `VendingMachine::service`, `CoinTubes::deposit` (AR-08) (2026-12-05 12:25) — `service` and `deposit` done (`deposit` simplified in PRR-06); `AmountNotation::of` left as is (one guard, one return)

### Documentation (DOC)
- [x] DOC-01 README (six iterations; the exhaustive-search test mentioned again) and `process.md` updated; VM-4 plan VER-02 marked (2026-12-05 12:27)

### Pull Request Review Items (PRR)
- [x] PRR-01 The nesting rule matches the committed scan (2026-12-05 12:42)
- [x] PRR-02 Every compound condition in `src/` has a name (2026-12-05 12:42)
- [x] PRR-03 The exhaustive search asserts its ties (2026-12-05 12:42)
- [x] PRR-04 Green-commit statements name the red step (2026-12-05 12:42)
- [x] PRR-05 `SERVICE` boundary pinned (2026-12-05 12:42)
- [x] PRR-06 `CoinTubes::deposit` decides once (2026-12-05 12:42)
- [x] PRR-07 Plan inconsistencies fixed (2026-12-05 12:42)

### Verification & Closure (VER)
- [x] VER-01 `make qa` and `make prod-check` green in CI on the pull request (2026-12-05 12:46)
- [x] VER-02 Pull request review resolved and merged with `--no-ff` (2026-12-05 12:46, `d696343`)

### Definition of Done (DOD)
- [x] DOD-01 An AST scan finds no method in `src/` nesting more than one level as Q1 defines it, except where this plan records why (2026-12-05 12:26) — the first, uncommitted scan found `ActionParser::slotUnitsIn` and `coinTubeCountsIn`, fixed in the DOD-01 commit. Since PRR-01 the scan is `php tools/control-flow-scan.php` (nesting, `else`, unnamed compound conditions); after PRR-02 it reports 314 functions and closures in `src/`, 0 breaches, no exceptions
- [x] DOD-02 No test changed its assertions; the whole suite stayed green at every commit (2026-12-05 12:27) — the one planned exception is TST-01, which strengthens the exhaustive search from the number of coins to the exact coins (and PRR-03, which strengthens it again). The tests stayed green at every commit except `fc5b24b`, the planned red step of REF-02. PHPStan did not: REF-03 wrote the tables by index, which loses the `list` type, and the error lasted until the fix commit (local runs had used `--quiet`, which hides it). `make qa` runs PHPStan without `--quiet`.
