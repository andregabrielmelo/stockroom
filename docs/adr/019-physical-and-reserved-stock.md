# 019. Physical and reserved stock: a ledger and a balance

Status: Accepted (2026-12-29)

## Context

Stock answers two questions: how many units are on the shelves, and how many of those can still be sold. A confirmed order that hasn't shipped holds units that are on the shelf but already promised. A single `quantity` column on the product mixes the two, loses the history, and makes catalog edits compete with stock changes for the same row. Event sourcing would keep the history, but is far more than a small app needs.

## Decision

- **`stock_balance`**: one row per product, created with it.
  - `on_hand` is physical stock, and `reserved` is what confirmed orders hold. `available = on_hand − reserved` is computed, never stored.
  - CHECK constraints keep `0 ≤ reserved ≤ on_hand`.
- **`stock_movement`**: an append-only ledger of physical changes.
  - `type` is `receipt`, `shipment` or `adjustment`, with a signed `quantity_delta`. CHECKs enforce the signs, and an adjustment needs a `note`.
  - A shipment references its order.
  - The model refuses updates and deletes: a mistake is corrected by another movement.
- **Reservations** change only `reserved` and write no movement, since nothing moved physically. Shipping is the movement.
- **`StockService`** is the only writer of balances, movements and reservations: `receive()`, `adjust()`, and for orders `reserve()`, `release()` and `ship()` ([020](020-orders.md)). Each change runs in one transaction (the order's own, for the last three) that:
  1. locks the balance rows (`SELECT … FOR UPDATE`, always in ascending product id, so transactions can't deadlock);
  2. writes the movement or the reservations;
  3. updates the balance.

  Taking `on_hand` below `reserved` is a 422 that says how many units can be removed.
- Receipts and adjustments aren't idempotent: a client that retries after a lost response records the change twice. [`TODO.md`](../../TODO.md) has the `Idempotency-Key` design.

## Consequences

- A product's movements sum to its `on_hand`, so the ledger explains every unit.
- Catalog edits and stock changes touch different rows. The product's `version` guards only catalog edits.
- Balances are locked, not versioned: concurrent stock changes wait for each other instead of failing with a 409.
