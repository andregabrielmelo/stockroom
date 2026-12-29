# 022. Physical and reserved stock: a ledger and a balance

Status: Accepted (2026-12-29).

## Context

Stock answers two questions: how many units are on the shelves, and how many of those can still be sold. A confirmed order that hasn't shipped holds units that are on the shelf but promised. Keeping one `quantity` column on the product mixes the two, loses the history of why the number changed, and makes every catalog edit (a new name) compete for the same row with every stock change. Event sourcing would keep the history but is far more than a small app needs.

## Decision

- **`stock_balance`**, one row per product (created with it): `on_hand` (physical) and `reserved` (held by confirmed orders). `available = on_hand − reserved` is computed, never stored. CHECK constraints keep `on_hand ≥ 0`, `reserved ≥ 0` and `reserved ≤ on_hand`, so no bug can store an impossible balance.
- **`stock_movement`**, an append-only ledger of physical changes: `type` (`receipt`, `shipment`, `adjustment`) and a signed `quantity_delta` (a receipt is positive, a shipment negative, an adjustment either; CHECKs enforce the signs, and an adjustment needs a `note`). A movement caused by something else names it (`reference_type`, `reference_id`: the order, for a shipment). The model refuses updates and deletes; a mistake is corrected by another movement.
- Reservations change only `reserved`, never `on_hand`, and write no movement: nothing moved physically. Shipping an order is the movement.
- **`StockService`** is the only writer. Each change runs in one transaction that locks the balance rows (`SELECT … FOR UPDATE`, always in ascending product id so two transactions can't deadlock), writes the movement and updates the balance. `on_hand` may never go under `reserved`: that is a 422 explaining how many can be removed, before anything is written.
- **Retries.** Receipts and adjustments take an `Idempotency-Key` header, stored on the movement with a unique index per workspace. A repeated key returns the movement it recorded (200 instead of 201) and changes nothing; the same key with a different request is a 422. Two requests racing with one key both reach the unique index, and the loser answers with the winner's movement.

## Consequences

- The sum of a product's movements is its `on_hand`, and the ledger page shows why every unit came or went.
- Catalog edits and stock changes touch different rows, so they don't conflict, and the product's `version` (optimistic locking) only guards catalog edits.
- Balances are locked, not versioned: stock changes are short and serialize per product instead of failing with a 409.
- A balance set without a movement (only test set-up does it) would break the sum; nothing in the app does.
