# ADR 0006 — Lightweight CQRS with three buses

- **Status:** accepted; decision 1 superseded by ADR 0008 for the command bus
- **Date:** 2026-12-05

## Context

The console (VM-3), and later an HTTP API, must drive the same use cases without knowing how they are built. Commands change state and return nothing (ADR 0005); the status screen needs to read state without changing it; and what leaves the machine must be dispensed only after the machine has been saved.

The Core must not depend on a framework (ADR 0001), but writing a message bus by hand adds code nobody asked for.

## Decision

1. **Three ports in `Core/Port`**: `CommandBus::dispatch(object): void` (now `dispatch(Command)`, ADR 0008), `QueryBus::ask(Query): TResult` (typed with a PHPStan template on `Query<TResult>`) and `EventBus::publish(DomainEvent ...)`. The Application depends only on them.
2. **Symfony Messenger adapters** in `Infrastructure/Bus/Messenger`, all synchronous. A generic factory builds each bus from the handlers the composition gives it; it knows no use case.
3. **Exceptions are unwrapped.** Every adapter rethrows the first original exception wrapped in `HandlerFailedException` (`HandlerFailure::originalExceptionOf`), through any nesting. The event bus runs inside the command bus, and each adapter unwraps its own level. Callers see the domain's named exceptions (ADR 0002, rule 7).
4. **Commands and queries carry primitives.** Handlers build the value objects first, so invalid input is refused before the machine is loaded, with the same named exception for every adapter.
5. **Every command handler on an existing machine follows one order**: build the value objects → `get` the machine → run the command → pull its events → `save` → publish the events. `InstallMachine` builds the value objects, installs and saves; installing records no event, so it publishes nothing. Pulling before the save keeps events out of storage; publishing after it guarantees that **a failed save dispenses nothing**.
6. **One subscriber, `DispenseWhatLeavesTheMachine`**, drives the `Dispenser` port from `ProductVended`, `CoinsReturned` and `MachineServiced`, passing the change in dispensing order (BR-15).
7. **Queries read directly.** `GetMachineStatusHandler` maps the aggregate's read accessors into a `MachineStatusView` of primitives. There is no separate read store: "lightweight" CQRS.

## Consequences

- The use cases are reachable from any adapter, and Messenger can be replaced without touching a handler; Deptrac enforces it.
- Middlewares give a natural place for cross-cutting concerns later (logging, a lock per machine, asynchronous events).
- **Known risk:** if a subscriber fails after the save, the sale is stored but nothing is dispensed, and the caller gets the subscriber's exception. With a synchronous, in-process dispenser this is acceptable here. The evolution is a **transactional outbox**: store the events with the machine and dispense from the outbox, retrying until it succeeds.
- Three buses are more structure than a single service class would need for five use cases. The structure is what lets the console, a future HTTP API and asynchronous subscribers share the same Core.

## Alternatives considered

- **Messenger used directly in handlers and adapters.** Less code, but the Core would depend on a vendor library, against ADR 0001.
- **Hand-written buses.** No dependency, but more code to maintain and no middleware ecosystem.
- **Publishing from a bus middleware.** It hides the "save, then publish" order that the dispensing guarantee depends on.
- **A separate read model.** Useful with heavy reads or many views; here the aggregate's accessors are enough.
