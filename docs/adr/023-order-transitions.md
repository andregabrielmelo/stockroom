# 023. Order transitions: one transaction each, guarded by the version

Status: Accepted (2026-12-29). Partly superseded by [029](029-order-checks-in-the-models.md): drafts and their lines go through the REST actions and the models' rules, a transition the status doesn't allow is a 422, and the version is checked by the save itself.

## Context

An order is a draft until it's confirmed, then shipped, or cancelled from either of the first two (ADR 022 says what each does to stock). The failure cases matter more than the happy path: a double click on Confirm, a retry after a timeout, two people confirming orders that both want the last units, a draft edited in two tabs. Each must leave stock right and answer clearly. A state-machine library, queued jobs or event sourcing would all handle this; none is needed for four statuses.

## Decision

- **One service, one transaction per transition.** `OrderService` (in `domain/orders/`) has `createDraft`, `updateDraft`, `confirm`, `ship` and `cancel`. Each runs in one transaction: everything it changes (the order, its lines, the reservations, the balances, the movements) commits together or not at all.
- **Allowed transitions live in `OrderStatus::reachableFrom()`**: draft → confirmed → shipped, and draft or confirmed → cancelled; only drafts are edited. Any other request is a 409 naming the order's status.
- **The version guards every write.** Every write to an order raises `version`, and every write sends the version the client read. A different version is a 409 before anything runs. Then the order is saved with Yii's optimistic lock (`UPDATE … WHERE id = ? AND version = ?`): if another request changed it in between, no row matches and Yii's `StaleObjectException` is also a 409, before any stock is touched. Since nothing writes an order without raising its version, a matching version also means the status checked is the status being left: the version check is the conditional transition. A double click confirms once; the second click is a 409, and the client reloads.
- **Confirming** freezes the lines' prices at the products' current ones (a draft's prices follow the catalog), locks the products' balances in ascending product id (`StockService::lockBalances()`), checks that each line's quantity is available, and only then writes a reservation per line and raises `reserved`. Not enough stock is a 422 that lists each short product; nothing is reserved.
- **Shipping** releases the reservations and records a `shipment` movement per line, referencing the order. **Cancelling** a confirmed order releases its reservations; `on_hand` doesn't move.
- **Totals** are summed by PostgreSQL (`numeric`), never in PHP floats.

## Consequences

- Two confirms competing for the last units serialize on the balance row lock: the second sees what the first reserved and gets the 422. `ConcurrentConfirmTest` runs them in two processes, held at the lock until both wait, and checks that exactly one wins. The `reserved ≤ on_hand` CHECK is the last line of defence if the locking were ever wrong.
- Every lock is taken in the same order (the order row, then balances by product id), so transitions can't deadlock each other or a receipt.
- Clients need no idempotency key for transitions: the version already makes a repeat harmless.
