# ADR 0008 — Commands are typed by a marker interface

- **Status:** accepted; supersedes decision 1 of ADR 0006
- **Date:** 2026-12-05

## Context

ADR 0006 gave queries a type, `Query<TResult>`, but left commands as `object`: `CommandBus::dispatch(object)`, and the console's `ActionParser::commandFor(): object`. Any object could be dispatched, and a reader of the parser's signature could not tell what comes out. A future adapter (an HTTP API) would meet the same blank type.

## Decision

1. **`App\Core\Port\Command`** is an empty interface, next to `Query`. Every command implements it: `InsertCoin`, `ReturnCoins`, `SelectProduct`, `ServiceMachine`, `InstallMachine`.
2. **The command bus takes it:** `CommandBus::dispatch(Command): void`, and so does every adapter and test double. The console's `ActionParser::commandFor()` returns `Command`.
3. **It lives in `Core/Port` because the port does.** Deptrac lets `Port` use only `SharedKernel`, so the type the port names cannot live in `Application`, beside the commands.
4. **It has no method.** Nothing reads a field common to every command today. A contract such as `machineId()` waits for a consumer that needs it, a middleware for example.
5. **Map concrete classes only.** Messenger routes a message by its class, its parents and its interfaces, so a handler mapped to `Command::class` would run for every command. `MessengerBusFactory` types its maps `class-string<Command>`, `class-string<Query<*>>` and `class-string<DomainEvent>` and says so in its docblock; it does not refuse interface keys.

## Consequences

- PHP refuses anything that is not a `Command` at the port with a `TypeError`. PHPStan reports a non-command at every typed call site, and with phpstan-phpunit's `dataProviderData` in every test data provider.
- PHPStan does not check the arguments given to the factory in `config/services.php`. A key that is not a command is dead configuration: nothing dispatches it, so it never fails. A command left without its handler fails at its first dispatch, which the process smoke test and the acceptance scenarios exercise.
- A command and a query read the same way: a class that implements its marker. In `RunCommand`, which also imports Symfony's console `Command`, the interface is imported as `ApplicationCommand`.

## Alternatives considered

- **Keep `object`.** Nothing stops a wrong value until the bus has no handler for it, and signatures say nothing.
- **A union type returned by the parser** (`InsertCoin|ReturnCoins|SelectProduct|ServiceMachine`). More precise for the console, but the signature changes with every new action, and it does not type the bus, which also receives `InstallMachine`.
- **An interface with behaviour** (`Command::machineId()`). It would serve a per-machine middleware, which does not exist; it waits until one does.
