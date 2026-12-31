# 018. Soft delete through two opt-in behaviors

Status: Accepted (2026-12-30)

## Context

Users, categories, products and customers can't be removed, because other rows point at them (`created_by`, movements, orders). The template's `ActiveRecord` once soft-deleted every model and filtered deleted rows in `find()`. That broke Yii's `refresh()`, `findOne()` and relations, and every model that didn't need it had to opt out. Later, categories, products and customers had a hand-written `archived` flag instead, checked in a dozen places.

yii2tech/ar-softdelete and cornernote/yii2-softdelete both split soft delete into a model behavior and a query behavior. They also carry features nothing here needs, like hard and "safe" deletes and a `delete()` replaced through events. The replaced `delete()` returns false, which makes Yii's `DeleteAction` answer 500.

## Decision

- **`find()` returns every row and `delete()` removes it, as in Yii.** The base classes know nothing about soft delete.
- **`core/behaviors/SoftDeleteBehavior`** provides `softDelete()`, `restore()` and `isDeleted`.
  - By default it sets `deleted_at` to the time, and null means kept.
  - It saves through `save()`, so the timestamp, blame, audit and optimistic-lock behaviors all run. A stale version is a 409.
  - Before and after events run in one transaction with the save.
  - Both operations are idempotent.
- **`core/behaviors/SoftDeleteQueryBehavior`** provides `notDeleted()` and `deleted()`, qualified with the query's alias (call `alias()` first).
- **The models that keep deleted rows** (`User`, `Category`, `Product`, `Customer`):
  - attach `SoftDeleteBehavior`, and give their query class `SoftDeleteQueryBehavior`;
  - override `delete()` as `return $this->softDelete() ? 1 : false;`.

  Domain services filter what they use with `notDeleted()`: a deleted product can't be ordered or moved.
- **The API.** For categories, products and customers:
  - `DELETE` soft-deletes (204);
  - `POST …/{id}/restore` (`RestoreAction`, behind `<resource>:restore`) restores and returns the record;
  - a deleted record is still found by id;
  - lists leave deleted records out, and `?deleted=true` lists only them;
  - the JSON includes `deleted_at`.

  A deleted user is a 404 and can't be restored.

## Consequences

- A query, relation or `joinWith()` written by hand on these models includes deleted rows unless it calls `notDeleted()` (on a relation, in its callback).
- The audit log records a soft delete or a restore as `updated`.
- A PATCH on a deleted record is allowed and leaves it deleted.
