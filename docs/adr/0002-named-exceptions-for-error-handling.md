# ADR 0002 — Named exceptions for error handling

- **Status:** accepted
- **Date:** 2026-12-04

## Context

Many operations of the machine can be refused by a business rule: a product is sold out, the funds are insufficient, the exact change cannot be made, a coin would exceed the maximum balance, a service would exceed a slot capacity. Other failures come from outside the domain: a stale version on save, an unknown machine, an unrecognised input token, a storage error.

The use cases follow command–query separation, so **commands return nothing** and failures need another channel. Errors also have to be easy to read in code, carry enough context to explain themselves, and be translatable by any adapter without parsing text.

## Decision

Use **named exceptions**, organised by the action that failed.

1. **Class name = the action that could not happen**: `CannotInsertCoin`, `CannotSellProduct`, `CannotServiceMachine`, `CannotFindMachine`, `CannotSaveMachine`, `CannotParseAction`.
2. **Static named constructors start with `because…` and state the reason**: `CannotSellProduct::becauseProductIsSoldOut(Selector $selector)`, `CannotSellProduct::becauseFundsAreInsufficient(Money $balance, Money $price)`. Each constructor builds its own message and exposes the facts behind it through `context()`, a map of scalars that any adapter can log or serialise. Messages write value objects with `describe()` (`1.50`, not `150`); `context()` keeps machine-readable values (minor units).
3. **Each reason has a stable error code** (`errorCode()`), so the console adapter, and later an HTTP adapter (409, 422…), can translate it without depending on message text. The code names the **reason, not the action**, because the class already names the action: the same reason has the same code wherever it happens (`SELECTOR_IS_UNKNOWN` for a sale and for a service).
4. **Ownership by layer:**

   | Layer | Exceptions |
   |---|---|
   | Domain | business rule refusals, under an abstract `VendingMachineException` (extends `\DomainException`); invalid value objects (`CannotCreateMoney`); and the repository contract (`CannotFindMachine`, `CannotSaveMachine::becauseItWasModifiedConcurrently | becauseItAlreadyExists`), because the repository interface lives in the Domain (ADR 0001) |
   | Infrastructure | technical failures (I/O, unreadable files) wrapped into the port's named exceptions, `CannotLoadMachine::becauseStoredStateIsUnreadable` and `CannotSaveMachine::becauseStorageIsUnavailable`, so the Core never sees storage details |
   | Presentation | `CannotParseAction::becauseTokenIsNotRecognised`, so unrecognised input never reaches the Core; and the console's usage errors, `CannotUseMachine::becauseItHasNoPreset` and `CannotRunSequence::becauseSequenceIsEmpty`. They extend `VendingMachineException`, so one presenter handles every refusal |

5. **Validate, then mutate.** The aggregate checks every invariant before changing any state. A thrown exception therefore leaves it untouched, which guarantees the atomic sale of BR-14.
6. **One translation point.** Only the outermost adapter catches exceptions and turns them into output. `\Throwable` is never caught in the Core.
7. **The bus does not leak.** The buses are implemented with Symfony Messenger (ADR 0006), which wraps handler exceptions in `HandlerFailedException`. Every bus adapter unwraps it, through any nesting, and rethrows the first original exception. Neither the Core nor the presentation depends on the bus library.
8. **Expected "no result" is not an exception.** The change maker is a pure calculation that returns `?CoinCollection`: `null` means "no combination exists". The aggregate turns that into `CannotSellProduct::becauseExactChangeIsUnavailable`, because there it breaks a business rule.

## Consequences

- Each failure reads as a sentence: `CannotSellProduct::becauseProductIsSoldOut($selector)`.
- Tests assert the exact class and reason code, not message strings.
- Adding a rule means adding one `because…` constructor and its code. Callers that handle the class keep working.
- The cost is one class per failed action and a little boilerplate per reason.

## Alternatives considered

- **A `Result`/`Either` type.** It makes failure explicit in signatures. But PHP has no native generics (it can only be typed through PHPStan annotations), it is unusual in the PHP and Symfony ecosystem, and under CQS commands return nothing anyway.
- **One exception class per reason** (`ProductSoldOut`, `InsufficientFunds`…). Common and valid, but it scatters related failures across many classes. Grouping by the failed action keeps them together and reads better at the call site.
- **Generic exceptions with messages** (`\DomainException('sold out')`). Callers cannot react to a specific reason without parsing text.
