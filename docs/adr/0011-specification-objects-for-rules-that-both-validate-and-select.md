# ADR 0011 — Specification objects for rules that both validate and select

- **Status:** accepted; extends decision 1 of ADR 0007
- **Date:** 2026-12-05

## Context

The rule "a product with zero units cannot be sold" (BR-08) was a method, `Slot::isEmpty()`, used by one caller: the sale. In the code walkthrough the developer asked to show the Specification pattern, which the brief's welcome of over-engineering allows, in a case where it earns its place: a rule that is asked in more than one place.

The same rule answers two questions. The machine must refuse a sale of a sold-out product (AC-04), and a reader of the status wants to see which products are sold out and which are still in stock. Written twice, the two answers could disagree.

"Specification" here is the design pattern. It is not the business specification in [`docs/specs`](../specs/0001-vending-machine.md), nor the `tests/Specification` suite, which checks that every acceptance criterion has a scenario.

## Decision

1. **The base lives in the SharedKernel:** `App\Core\SharedKernel\Specification\Specification<T>`, an abstract readonly class with `isSatisfiedBy(mixed $candidate): bool`, typed `T` for PHPStan (decision 6), and final `and()`, `or()` and `not()`. `AllOf` and `AnyOf` (any number of specifications) and `NotSatisfied` compose them. It is plain PHP, so the Core stays vendor-free (ADR 0001).
2. **A rule lives in its component's Domain:** `Domain/Product/SlotIsSoldOut` extends `Specification<Slot>`. `Slot::isEmpty()` is removed, so the rule has one home.
3. **One rule, two uses.**
   - To validate: `VendingMachine::selectProduct` asks `new SlotIsSoldOut()->isSatisfiedBy($slot)` and throws `CannotSellProduct::becauseProductIsSoldOut`, as before.
   - To select and show: `Inventory::slotsSatisfying(Specification<Slot>)` returns the matching slots in slot order. `GetMachineStatusHandler` marks each `SlotStatus` as sold out and lists `selectorsInStock` from `slotsSatisfying(new SlotIsSoldOut()->not())`. The query evaluates a pure domain rule on the aggregate's accessors, which keeps decision 7 of ADR 0006 (queries read directly).
4. **The specification decides; the aggregate names the refusal.** A specification answers yes or no. A refusal needs a reason, an error code and a context (ADR 0002), so the aggregate still throws `CannotX::becauseY()`. A specification never replaces a named exception.
5. **`bin/vending status` shows the result** (extends decision 1 of ADR 0007): a sold-out row ends in `SOLD OUT`, and an `In stock:` line lists the selectors whose slot has units left, or `none`. Whether a sale goes through still depends on the balance and on change, so a product in stock can still be refused.
6. **The candidate's type is checked statically.** PHP does not let a subclass narrow a parameter type, so `isSatisfiedBy(mixed $candidate)` declares `@param T`, and PHPStan checks it, as it does `Query<TResult>`.

## Consequences

- The sale and the status cannot disagree about what is sold out: both ask the same object. A mutation that changes the rule, or a sale that stops asking it, fails a test: the rule's own unit test, the status tests, and a sale of a slot's last unit.
- `not()` has a production caller; `and()` and `or()` have only their unit tests. They are kept because the base would be incomplete without them, and no use is invented for them.
- `make prod-check` compares only the first line of `status`, so the new lines do not change it.
- **When to add the next specification:** when a rule is asked by more than one caller, typically the aggregate and a query, or a repository filter that would translate it to SQL. A rule with one caller stays a method or a guard; the pattern is not applied to every condition.

## Alternatives considered

- **Keep `Slot::isEmpty()` and call it from the query.** The simplest: one method, two callers. Rejected only because the walkthrough asked to show the pattern; it is the right answer for a rule this small in production code without that goal.
- **An interface without the fluent methods.** Shorter, but every caller composes by hand, and the composition is the part of the pattern worth showing.
- **A specification that wraps `Slot::isEmpty()`.** Two homes for one rule.
- **A specification with a reason**, or a notification object that collects failures. It would duplicate the named exceptions of ADR 0002, which already carry the reason, the code and the context.
