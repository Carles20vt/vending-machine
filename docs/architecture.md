# Architecture overview

A tour of the design for a reviewer. Each section links to the decision record that explains the why; the [spec](specs/0001-vending-machine.md) holds the business rules (`BR-nn`) and acceptance criteria (`AC-nn`).

## Layers

The code follows Explicit Architecture ([ADR 0001](adr/0001-explicit-architecture.md)): the Core holds the business rules and knows no framework; adapters on both sides depend on it, never the other way round. [Deptrac](../deptrac.yaml) fails the build on any other dependency, and on any vendor class inside the Core.

```mermaid
flowchart LR
    subgraph Root["Composition root (bin/, config/)"]
        bin["bin/vending"]
        cfg["config/services.php (hybrid autowiring)<br/>config/machines.php"]
    end
    subgraph Presentation["Presentation (driving adapters)"]
        console["Console: RunCommand, StatusCommand,<br/>ActionParser, ConsoleDispenser, ErrorPresenter"]
    end
    subgraph Core["Core (no vendor code)"]
        subgraph Vending["Component: Vending"]
            app["Application: commands, queries, handlers,<br/>Dispenser port, subscriber"]
            dom["Domain: VendingMachine aggregate, value objects,<br/>change maker, events, exceptions, repository interface"]
        end
        port["Port: CommandBus, QueryBus, EventBus,<br/>Command and Query markers"]
        sk["SharedKernel: AggregateRoot, DomainEvent,<br/>Specification"]
    end
    subgraph Infrastructure["Infrastructure (driven adapters)"]
        bus["Messenger buses"]
        repo["DBAL (default) / JSON file / in-memory repository"]
    end

    bin --> cfg
    cfg -.wires.-> console & bus & repo & app
    console --> port & app & dom
    app --> dom & port
    dom --> sk
    bus --> port
    repo --> dom
```

## Where things are

The folders follow the Explicit Architecture reference layout (`Core/Component/<Context>/{Application,Domain}`, `Core/Port`, `Core/SharedKernel`, `Infrastructure`, `Presentation`). Inside the Domain they group by concept (`Cash`, `Change`, `Coin`, `Machine`, `Money`, `Product`), except `Event` and `Exception`, which group by kind so every event and every named refusal can be read in one place. Inside the Application they group by CQRS role.

| Concept | Where | Example |
|---|---|---|
| Use case | `Application/Command/*Handler`, `Application/Query/*Handler` | `SelectProductHandler`: load, act, save, publish. With CQRS a handler is the use case; there is no separate application service class, because each handler is a few lines. |
| Command / query | `Application/Command`, `Application/Query` | `SelectProduct`, `GetMachineStatus` (with its view, `MachineStatusView`) |
| Event subscriber | `Application/Subscriber` | `DispenseWhatLeavesTheMachine` |
| Aggregate | `Domain/Machine` | `VendingMachine` |
| Value objects | `Domain/{Money,Coin,Product,Cash}` | `Money`, `Coin`, `Slot`, `CoinTubes` |
| Domain service | `Domain/Change` | `ChangeMaker` / `FewestCoinsChangeMaker` |
| Domain rule shared by adapters | `Domain/Machine` | `SaveRefusal` (the version rule of every repository) |
| Specification | base in `Core/SharedKernel/Specification`, rules in the component's Domain | `SlotIsSoldOut`: refuses the sale and selects what is in stock for the status ([ADR 0011](adr/0011-specification-objects-for-rules-that-both-validate-and-select.md)) |
| Domain events, named refusals | `Domain/Event`, `Domain/Exception` | `ProductVended`, `CannotSellProduct` |
| Ports | `Core/Port` (buses), `Application/Port` (`Dispenser`), `Domain/Machine` (`VendingMachineRepository`) | The repository interface lives beside the aggregate it stores (ADR 0001). |
| Driven adapters | `Infrastructure/<concern>/<technology>` | `Persistence/Dbal`, `Persistence/JsonFile`, `Bus/Messenger` |
| Driving adapters | `Presentation/Console` | `RunCommand`, `StatusCommand` |
| Composition root | `bin/`, `config/` | `config/services.php` |

**Why a `Component` level with one context.** `Vending` is the only bounded context today. The level keeps the reference layout and leaves room for a second context (payments, fleet) beside it without moving any code; Deptrac already reads components from it.

## A sale, end to end

`bin/vending run "1, GET-WATER"` processes one token at a time. Commands return nothing (command–query separation); every change is recorded as a domain event, and the events for what leaves the machine reach the `Dispenser` port only after the machine is saved ([ADR 0005](adr/0005-domain-events-record-what-leaves-the-machine.md), [ADR 0006](adr/0006-lightweight-cqrs-with-three-buses.md)).

```mermaid
sequenceDiagram
    autonumber
    participant CLI as RunCommand
    participant Parser as ActionParser
    participant CB as CommandBus
    participant H as SelectProductHandler
    participant Repo as DbalVendingMachineRepository
    participant VM as VendingMachine
    participant EB as EventBus
    participant Sub as DispenseWhatLeavesTheMachine
    participant Tray as ConsoleDispenser

    CLI->>Parser: "GET-WATER"
    Parser-->>CLI: SelectProduct(machineId, "WATER")
    CLI->>CB: dispatch(SelectProduct)
    CB->>H: __invoke
    H->>Repo: get(machineId)
    Repo-->>H: machine at version n (reconstitute)
    H->>VM: selectProduct(selector, changeMaker)
    Note over VM: validate everything, then mutate:<br/>stock, funds, exact change (BR-08..BR-15)
    H->>VM: pullDomainEvents()
    H->>Repo: save(machine)
    Note over Repo: UPDATE … SET version = n+1<br/>WHERE id = ? AND version = n<br/>(no row changed → SaveRefusal)
    H->>EB: publish(ProductVended)
    EB->>Sub: onProductVended
    Sub->>Tray: dispenseProduct, dispenseCoins (BR-15)
    CLI->>Tray: takeResponse()
    Tray-->>CLI: "-> WATER, 0.25, 0.10"
```

A refusal at any step is a named exception ([ADR 0002](adr/0002-named-exceptions-for-error-handling.md)). The aggregate validates before it changes anything, so a refused sale leaves the machine untouched; a refused save publishes nothing, so nothing is dispensed. `ErrorPresenter` writes `! <message> [<ERROR_CODE>]` to standard error and the sequence goes on (BR-23).

## The domain

| Concept | Where | Notes |
|---|---|---|
| `VendingMachine` | aggregate root | Inventory, coin tubes, cash box, inserted coins, maximum balance, version. Every rule of the spec that involves several of them lives here. |
| `Money`, `Coin`, `CoinSet`, `Denomination` | value objects | Integer minor units ([ADR 0003](adr/0003-money-and-configurable-coin-sets.md)); the coin set says which coins are accepted and which can be given as change. |
| `Slot`, `Inventory`, `Selector`, `Product` | value objects | Stock with a capacity per slot (BR-17). |
| `SlotIsSoldOut` | specification | A slot with no units cannot sell (BR-08). The sale refuses with it; the status marks sold-out rows and lists what is in stock with its negation ([ADR 0011](adr/0011-specification-objects-for-rules-that-both-validate-and-select.md)). |
| `CoinTube`, `CoinTubes`, `CashBox`, `CoinCollection` | value objects | Change comes only from the tubes and the inserted coins, never from the cash box (BR-11, AC-20). |
| `ChangeMaker` / `FewestCoinsChangeMaker` | domain service | Fewest coins over bounded stock by dynamic programming; greedy fails on cases such as AC-07 ([ADR 0004](adr/0004-change-calculation-over-bounded-stock.md)). |
| `CoinInserted`, `CoinsReturned`, `ProductVended`, `MachineServiced` | domain events | What happened. The last three drive the `Dispenser`, in dispensing order; `CoinInserted` has no subscriber yet. |
| `VendingMachineRepository`, `SaveRefusal` | domain interface and its rule | Owns the version: new at 0, conflict when the stored version moved on (BR-22). `SaveRefusal` writes that rule once for every adapter. |

## Ports and adapters

| Port (Core) | Adapter | Notes |
|---|---|---|
| `CommandBus`, `QueryBus`, `EventBus` | `MessengerCommandBus`, `MessengerQueryBus`, `MessengerEventBus` | Synchronous; unwrap Messenger's exception so callers see the domain's own. Each bus takes only its own messages: `Command`, `Query<TResult>`, `DomainEvent` ([ADR 0008](adr/0008-commands-are-typed-by-a-marker-interface.md)). |
| `VendingMachineRepository` | `DbalVendingMachineRepository` (default), `JsonFileVendingMachineRepository`, `InMemoryVendingMachineRepository` | `VENDING_STORAGE` chooses `database` or `json` ([ADR 0009](adr/0009-relational-store-through-doctrine-dbal-is-the-default.md)). One contract test runs against all three. |
| `Dispenser` | `ConsoleDispenser` | A tray emptied after each token into one `->` line. |
| — (driving side) | `RunCommand`, `StatusCommand` | The console is the only driving adapter today. |

## Concurrency

Every `bin/vending` call is a new process, and two can change the same machine at once. Both durable adapters make optimistic concurrency safe, each in its own way, and a conflict refuses the action (the coin is given back, nothing is dispensed) instead of losing an update.

- **Database** ([ADR 0009](adr/0009-relational-store-through-doctrine-dbal-is-the-default.md)): each save is one autocommit statement that checks the version itself (`INSERT … ON CONFLICT DO NOTHING`, `UPDATE … WHERE id = ? AND version = ?`), so no lock is held between reading and writing. When no row changes, `SaveRefusal` names the refusal. A writer waits at most an explicit busy timeout (5 s) for another writer's lock, then reports the storage as unavailable. The contract test fails without the version condition; a held-lock test and a two-process test prove the rest.
- **JSON file** ([ADR 0007](adr/0007-console-adapter-and-json-file-persistence.md)): an exclusive lock on a separate `<id>.lock` file around "read the version, compare, write"; the write goes to a temporary file renamed over the state, so readers never see half a state. The two-process test fails without the lock.

## Composition root

`config/services.php` autowires constructors and loads the Application, Infrastructure and Presentation classes; the port → adapter aliases, the Messenger maps, the scalar arguments, the presets and the public entry points are written out ([ADR 0010](adr/0010-hybrid-autowiring-in-the-composition-root.md)). No framework attribute reaches `src/`. `bin/vending` reads `VENDING_STATE_DIR`, `VENDING_STORAGE` and `VENDING_DATABASE_URL` and passes them to `config/container.php`, so the tests choose their storage explicitly.

## Extension points

| Change | Where it goes | What stays untouched |
|---|---|---|
| HTTP API | a new adapter in `Presentation/Http`, dispatching the same commands and translating the same error codes (409 for a conflict, 422 for a refusal) | the Core |
| PostgreSQL | `VENDING_DATABASE_URL=pdo-pgsql://…` and `pdo_pgsql` in the image; a `lock_timeout` in place of SQLite's busy timeout; schema changes through Doctrine Migrations | the Core, the adapter's SQL |
| Reliable dispensing | store events with the machine (transactional outbox) and dispense from the outbox with retries | the aggregate, the events |
| Asynchronous subscribers | a Messenger transport behind `EventBus` | the subscribers |
| Service-person authentication | a role check in the driving adapter (an HTTP API would protect `SERVICE` by role); anyone at the console can service the machine today | the Core |
| Retry on conflict | a command-bus middleware that reruns load–command–save a bounded number of times | the handlers |
| Another coin set or catalogue | a preset in `config/machines.php` | all code |
| Another bounded context (payments, fleet) | a new `Core/Component/<Context>` | the Vending component |
