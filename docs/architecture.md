# Architecture overview

A tour of the design for a reviewer. Each section links to the decision record that explains the why; the [spec](specs/0001-vending-machine.md) holds the business rules (`BR-nn`) and acceptance criteria (`AC-nn`).

## Layers

The code follows Explicit Architecture ([ADR 0001](adr/0001-explicit-architecture.md)): the Core holds the business rules and knows no framework; adapters on both sides depend on it, never the other way round. [Deptrac](../deptrac.yaml) fails the build on any other dependency, and on any vendor class inside the Core.

```mermaid
flowchart LR
    subgraph Root["Composition root (bin/, config/)"]
        bin["bin/vending"]
        cfg["config/services.php<br/>config/machines.php"]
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
        sk["SharedKernel: AggregateRoot, DomainEvent"]
    end
    subgraph Infrastructure["Infrastructure (driven adapters)"]
        bus["Messenger buses"]
        repo["JSON file / in-memory repository"]
    end

    bin --> cfg
    cfg -.wires.-> console & bus & repo & app
    console --> port & app & dom
    app --> dom & port
    dom --> sk
    bus --> port
    repo --> dom
```

## A sale, end to end

`bin/vending run "1, GET-WATER"` processes one token at a time. Commands return nothing (command–query separation); every change is recorded as a domain event, and the events for what leaves the machine reach the `Dispenser` port only after the machine is saved ([ADR 0005](adr/0005-domain-events-record-what-leaves-the-machine.md), [ADR 0006](adr/0006-lightweight-cqrs-with-three-buses.md)).

```mermaid
sequenceDiagram
    autonumber
    participant CLI as RunCommand
    participant Parser as ActionParser
    participant CB as CommandBus
    participant H as SelectProductHandler
    participant Repo as JsonFileVendingMachineRepository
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
    Note over Repo: flock(id.lock) → version still n?<br/>write temp file → rename → version n+1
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
| `CoinTube`, `CoinTubes`, `CashBox`, `CoinCollection` | value objects | Change comes only from the tubes and the inserted coins, never from the cash box (BR-11, AC-20). |
| `ChangeMaker` / `FewestCoinsChangeMaker` | domain service | Fewest coins over bounded stock by dynamic programming; greedy fails on cases such as AC-07 ([ADR 0004](adr/0004-change-calculation-over-bounded-stock.md)). |
| `CoinInserted`, `CoinsReturned`, `ProductVended`, `MachineServiced` | domain events | What happened. The last three drive the `Dispenser`, in dispensing order; `CoinInserted` has no subscriber yet. |
| `VendingMachineRepository` | domain interface | Owns the version: new at 0, conflict when the stored version moved on (BR-22). |

## Ports and adapters

| Port (Core) | Adapter | Notes |
|---|---|---|
| `CommandBus`, `QueryBus`, `EventBus` | `MessengerCommandBus`, `MessengerQueryBus`, `MessengerEventBus` | Synchronous; unwrap Messenger's exception so callers see the domain's own. Each bus takes only its own messages: `Command`, `Query<TResult>`, `DomainEvent` ([ADR 0008](adr/0008-commands-are-typed-by-a-marker-interface.md)). |
| `VendingMachineRepository` | `JsonFileVendingMachineRepository`, `InMemoryVendingMachineRepository` | One contract test runs against both. |
| `Dispenser` | `ConsoleDispenser` | A tray emptied after each token into one `->` line. |
| — (driving side) | `RunCommand`, `StatusCommand` | The console is the only driving adapter today. |

## Concurrency

Every `bin/vending` call is a new process, and two can change the same machine at once. The repository makes optimistic concurrency safe with an exclusive lock on a separate `<id>.lock` file around "read the version, compare, write" ([ADR 0007](adr/0007-console-adapter-and-json-file-persistence.md)). The write goes to a temporary file that is renamed over the state, so readers never see half a state. A conflict refuses the action (the coin is given back, nothing is dispensed) instead of losing an update; a two-process test proves it, and fails without the lock.

## Extension points

| Change | Where it goes | What stays untouched |
|---|---|---|
| HTTP API | a new adapter in `Presentation/Http`, dispatching the same commands and translating the same error codes (409 for a conflict, 422 for a refusal) | the Core |
| Database storage | a repository in `Infrastructure/Persistence` with a version column, passing the existing contract test | the Core, the console |
| Reliable dispensing | store events with the machine (transactional outbox) and dispense from the outbox with retries | the aggregate, the events |
| Asynchronous subscribers | a Messenger transport behind `EventBus` | the subscribers |
| Retry on conflict | a command-bus middleware that reruns load–command–save a bounded number of times | the handlers |
| Another coin set or catalogue | a preset in `config/machines.php` | all code |
| Another bounded context (payments, fleet) | a new `Core/Component/<Context>` | the Vending component |
