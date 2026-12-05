# Architecture decision records

Each record states one decision, its context, its consequences and the alternatives rejected. To change a decision, write a new record that supersedes it ([template](template.md)).

| ADR | Decision | In one line |
|---|---|---|
| [0001](0001-explicit-architecture.md) | Explicit Architecture | `Presentation → Core ← Infrastructure`, vendor-free Core, checked by Deptrac; repository interfaces in the Domain. |
| [0002](0002-named-exceptions-for-error-handling.md) | Named exceptions | `CannotX::becauseY()`, one stable error code per reason, translated only by the outermost adapter. |
| [0003](0003-money-and-configurable-coin-sets.md) | Money and coin sets | Integer minor units, no floats; the coin set and what is dispensable are configuration. |
| [0004](0004-change-calculation-over-bounded-stock.md) | Change calculation | Fewest coins by dynamic programming over the coins actually in stock, where greedy fails. |
| [0005](0005-domain-events-record-what-leaves-the-machine.md) | Domain events | Commands return nothing; events record what leaves the machine and drive the `Dispenser` after the save. |
| [0006](0006-lightweight-cqrs-with-three-buses.md) | Three buses | Command, query and event buses as Core ports, Symfony Messenger behind them. Decision 1 superseded by 0008 for commands. |
| [0007](0007-console-adapter-and-json-file-persistence.md) | Console and JSON file | `bin/vending` grammar, output and exit codes; one JSON file per machine, a lock file and an atomic rename. Decision 1 extended by 0011, decision 7 superseded by 0010, decision 8 by 0009. |
| [0008](0008-commands-are-typed-by-a-marker-interface.md) | Typed commands | Every command implements the `Command` marker in `Core/Port`, next to `Query`; the command bus takes only it. |
| [0009](0009-relational-store-through-doctrine-dbal-is-the-default.md) | Relational store | Doctrine DBAL, one row per machine, one conditional statement per save; `VENDING_STORAGE` keeps JSON as the second adapter. |
| [0010](0010-hybrid-autowiring-in-the-composition-root.md) | Hybrid autowiring | Autowired constructors and `load()` of three namespaces; port aliases, bus maps, parameters and entry points stay explicit. |
| [0011](0011-specification-objects-for-rules-that-both-validate-and-select.md) | Specification objects | `SlotIsSoldOut` refuses the sale and selects what is in stock for the status; the aggregate still throws the named exception. |
