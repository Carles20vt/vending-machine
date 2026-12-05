---
spec_file: docs/specs/0001-vending-machine.md
key: VM-8
---

# VM-8: Code walkthrough, round 2 (sold-out specification, where-things-are map, README usage)

## Status & Timestamps

- **Created:** 2026-12-05 17:57 · **Executed:** 2026-12-05 18:06 · **Verified:** 2026-12-05 18:31
- **Branch:** feature/VM-8-walkthrough-round-2 · **State:** verified · **Verification evidence:** CI green on pull request #9 (`make qa`, `make prod-check`); review PRR-01 to PRR-05 resolved; merged with `--no-ff` (`44dbeac`)

## Revision History

### Revision 1 — 2026-12-05 18:20

- **Requested:** the architecture review (APPROVE WITH CHANGES, 0 🛑 · 4 ⚠️ · 4 💡); AR-01 to AR-08 accepted by the developer.
- **Result:**
  - The generic shape follows PHP's rules: `abstract readonly class Specification` with an invariant `@template T`, `isSatisfiedBy(mixed $candidate)` with `@param T`, final `and()`/`or()`/`not()`, n-ary `final readonly` composites with `array_all`/`array_any`; the candidate's type is checked by PHPStan, not at runtime (AR-01).
  - "Available now" becomes `In stock:` and `selectorsInStock`: the rule decides stock, not whether the balance or the change allow a sale (AR-02).
  - Namespace `SharedKernel\Specification`; the new tests stay out of `tests/Specification` (the spec-traceability suite); the docs tell the two meanings apart (AR-03).
  - The architecture map describes the folders as they are and names no application service class that does not exist; the diagram's SharedKernel box is updated (AR-04).
  - The README section has a stated fresh starting point, prerequisites, a notation for standard error and exit codes, a repeatable exit-1 example, a defined scope, and is generated last (AR-05).
  - `selectProduct` changes in a refactor commit; console assertions are anchored per line; `GetMachineStatusTest` is the red step; named test specifications; the mutants to record are listed (AR-06).
  - ADR 0011 extends ADR 0007 decision 1, keeps ADR 0006 decision 7, lists the alternatives; `make prod-check` checks only the status's first line and is unchanged; B5 joins the extension points (AR-07).
  - Order: the B4/B5/B7 documentation does not depend on B8; README output last; VM-7 bookkeeping in its own commit (AR-08).
  - Plan approved.

## Table of Contents

1. Description · 2. Relevant Facts · 3. Implementation Nuances · 4. Plan of Action · 5. Implementation Checklist

## Description

No business rule changes. The developer walked through the code again after VM-7 and decided a second batch (2026-12-05, notes B4–B8):

> **BR-08:** A product with zero units cannot be sold. The sale is refused and the balance is kept.
>
> **AC-04:** Given Juice has zero units, When the customer inserts `1` and presses `GET-JUICE`, Then the sale is refused as sold out and the balance remains 1.00.

- **B8:** show the Specification pattern in one real case. The rule "a slot is sold out" (BR-08) becomes `SlotIsSoldOut`, a specification used both to **validate** (the sale is refused, AC-04) and to **select and show** (the status marks sold-out products and lists what can be bought now). The test welcomes over-engineering; the record says where the pattern stops: a specification decides, and the aggregate still throws the named exception, because a boolean loses the reason.
- **B7:** keep the Explicit Architecture layout and add a "where things are" map to `architecture.md`: use cases are the command and query handlers, the domain and application services, the ports, why there is a `Component` level with one context, and where specifications live.
- **B6:** a README section that shows, with host commands and their real output, every action and option of the console.
- **B4:** document that the balance stays in the machine between runs (`RETURN-COIN` gives it back, `status` shows it).
- **B5:** document that anyone at the console can run `SERVICE`: there is no service-person authentication; the challenge does not ask for it, and an HTTP adapter would protect it by role without touching the Core.

## Relevant Facts

- **The sold-out rule today** is `Slot::isEmpty()` (`0 === $this->quantity`), used once, by `VendingMachine::selectProduct`, which throws `CannotSellProduct::becauseProductIsSoldOut` (AC-04, Behat `buying.feature`). `SlotTest` tests `isEmpty`.
- **The status** is the query `GetMachineStatus` → `GetMachineStatusHandler` → `MachineStatusView` with `list<SlotStatus>` (`selector`, `productName`, `priceMinorUnits`, `quantity`, `capacity`), printed by `StatusCommand` as `  WATER  Water      0.65  10/10`. `make prod-check` checks only the status's first line (`Machine default`); `VendingConsoleTest` checks some lines with `assertStringContainsString` and one regular expression on the WATER row.
- **SharedKernel** holds `AggregateRoot` and `DomainEvent`. Deptrac lets the Domain, the Application and the Port use it; it must stay vendor-free.
- **Explicit Architecture reference** (compared on 2026-12-05): `hgraca/explicit-architecture-php` uses `src/Core/Component/<Context>/{Application,Domain}`, `src/Core/Port`, `src/Core/SharedKernel`, `src/Infrastructure`, `src/Presentation`, as this repository does. Graça mentions Specification objects only as something the Shared Kernel may hold; none of the reference repositories compared has a `Specification` or `UseCase` folder.
- **Leftover balance:** a refused sale keeps the balance (BR-08, BR-09, BR-13) and the machine survives between runs (ADR 0007), so the next run starts with it. The developer found it surprising (8 × 0.25 of change after an earlier refused sale); it is correct and only undocumented.
- **README today:** Usage shows Docker commands and one bullet listing the actions; there is no host example of `SERVICE`, `status`, standard input, `--machine`, the storage variables, `make reset`, or the error and exit-code cases.
- **Plan bookkeeping:** VM-7's VER-01 and VER-02 are still unticked (PR #8, CI green, merged 2026-12-05 17:03 local time).

## Implementation Nuances

Open questions, each with the recommended answer:

| # | Question | Recommendation |
|---|---|---|
| Q1 | The shape of the specification in the SharedKernel? | **Changed (AR-01, AR-03).** `App\Core\SharedKernel\Specification\Specification`: `abstract readonly class` with an invariant `@template T`; `abstract public function isSatisfiedBy(mixed $candidate): bool` with `@param T $candidate` (a subclass cannot narrow the parameter type in PHP); final `and()`, `or()`, `not()` returning `Specification<T>`. Composites `AllOf`, `AnyOf` (n-ary, `array_all`/`array_any`) and `NotSatisfied`, `final readonly`. Concrete specifications declare `@extends Specification<Slot>`. The candidate's type is checked by PHPStan, not at runtime, as for `Query<TResult>`. |
| Q2 | Where does `SlotIsSoldOut` live, and does `Slot::isEmpty()` stay? | `Domain/Product/SlotIsSoldOut` extends `Specification<Slot>`. `Slot::isEmpty()` is removed, so the rule lives in one place; `SlotTest`'s `isEmpty` cases move to `SlotIsSoldOutTest`. |
| Q3 | How is it used to validate? | `VendingMachine::selectProduct` asks `new SlotIsSoldOut()->isSatisfiedBy($slot)` and throws `CannotSellProduct::becauseProductIsSoldOut` as today. Behaviour unchanged; AC-04 and its scenario stay green. |
| Q4 | How is it used to select and show? | **Changed (AR-02).** `Inventory::slotsSatisfying(Specification<Slot>): list<Slot>` in the Domain. The status handler builds `SlotStatus::$soldOut` from `SlotIsSoldOut`, and `MachineStatusView::$selectorsInStock` from `slotsSatisfying(new SlotIsSoldOut()->not())`. `StatusCommand` adds `SOLD OUT` at the end of a sold-out row and an `In stock: WATER, JUICE` line (`none` when every slot is empty). The query evaluates a pure domain rule on the aggregate's accessors, as ADR 0006 decision 7 allows. |
| Q5 | Is the composition used, or only tested? | Used once in production (`not()`, Q4) and unit-tested for `and`, `or`, `not` and nesting. `and`/`or` have no production caller; ADR 0011 says so rather than inventing one. |
| Q6 | Why not let the specification replace the named exception? | A specification answers yes or no; the refusal needs a reason, a code and a context (ADR 0002). The aggregate decides with the specification and throws `CannotX::becauseY()`. A "specification with a reason" or a notification object would duplicate named exceptions. |
| Q7 | Which record? | **Changed (AR-07).** ADR 0011 "Specification objects for rules that both validate and select": the pattern, its place (SharedKernel base, rule in the component's Domain), the one case, the limit (Q6), static-only type checking, when to add the next one (a rule reused by a query or a repository filter), that it extends ADR 0007 decision 1 (what `status` prints) and keeps ADR 0006 decision 7, and the alternatives (an interface without fluent methods; wrapping `Slot::isEmpty()`; a specification with a reason). It tells this "specification" apart from spec 0001 and the `tests/Specification` suite. |
| Q8 | The README section? | **Changed (AR-05).** A stated starting point (`export VENDING_STATE_DIR=$(mktemp -d)`), host prerequisites (PHP 8.4 with `pdo_sqlite`, Composer), a notation for standard error (`!` lines marked as stderr) and the exit code after each example, the exit-1 example as a corrupt JSON state file read with `VENDING_STORAGE=json`, scope = every console action, both commands, `--machine`, the three environment variables, `make reset`. Generated after SPEC-04, last. Originally: | "Try every option", after Usage: host commands (`bin/vending …`) with their exact output, generated by running them, for: the three challenge examples; a refused coin; standard input; `RETURN-COIN`; the leftover balance across runs (B4) and `status`; `SERVICE` with slots, tubes and a bare collection, and its refusals; `--machine=euro`; `VENDING_STORAGE=json` and `VENDING_STATE_DIR`; `make reset`; the exit codes (`0`, `1`, `2`) with one example each. B5 as one sentence under `SERVICE`. |
| Q9 | The architecture map? | **Changed (AR-04).** The map describes the folders as they are: in the Domain by concept, except `Event` and `Exception`; in the Application by CQRS role (`Command`, `Query`, `Port`, `Subscriber`); handlers are the use cases and there is no separate application service class; the diagram's SharedKernel box gains the specification base. Originally: | A "Where things are" section in `architecture.md`: a table concept → folder → example (use case = handler; application service; domain service; aggregate and value objects; specification; domain events; ports in `Core/Port`, `Application/Port` and the repository interface in the Domain; adapters; composition root), and two short paragraphs: why there is a `Component` level with one context (the Explicit Architecture layout, ready for a second context), and why there is no `UseCase` or `Service` folder (folders by concept, not by class type). |

## Plan of Action

### SharedKernel
- `Specification<T>` with `and()`, `or()`, `not()`; `AllOf`, `AnyOf`, `NotSatisfied` (Q1).

### Domain
- `SlotIsSoldOut` (Q2); `Slot::isEmpty()` removed; `VendingMachine::selectProduct` uses it (Q3); `Inventory::slotsSatisfying()` (Q4).

### Application
- `SlotStatus::$soldOut` and `MachineStatusView::$selectorsInStock`, built with the specification (Q4).

### Presentation
- `StatusCommand` prints `SOLD OUT` and `In stock: …` (Q4).

### Tests
- Unit: the composition (`and`, `or`, `not`, nesting), `SlotIsSoldOut`, `Inventory::slotsSatisfying`.
- Integration: the status handler's `soldOut` and `selectorsInStock`; `VendingConsoleTest` for the two new status lines.
- AC-04 (unit, Behat) unchanged and green.
- `make prod-check` compares only the first line of `status`, so it is unchanged (AR-07).

### Documentation
- ADR 0011 and the index (Q7); `architecture.md` "Where things are" (Q9) and the domain table; README "Try every option" with B4 and B5 (Q8); `process.md` VM-8 row; README iteration count; VM-7 plan VER-01 and VER-02 marked.

## Implementation Checklist

### Preparation (PRE)
- [x] PRE-01 Plan drafted (2026-12-05 17:57)
- [x] PRE-02 Architecture review by a reviewer without prior context (APPROVE WITH CHANGES, 2026-12-05)
- [x] PRE-03 Plan approved (Revision 1) (2026-12-05 18:20)

### Documentation independent of B8 (DOC)
- [x] DOC-01 VM-7 plan VER-01 and VER-02 marked (own commit) (AR-08)
- [x] DOC-02 `architecture.md` "Where things are" as the folders are, B5 in the extension points (Q9, AR-04, AR-07)

### Specification (SPEC)
- [x] SPEC-01 Composition tests with named test specifications (red); `Specification<T>`, `AllOf`, `AnyOf`, `NotSatisfied` (green) (Q1, Q5, AR-01, AR-06)
- [x] SPEC-02 `SlotIsSoldOutTest`, with `SlotTest`'s `isEmpty` cases moved (red); `SlotIsSoldOut` (green) (Q2)
- [x] SPEC-03 Refactor: `selectProduct` uses `SlotIsSoldOut`; `Slot::isEmpty()` removed; AC-04 green before and after (Q3, AR-06)
- [x] SPEC-04 `Inventory::slotsSatisfying` tests (red), the method (green) (Q4)
- [x] SPEC-05 `GetMachineStatusTest` and anchored console tests (red); `soldOut`, `selectorsInStock`, `SOLD OUT`, `In stock:` (green) (Q4, AR-02, AR-06)

### Documentation (DOC, continued)
- [x] DOC-03 ADR 0011 and index; the map's specification row and diagram box (Q7, AR-07)
- [x] DOC-04 README "Try every option" generated from real runs, with B4 and B5; `process.md` VM-8 row; iteration count (Q8, AR-05)

### Verification & Closure (VER)
- [x] VER-01 `make qa` and `make prod-check` green in CI on the pull request
- [x] VER-02 Pull request review resolved and merged with `--no-ff`

### Definition of Done (DOD)
- [x] DOD-01 Every command in "Try every option" run on a fresh state directory gives the output the README shows
- [x] DOD-02 Mutation evidence in the commits: `AllOf` → any, `AnyOf` → all, `NotSatisfied` → identity, `SlotIsSoldOut` → `<= 1`, the `selectProduct` guard removed, `slotsSatisfying` ignoring the specification, `SOLD OUT` printed unconditionally: each fails a test (AR-06)
- [x] DOD-03 `tools/control-flow-scan.php` 0 breaches; Deptrac 0 violations and 0 uncovered; the SharedKernel stays vendor-free
