---
spec_file: docs/specs/0001-vending-machine.md
key: VM-5
---

# VM-5: Readable control flow (`match`, guard clauses, one level of nesting)

## Status & Timestamps

- **Created:** 2026-12-05 12:15 · **Executed:** — · **Verified:** —
- **Branch:** feature/VM-5-control-flow · **State:** draft · **Verification evidence:** —

## Revision History

_No revisions yet._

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
  - `VendingMachine::service`: two loops with guards, building the new inventory and coin tubes inline.
  - `FewestCoinsChangeMaker::makeChangeFor`: three nested loops with `if`s inside (the dynamic programme).
  - `CoinCollection::without` (`if/else` inside a loop), `CoinTubes::deposit` (`if … continue` inside a loop), `CoinSet::dispensableCoins` (a filtering loop), `AmountNotation::of` (two returns for two cases).
- `JsonFileVendingMachineRepository::assertMachineCanBeSaved` is three guards that throw; it stays.
- PHP 8.4: `match` compares strictly and throws `UnhandledMatchError` on an unhandled value; PHPStan (level max) checks match arms and reports always-true or always-false conditions.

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

_Filled in after the developer answers Q1–Q7 and the architecture review is triaged._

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
- [ ] PRE-01 Answers to Q1–Q7 recorded in Implementation Nuances
- [ ] PRE-02 Architecture review done and its findings triaged
- [ ] PRE-03 Plan approved

### Convention (CNV)
- [ ] CNV-01 *Control flow* rule in `conventions.md` and `CLAUDE.md` (Q1, Q2)

### Tests (TST)
- [ ] TST-01 Change maker matches an exhaustive search (Q7)

### Refactor (REF)
- [ ] REF-01 `ActionParser` (Q3)
- [ ] REF-02 `ErrorPresenter::exitCodeFor`, `RunCommand`, `StatusCommand` (Q4)
- [ ] REF-03 `AmountNotation::of`
- [ ] REF-04 `VendingMachine::service`
- [ ] REF-05 `FewestCoinsChangeMaker` (Q5)
- [ ] REF-06 `CoinCollection`, `CoinTubes`, `CoinSet`

### Documentation (DOC)
- [ ] DOC-01 README and `process.md` updated; VM-4 plan VER-02 marked

### Verification & Closure (VER)
- [ ] VER-01 `make qa` and `make prod-check` green in CI on the pull request
- [ ] VER-02 Pull request review resolved and merged with `--no-ff`

### Definition of Done (DOD)
- [ ] DOD-01 No method in `src/` nests control structures more than one level, except where the plan records why
- [ ] DOD-02 No test changed its assertions; the whole suite stayed green at every commit
