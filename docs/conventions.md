# Conventions

Rules every contributor (human or AI agent) follows in this repository. Pull request reviews check them.

## Language

- Code, comments, documentation and commit messages are written in English.
- The domain vocabulary is the ubiquitous language of [spec 0001](specs/0001-vending-machine.md#glossary-ubiquitous-language). Use the same terms in code (`CoinTube`, `CashBox`, `Slot`, `Selector`), never synonyms.

## Semantic naming

Every name says **what** something is or does, never **how** it is implemented.

| Instead of | Write |
|---|---|
| `$dpResult`, `$arr`, `$tmp` | `$changeToReturn`, `$insertedCoins` |
| `runDynamicProgramming()` | `findFewestCoinsFor()` |
| `MachineJsonHelper` | `JsonFileVendingMachineRepository` |
| `testCase3()` | `test_it_refuses_the_sale_when_exact_change_is_unavailable()` |

This applies to variables, parameters, properties, methods, functions, classes, interfaces, enums, tests and files.

## Errors: named exceptions

An exception class is named after **the action that could not happen**. Its static named constructors start with **`because…`** and state the reason. Each constructor builds its own message from the context it receives and exposes that context through `context()`.

```php
final class CannotSellProduct extends VendingMachineException
{
    public static function becauseProductIsSoldOut(Selector $selector): self { /* … */ }

    public static function becauseFundsAreInsufficient(Money $balance, Money $price): self { /* … */ }
}
```

- Each reason exposes a stable `errorCode()`, so adapters (the CLI today, HTTP tomorrow) can translate errors without parsing messages.
- An error code names the reason, not the action (`SLOT_QUANTITY_EXCEEDS_CAPACITY`, never `SERVICE_…`): the same reason has the same code in every exception class.
- The facts behind a refusal are exposed through `context()`, a map of scalars, in machine-readable units (minor units, codes).
- Messages are for people and logs: they write value objects with `describe()` (`1.50`, `WATER`), never `minorUnits()`. Every value object that appears in a message has `describe()`; it is an explicit method, not `__toString()`, so it never runs by accident.
- The domain validates every invariant **before** changing any state, so an exception always leaves the aggregate untouched.
- `\Throwable` is caught only at the outermost adapter, never in the Core.
- The decision and its alternatives are recorded in [ADR 0002](adr/0002-named-exceptions-for-error-handling.md).

## PHP style

- `declare(strict_types=1);` in every file; classes are `final` unless designed for extension. Value objects are `final readonly`.
- No `float` for money: amounts are integer minor units wrapped in `Money`.
- Coding style is PER-CS 3.0, enforced by PHP-CS-Fixer (`make cs`, `make cs-fix`).
- PHPStan runs at level `max` with strict rules (`make stan`). Do not add baseline entries or `@phpstan-ignore` without a justified comment.

## Control flow

Code should read like the rule it implements.

1. **Guard clauses first.** A guard is an `if` whose body only throws, returns, `continue`s or `break`s, or a `?? throw` for a missing value: a refusal, or an early way out. Guards stay flat at the top of the method or of the loop body; they never become `match`.
2. **Choosing a value among cases is a `match`.** `match ($value)` for discrete values; `match (true)` for classifications. In `match (true)` every arm is a **boolean** expression with a name (a predicate method or a named variable), and arms are evaluated in order. `match` compares with `===`, so an arm returning `1` (as `preg_match` does) never matches: write `1 === preg_match(…)`. No arm exists only for its side effect. `default` is written only when it is a real case, often `throw`.

   ```php
   return match (true) {
       $isCoin                           => new InsertCoin($machineId, $coinMinorUnits),
       self::isCoinReturn($action)       => new ReturnCoins($machineId),
       self::isProductSelection($action) => new SelectProduct($machineId, self::selectorOf($action)),
       default => throw CannotParseAction::becauseTokenIsNotRecognised($token),
   };
   ```
3. **One level of nesting per method.** A level is a loop, an `if`/`else`, a `switch` or a `try`. A guard never adds a level, wherever it is. A `try` whose every `catch` only translates or rethrows (a single `throw`) does not add a level either. A closure or arrow function is measured on its own, like a method. Anything deeper becomes a private method named after what it computes (`inventoryAfter($instructions)`). [`tools/control-flow-scan.php`](../tools/control-flow-scan.php) checks this rule, rule 4 and rule 5; it runs on demand, not in `make qa`.
4. **No `else` after `return` or `throw`, and no `elseif` chains.**
5. **Conditions have names.** A compound condition (`&&`, `||`), guards included, becomes a private predicate or a named variable, so the branch reads as a sentence. A single expression is not extracted only to lower the nesting.

## Architecture

- The layers and their allowed dependencies are described in [ADR 0001](adr/0001-explicit-architecture.md) and enforced by Deptrac (`make arch`).
- The Core (`src/Core`) never depends on a framework or on a vendor library.

## Tests

- Test method names are sentences in `snake_case` that describe the behaviour: `test_it_…`.
- Every acceptance criterion has exactly one Behat scenario tagged with its identifier (`@AC-03`), so every criterion of the spec traces to a test. The `specification` suite enforces it.
- Unit and integration tests that prove a business rule carry its identifier as a group (`#[Group('BR-22')]`).
- Test doubles are hand-written stubs in `tests/Double/` that implement the port. Mocking frameworks (`createMock`, Mockery, Prophecy) are not used: a stub does only what the test consciously needs, and tests assert outcomes, not calls.

## Git

- `main` only receives `--no-ff` merges from pull requests, and every merge is green: `git log --first-parent main` is always buildable.
- Feature branches are named `feature/VM-<n>-<slug>`.
- Commit messages follow `VM-<n>: <imperative summary>`, or `VM-<n> <ITEM> <red|green|refactor>: <summary>` for test-driven steps.
- A failing test may be committed on a feature branch as the TDD red step. The pre-commit hook therefore lints and checks style but does not run tests.
- No rebases or force-pushes on shared branches.
- Never reference company names in code, documentation or commits.
