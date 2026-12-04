# Spec 0001 — Vending machine

**Status:** approved (2026-12-04)

## Context

Model a vending machine and the state it must maintain during its operation. The machine takes money and dispenses items, returning change when the inserted amount exceeds the price. How the actions are driven is left open; this project drives them through a command-line adapter.

The codebase is meant to be a long-lived foundation that other engineers will extend. The business rules therefore live in a framework-free domain, and the input format belongs to the adapter, not to the domain. The model includes the physical limits of a real machine, not only its minimums.

## Glossary (ubiquitous language)

- **Money:** an amount expressed as an integer number of minor units (cents). Never a floating-point number.
- **Denomination:** a coin value the machine knows, with a flag that says whether it can be dispensed as change.
- **Coin set:** the configured list of denominations a machine accepts. The default coin set is the one in the challenge statement: 0.05, 0.10, 0.25 and 1. A Euro coin set is provided as an alternative configuration.
- **Coin:** a physical coin of an accepted denomination.
- **Balance (inserted coins):** the coins the customer has inserted in the current transaction and not yet spent or returned.
- **Maximum balance:** the largest amount the machine holds for a single transaction.
- **Product:** a sellable item with a name and a price (Water, Juice, Soda).
- **Selector:** the button that identifies a product (`GET-WATER`, `GET-JUICE`, `GET-SODA`).
- **Slot:** the place that holds the units of one product, with a maximum capacity.
- **Inventory:** the slots of the machine and the number of units in each.
- **Coin tube:** holds the coins of one dispensable denomination, up to a maximum capacity. Change is paid only from coin tubes.
- **Cash box:** collects the coins that do not go to a coin tube, because the tube is full or the denomination cannot be dispensed. Its coins are never used as change.
- **Change:** the coins returned to the customer when the balance exceeds the price.
- **Vend:** the act of dispensing a product.
- **Dispenser:** the part of the machine that physically delivers products and coins to the customer.
- **Service:** the operation a service person performs to set the inventory and the coin tubes, and to collect the cash box.

## Actors & actions

| Actor | Action | Input (CLI) | Response |
|---|---|---|---|
| Customer | Insert coin | `0.05`, `0.10`, `0.25`, `1` | — (or the coin back, if rejected) |
| Customer | Return coins | `RETURN-COIN` | the inserted coins |
| Customer | Select product | `GET-WATER`, `GET-JUICE`, `GET-SODA` | the product, then the change coins |
| Service person | Service the machine | `SERVICE` (with item counts and coin counts) | the collected cash box |

Valid responses: `0.05`, `0.10`, `0.25` (coins returned) and `WATER`, `JUICE`, `SODA` (product vended).

## Business rules

### Money and coins
- **BR-01:** All amounts are handled as integer minor units. Floating-point numbers are never used for money.
- **BR-02:** The machine accepts only the denominations of its configured coin set. With the default coin set these are 0.05, 0.10, 0.25 and 1. Any other input is rejected and the state does not change.
- **BR-03:** The coin set is configuration, not code. Switching to another coin set (for example Euro: 0.05, 0.10, 0.20, 0.50, 1, 2) must not require changing the domain logic.
- **BR-04:** Each denomination states whether it can be dispensed as change. Only dispensable denominations have a coin tube. In the default coin set, 1 is accepted but never dispensed as change, because the valid responses list only 0.05, 0.10 and 0.25. A 1 coin therefore always ends in the cash box.

### Balance
- **BR-05:** Each accepted coin is added to the balance. The balance is the sum of the inserted coins.
- **BR-06:** `RETURN-COIN` returns exactly the coins that were inserted, including any coin that cannot be dispensed as change, and sets the balance to zero. With an empty balance it returns nothing.

### Products
- **BR-07:** The product catalogue is configuration, not code: Water = 0.65, Juice = 1.00 and Soda = 1.50, each with its selector. Adding a product must not require changing the domain logic.

### Selling
- **BR-08:** A product with zero units cannot be sold. The sale is refused and the balance is kept.
- **BR-09:** A product cannot be sold if the balance is lower than its price. The sale is refused and the balance is kept.
- **BR-10:** If the balance exceeds the price, the difference is returned as change.
- **BR-11:** Change is made from the coin tubes plus the coins inserted in the current transaction, using only dispensable denominations. Coins in the cash box are never used as change.
- **BR-12:** Change uses the fewest possible coins given the coins actually available. The algorithm must find a solution whenever one exists, even where a greedy choice leads to a dead end.
- **BR-13:** If the exact change cannot be made, the sale is refused, no product is vended and the balance is kept.
- **BR-14:** A sale is atomic. When it succeeds:
  - the product stock decreases by one;
  - each inserted coin that is not given back as change goes to its coin tube if there is room, and otherwise to the cash box;
  - the change coins leave the coin tubes;
  - the balance becomes zero.

  When it is refused, nothing changes.
- **BR-15:** A successful sale dispenses the product first, then the change coins in descending order of value.

### Physical limits
- **BR-16:** The balance cannot exceed the maximum balance (configurable, 5.00 by default). A coin that would exceed it is rejected and given back at once, and the balance does not change.
- **BR-17:** Each slot has a maximum capacity (configurable, 10 units by default). The units of a product can never exceed the capacity of its slot.
- **BR-18:** Each coin tube has a maximum capacity (configurable, 50 coins by default). A tube can never hold more coins than its capacity; coins that do not fit go to the cash box (BR-14).

### Service
- **BR-19:** `SERVICE` sets, rather than adds to, the number of units of each product and the number of coins in each coin tube. A value above the capacity of the slot or tube is rejected and nothing changes. `SERVICE` changes neither prices nor the balance: coins already inserted by a customer stay inserted.
- **BR-20:** `SERVICE` empties the cash box and reports the collected coins.
- **BR-21:** A new machine starts from a configured initial state. By default:
  - 10 units of each product;
  - 10 coins in each coin tube;
  - an empty cash box.

  `SERVICE` can override it.

### Concurrency
- **BR-22:** Two operations on the same machine must not overwrite each other. An operation based on an outdated state is rejected rather than applied (optimistic concurrency).

### Input handling
- **BR-23:** An input token the machine does not recognise is reported as an error. Processing continues with the next token, and the machine state does not change because of the invalid token.

## Acceptance criteria

All criteria use the default coin set and the default limits unless stated otherwise.

- **AC-01:** Given a stocked machine, When the customer inserts `1, 0.25, 0.25` and presses `GET-SODA`, Then the machine responds `SODA` and returns no change.
- **AC-02:** Given a machine, When the customer inserts `0.10, 0.10` and presses `RETURN-COIN`, Then the machine responds `0.10, 0.10` and the balance is zero.
- **AC-03:** Given a machine with enough change, When the customer inserts `1` and presses `GET-WATER`, Then the machine responds `WATER, 0.25, 0.10`.
- **AC-04:** Given Juice has zero units, When the customer inserts `1` and presses `GET-JUICE`, Then the sale is refused as sold out and the balance remains 1.00.
- **AC-05:** Given a balance of 0.50, When the customer presses `GET-WATER`, Then the sale is refused for insufficient funds and the balance remains 0.50.
- **AC-06:** Given coin tubes that cannot make 0.35 of change, When the customer inserts `1` and presses `GET-WATER`, Then:
  - the sale is refused for lack of exact change;
  - no product is vended;
  - the stock is unchanged;
  - the balance remains 1.00.
- **AC-07:** Given 0.30 of change is due and the available coins are one 0.25 and three 0.10 (no 0.05), When the change is calculated, Then the machine returns `0.10, 0.10, 0.10`. A greedy choice of the 0.25 would leave no solution.
- **AC-08:** Given empty coin tubes, When the customer inserts `1, 0.10` and buys Juice, Then the machine responds `JUICE, 0.10`, using the inserted coin as change.
- **AC-09:** Given a balance that includes a `1`, When the customer presses `RETURN-COIN`, Then the machine returns the inserted coins, including the `1`.
- **AC-10:** Given a machine with coins in the cash box, When the service person runs `SERVICE` with new item counts and coin counts within capacity, Then:
  - the inventory and the coin tubes equal exactly those values;
  - the collected cash box coins are reported and the cash box is empty;
  - the balance is unchanged.
- **AC-11:** Given the default coin set, When the customer inserts an unknown coin (for example `0.01` or `2`), Then it is rejected with an error and the balance does not change.
- **AC-12:** Given an empty balance, When the customer presses `RETURN-COIN`, Then the machine returns nothing.
- **AC-13:** Given a successful sale with change, Then:
  - the product count decreases by one;
  - the inserted coins are in their coin tubes or in the cash box;
  - the change coins are no longer in the coin tubes;
  - the balance is zero.
- **AC-14:** Given a sequence with an unrecognised token (for example `1, FOO, GET-WATER`), When it is processed, Then an error is reported for `FOO` and the rest of the sequence runs normally.
- **AC-15:** Given two operations loaded from the same version of a machine, When both try to save, Then the second one is rejected with a concurrency conflict.
- **AC-16:** Given a machine configured with the Euro coin set, When the customer inserts `0.50, 0.20` and presses `GET-WATER`, Then the machine responds `WATER, 0.05`.
- **AC-17:** Given a balance of 4.50, When the customer inserts `1`, Then the coin is rejected and given back for exceeding the maximum balance, and the balance remains 4.50.
- **AC-18:** Given the 0.25 coin tube is full, When the customer inserts `0.25, 0.25, 0.25` and buys Water (change 0.10), Then the sale succeeds and the inserted 0.25 coins go to the cash box.
- **AC-19:** Given a slot capacity of 10, When the service person runs `SERVICE` with 11 units of Water, Then it is rejected and nothing changes.
- **AC-20:** Given empty coin tubes and 0.10 and 0.25 coins in the cash box, When the customer inserts `1` and presses `GET-WATER`, Then the sale is refused for lack of exact change, because cash box coins are never used as change.

## Out of scope

- Payment methods other than coins (cards, banknotes, mobile).
- Promotions, discounts and price changes at runtime.
- Managing several machines or a fleet (the model carries a machine identity, so this is a future extension).
- Interfaces other than the command line (an HTTP adapter is a documented future extension).
- Event sourcing and full-stack frameworks.

## Open questions

None. The questions raised while drafting were resolved on 2026-12-04, and their answers are now part of the rules:

| Question | Resolved in |
|---|---|
| Can inserted coins be used as change in the same sale? | BR-11 |
| Can the 1 coin be dispensed? | BR-04, BR-06 |
| What does `SERVICE` do with an existing balance? | BR-19 |
| What is the initial state of the machine? | BR-21 |
| What happens with input the adapter does not recognise? | BR-23 |
| Does the machine have physical limits? | BR-16, BR-17, BR-18, BR-20 |
