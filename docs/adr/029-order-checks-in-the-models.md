# 029. Orders: the checks in the models, the lines a resource of their own

Status: Accepted (2026-12-30). Supersedes part of [023](023-order-transitions.md): the service's draft methods, the 409 for a transition the status doesn't allow, the version check before the save, and the draft's lines sent as a whole.

## Context

`OrderService` did by hand what Yii's ActiveRecord does: it compared the version itself before saving, checked the status and the customer with helpers, saved with `save(false)`, replaced every line on each edit (`replaceLines()`), deleted reservations with `deleteAll()`, and reloaded the order with a query of its own. The order had no `rules()`, so none of it ran through validation, and drafts couldn't use the REST actions every other resource uses.

## Decision

- **`Order` validates itself.** Its `rules()` check the customer (exists, isn't deleted, when it changes), the version, and the status (`validateStatus()`): a save in the `transition` scenario may move only where `OrderStatus::reachableFrom()` allows, and confirming also needs at least one line, each with a product that isn't deleted; any other save is an edit, which only a draft allows. `status` and `total` are validated but never loaded from a request (`!status`, `!total`). A refusal is a **422 on `status`** (or `lines`), not a 409.
- **The version is Yii's optimistic lock.** The client's `version` is set on the order and the save matches it (`UPDATE … WHERE version = ?`): a stale one throws `StaleObjectException`, which the `ErrorHandler` answers as a 409. A PATCH without a version is a 422 (`OrdersController::beforeAction()`), since Yii's `UpdateAction` would otherwise save at the stored one.
- **Drafts go through the REST actions.** POST `/api/v1/orders` creates a draft (its customer); PATCH `/api/v1/orders/{id}` changes its customer. Yii's `CreateAction` and `UpdateAction` do it, as for customers.
- **Lines are a nested resource**, `OrderLinesController`: POST `/api/v1/orders/{id}/lines` adds one (a product, once per order, and a quantity; at most `Order::MAX_LINES`), PATCH `…/lines/{lineId}` changes its quantity, DELETE removes it. Each is `OrderLine`'s own save or delete, in a transaction (`transactions()`), whose `afterSave()`/`afterDelete()` call `Order::linesChanged()`: the total is summed again and the order saved, which raises its version and refuses an order that isn't a draft. A line write doesn't send the version; a confirm sent with a version read before a line changed is still a 409.
- **`OrderService` keeps only what moves stock across records**: `confirm()`, `ship()` and `cancel()`, which lock the balances through `StockService`. Each saves the order first (the checks above, then the optimistic lock), so nothing touches stock on a stale or refused request, then works through relations (`$order->lines`, `$order->reservations`, `$order->products`) and the ActiveRecord lifecycle (`$reservation->delete()`). Confirming freezes each line's price with `updateAttributes()`, which skips the line's events.

## Consequences

- One request per line change instead of one for the whole draft: a draft is no longer saved all-or-nothing, but each line is, with the order's total and version.
- Clients tell a stale copy (409: reload) from a change the status no longer allows (422 on `status`: reload too); the frontend reloads on both.
- Orders and their transitions no longer write to the business log; `audit_log` still records each change to an order.
