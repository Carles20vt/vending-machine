# ADR 0001 — Explicit Architecture as the structural style

- **Status:** accepted
- **Date:** 2026-12-04

## Context

The vending machine is simple today, but the code is meant as a foundation that many engineers will extend for years. Likely changes include new products, payment methods, pricing rules, several machines, other interfaces (HTTP) and other storage. The structure has to:

- keep the business rules independent of frameworks, delivery mechanisms and storage;
- make the allowed dependencies obvious and checkable by a tool;
- leave room for more bounded contexts without restructuring the repository;
- use a vocabulary that experienced PHP engineers already know.

## Decision

Adopt **Explicit Architecture** (Herberto Graça, 2017). It puts together DDD, ports & adapters (hexagonal), onion and clean architecture, and CQRS. Its reference PHP layout is `hgraca/explicit-architecture-php`.

```text
src/
├── Core/                       # Application Core: business rules, no framework or vendor code
│   ├── Component/<Context>/    # one component per bounded context (today: Vending)
│   │   ├── Domain/             # aggregates, value objects, domain services, events, exceptions,
│   │   │                       # and the repository interfaces (see the deviation below)
│   │   └── Application/        # commands, queries, handlers, application ports
│   ├── Port/                   # ports to tools: command, query and event buses
│   └── SharedKernel/           # building blocks shared by components (AggregateRoot, DomainEvent…)
├── Infrastructure/             # secondary (driven) adapters: persistence, buses
└── Presentation/               # primary (driving) adapters: console today, HTTP later
```

**Dependency rules**, enforced by Deptrac (`make arch`, [`deptrac.yaml`](../../deptrac.yaml)):

- `Presentation → Core ← Infrastructure`: adapters depend on the Core, never the other way round.
- Inside the Core, `Application` may use `Domain`, `Port` and `SharedKernel`; `Port` may use `SharedKernel`; `Domain` depends only on `SharedKernel`.
- `Presentation` may use `Domain` (to catch domain exceptions and read value objects), `Application`, `Port` and `SharedKernel`. It never uses `Infrastructure`.
- Only `Infrastructure` and `Presentation` may use vendor code (Symfony, PSR, Predis). Deptrac runs with `--fail-on-uncovered`, so a vendor class anywhere else fails the build.

The composition root (`bin/` and `config/`) wires adapters to ports. It lives outside `src/`, so no layer has to know about every other one.

### Deviation: repository interfaces live in the Domain

Graça places repository interfaces in the Application layer (`Component/<X>/Application/Repository`). Here they live in the **Domain**, next to their aggregate, as Evans (*Domain-Driven Design*, 2003) and Vernon (*Implementing Domain-Driven Design*, 2013) describe them. A repository is part of the language of its aggregate: it is "a collection of `VendingMachine`s", and its contract (for example, rejecting a stale version) is a domain concern.

## Consequences

- The business rules can be tested without any framework, database or console.
- Adding an adapter (HTTP, Redis) or a bounded context (Payments, Fleet) means adding a folder. Existing code is not restructured.
- A wrong dependency fails the build in CI, instead of relying on code review.
- There are more files and folders than a small script would need. That is the intended trade-off: the project is a long-lived foundation, not a one-off.

## Alternatives considered

- **Package by layer only** (`src/Domain`, `src/Application`, `src/Infrastructure`): simpler, but several bounded contexts would end up mixed in the same folders.
- **Context-first layout** (`src/<Context>/{Domain,Application,Infrastructure}`): also valid. It was rejected in favour of Explicit Architecture because that style names the ports and the primary and secondary adapters explicitly, and the team is already familiar with it.
- **A full-stack framework layout** (Symfony skeleton with `Controller/`, `Entity/`): it couples the business rules to the framework and makes the dependency rules implicit.
