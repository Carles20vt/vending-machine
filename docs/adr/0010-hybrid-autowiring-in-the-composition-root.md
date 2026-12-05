# ADR 0010 — Hybrid autowiring in the composition root

- **Status:** accepted; supersedes decision 7 of ADR 0007
- **Date:** 2026-12-05

## Context

ADR 0007 registered every service by hand and rejected autowiring because "the wiring of ports to adapters would be implicit". In the code walkthrough the developer preferred the wiring a production Symfony application would use, where constructor injection is autowired and nobody lists every argument.

Two constraints stay. The Core uses no vendor code (ADR 0001), so Messenger's `#[AsMessageHandler]` and other attributes cannot mark the handlers. And a reader must still find, in one place, which adapter serves each port.

## Decision

1. **`config/services.php` is a `ContainerConfigurator`**, loaded by `PhpFileLoader` in `config/container.php`, with `defaults()->autowire()`.
2. **`load()` registers three namespaces:** `Application`, `Infrastructure` and `Presentation`. The Domain is not loaded: it holds value objects, not services; the one Domain service, `FewestCoinsChangeMaker`, is registered by name. The Messenger bus adapters are excluded, because `MessengerBusFactory` builds them.
3. **Explicit, by design:**
   - every port → adapter alias: the repository (chosen by `VENDING_STORAGE`, ADR 0009), `ChangeMaker` and `Dispenser`;
   - the Messenger handler and subscriber maps, given to the bus factory;
   - scalar arguments: the database URL and the state directory;
   - the machine presets, as inline `InstallMachine` services;
   - the public services: the console commands, and the ports the acceptance tests drive.
4. **No `autoconfigure` and no framework attribute in `src/`.**
5. **One-level patterns only.** A `**` glob needs `symfony/finder`, which the production image does not install; it would pass the dev suites and fail only in `make prod-check`.
6. **`symfony/config: ^8.2` in `require`**, for the loader. Symfony 8.2's DI and Messenger conflict with older versions of it.

## Consequences

- A new handler or adapter needs no registration when its constructor takes services; only its place in a Messenger map or its alias is written.
- `load()` also aliases any interface with a single implementation in the loaded set. `Dispenser → ConsoleDispenser` would exist without the explicit line (a mutation that drops it changes nothing); it stays, so the port wiring reads in one place.
- Classes that are not services (commands, exceptions) are registered by `load()` and removed at compile time, because nothing uses them; autowiring errors on them are removed with them.
- Building the container costs a few more milliseconds than the explicit version (about 13 ms against 8 ms, measured in the architecture review). A dumped, cached container is still the next step if start-up time matters.
- The proof is unchanged behaviour: the console, process smoke and acceptance suites, Deptrac, and `make prod-check` on both stores. Mutations that drop a public entry point, the database URL argument, the `ChangeMaker` alias or the presets each fail 14 to 16 PHPUnit tests.

## Alternatives considered

- **Keep explicit definitions** (ADR 0007). Every argument visible, but a list that grows with each class, and not how the developer's production applications are written.
- **Full autoconfiguration with attributes.** The least configuration, but `#[AsMessageHandler]` on a handler puts vendor code in the Core, which Deptrac refuses (`--fail-on-uncovered`).
- **YAML.** The common format in Symfony applications, but it adds `symfony/yaml`, and class references in PHP files are checked by PHPStan and follow refactoring.
- **Require `symfony/finder` to allow `**` patterns.** It would work, for a convenience the three explicit namespaces do not need.
