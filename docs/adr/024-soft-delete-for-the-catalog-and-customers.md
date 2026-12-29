# 024. Categories, products and customers soft-delete; no archived flag

Status: Accepted (2026-12-29).

## Context

Products are pointed at by stock movements, order lines and reservations, categories by products, customers by orders. None of them can be removed while those rows exist, so the catalog and the customers had an `archived` boolean instead: an archived row was left out of the choices for new orders, stock movements and products, and the lists filtered on `archived=true`. Each model unset the `SoftDeleteBehavior` that every core `ActiveRecord` has (`deleted_at`, `notDeleted()`/`deleted()`, ADR 020), and the services, the dashboard and the searches each wrote their own `archived = false` condition.

That was a second way of saying "deleted" next to one the code already had, and it worked differently: the REST endpoints had no DELETE, archiving was a field on the edit form that any update could set or clear, and every hand-written query had to remember the flag. The template's draft PR [andregabrielmelo/yii2-angular-docker-template#39](https://github.com/andregabrielmelo/yii2-angular-docker-template/pull/39) brings soft delete back as a standalone behavior after the template removed it. Stockroom came from template v0.3.0, before that removal, so its `SoftDeleteBehavior` is already here. It does the same as #39's, which differs only in working on any Yii ActiveRecord and in no other behavior knowing about it. Here the audit log records a soft delete or restore as its own entry, `PositionBehavior` closes the gap, and `CloneableBehavior` skips `deleted_at`. Stockroom needs none of #39's changes, so none are ported.

## Decision

- `category`, `product` and `customer` have `deleted_at` (`Migration::softDeleteColumns()`) and keep `SoftDeleteBehavior`. The migration that drops `archived` sets an archived row's `deleted_at` to its `updated_at`, so no row changes what it shows.
- `DELETE /api/{categories,products,customers}/{id}` soft-deletes (204). `POST /api/{...}/{id}/restore` brings the row back and answers it (200). Both need the `:write` permission. Restore is `ActiveController`'s `restore` action (`RestoreAction`), which finds the record among the deleted ones only. Restoring a row that isn't deleted is a 404, as a second DELETE is. Like every route, it exists only where `config/routes.php` lists it.
- The lists leave deleted rows out. `?deleted=true` lists only the deleted ones, for a search model that sets `SearchModel::$deletedFilter`; for any other, the parameter is ignored. The rows show `deleted_at` (null when not deleted).
- What a deleted row can't do, it can't do because the code checks `notDeleted()`. No new stock movement for a deleted product (`StockService`), and no new order line for one either (`OrderService::activeProducts()`, so a draft with one can't be confirmed). No new order for a deleted customer, and no draft can move to one (`requireCustomer()`). A draft that already has one keeps it. A product can't be created in or moved to a deleted category (`Product`'s `exist` rule), but it can stay in one deleted later. The dashboard counts only products that aren't deleted.
- What points at a deleted row still shows it: relations use `find()` (ADR 020), so an order's customer and lines, and a movement's product, keep their name and SKU, and a confirmed order with a deleted product still ships.

## Consequences

- One meaning of "deleted" for every model, with the scopes the core already tests. A hand-written query that chooses rows for something new must call `notDeleted()`, as ADR 020 says.
- A deleted product keeps its SKU, and a deleted category its name: the unique indexes cover every row, so the row can always be restored. Creating another product with that SKU is the usual 422; restore the deleted one instead.
- Deleting is no longer a field of the edit form. The pages have Delete (confirmed) and Restore buttons, and a "Deleted only" filter, in place of the checkboxes.
- The API change is breaking: `archived` is gone from the fields, the requests and the filters.
- Nothing is ever removed for good through the API. `hardDelete()` exists for code that needs it, and a guest's workspace is still removed whole (ADR 021).
