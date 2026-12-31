# 020. Orders: checks in the models, transitions in one transaction each

Status: Accepted (2026-12-30)

## Context

An order is a draft until it is confirmed (stock reserved), then shipped (stock leaves), or cancelled from either of those first two states. The failure cases matter more than the happy path: a double click on Confirm, a retry after a timeout, two orders competing for the last units, a draft edited in two tabs. Each must leave stock correct and give a clear answer. A state-machine library or queued jobs would be overkill for four statuses.

An earlier `OrderService` did by hand what ActiveRecord already does: it compared versions, checked statuses with helpers, saved with `save(false)`, and replaced every line on each edit.

## Decision

- **`Order` validates itself.**
  - `OrderStatus::reachableFrom()` lists the allowed moves: draft → confirmed → shipped, and draft or confirmed → cancelled.
  - A save in the `transition` scenario may only make those moves. Any other save is an edit, which only a draft allows.
  - Confirming also needs at least one line, each with a product that isn't deleted.
  - A refusal is a **422 on `status`** (or on `lines`).
  - `status` and `total` are never loaded from a request.
- **The version is Yii's optimistic lock.** The client's `version` is set on the order before saving. A stale version throws `StaleObjectException`, which the API answers with a 409. Every write raises the version, so a double click confirms once: the second click gets a 409.
- **Drafts use the REST actions.** `POST /api/v1/orders` creates a draft and `PATCH` changes its customer.
- **Lines are a nested resource** (`OrderLinesController`): `POST …/orders/{id}/lines`, then `PATCH` and `DELETE …/lines/{lineId}`.
  - Each request is one line's save or delete, in a transaction.
  - Its `afterSave()`/`afterDelete()` calls `Order::linesChanged()`, which re-sums the total and saves the order. That raises the version, and refuses an order that isn't a draft.
  - A draft's line takes its product's current price each time it is written.
- **`OrderService` handles only the transitions that move stock**: `confirm()`, `ship()` and `cancel()`. Each runs in one transaction that saves the order first (checks, then the lock), so nothing touches stock on a stale or refused request. Then `StockService` does the stock part ([019](019-physical-and-reserved-stock.md)):
  - **Confirm** freezes each line's price, then `reserve()` locks the balances, checks availability (a 422 listing every short product), and writes a reservation per line and raises `reserved`, for every line or none.
  - **Ship** calls `ship()`: the reservations are released, with a `shipment` movement per line.
  - **Cancel** calls `release()` for a confirmed order.
- Totals are summed by PostgreSQL (`numeric`), never in PHP floats.

## Consequences

- Two confirms competing for the last units serialize on the balance locks, so the second one gets the 422. `ConcurrentConfirmTest` checks this with two processes, and the `reserved ≤ on_hand` CHECK is the last line of defence.
- Locks are always taken in the same order (the order row, then balances by product id), so transitions can't deadlock with each other or with a receipt.
- Transitions need no idempotency key: the version makes a repeat harmless.
- Each line change is one request. A line write doesn't send the version, but a confirm sent with a version read before a line changed still gets a 409.
- Orders are never deleted: an unwanted draft is cancelled.
