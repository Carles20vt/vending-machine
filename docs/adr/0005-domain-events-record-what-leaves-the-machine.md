# ADR 0005 — Domain events record what leaves the machine

- **Status:** accepted
- **Date:** 2026-12-04

## Context

The use cases follow strict command–query separation: a command changes state and returns nothing. Still, someone must know what physically leaves the machine (the product, the change, the returned coins, the collected cash) to drive the hardware, which the application reaches through a `Dispenser` port (VM-2).

Dispensing must never happen for a change that was not stored: if the save fails, for example on a concurrency conflict (BR-22), nothing may leave the machine.

## Decision

1. **Aggregate commands return nothing**: `insertCoin`, `returnCoins`, `selectProduct` and `service`.
2. **Each successful command records a domain event** with the business facts:

   | Event | Facts |
   |---|---|
   | `CoinInserted` | machine, coin, new balance |
   | `CoinsReturned` | machine, returned coins (only when the balance was not empty) |
   | `ProductVended` | machine, selector, price, change in dispensing order (BR-15) |
   | `MachineServiced` | machine, collected cash |

   A refusal records nothing.
3. **`AggregateRoot`** (SharedKernel) keeps the events; `pullDomainEvents()` hands them over and clears them.
4. **Publication after the save** (VM-2): the command handler loads the machine, runs the command, saves it, and only then publishes the events. An application subscriber reacts to the three events that move something out of the machine (`CoinsReturned`, `ProductVended`, `MachineServiced`) and drives the `Dispenser`. `CoinInserted` records a fact nothing dispenses; it has no subscriber today and is there for a display or an audit log.
5. **Events carry no timestamp or event id.** Such metadata belongs to the event bus envelope, which keeps the domain free of a clock and its tests deterministic.

## Consequences

- Commands stay pure, and the same facts serve the dispenser, a future audit log or an HTTP adapter.
- A failed save dispenses nothing, because publication comes after it.
- What the machine does is visible in tests by asserting the recorded events.
- The flow has one more hop (event → subscriber → port) than a returned value would.

## Alternatives considered

- **Commands return a result** (a `Sale` with product and change). Simpler, but it breaks CQS and couples the caller to the dispensing flow. It was the first proposal and was changed after the architecture review.
- **`occurredOn` in every event with a `Clock` port.** A common pattern. Not needed by any rule here, and it would put time into a domain that does not use it. It can be added in the envelope.
- **Event sourcing.** The events would become the stored state. Powerful, but far beyond what the challenge needs.
