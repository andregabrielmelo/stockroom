# 027. Soft delete through two behaviors, attached by the models that keep deleted rows

Status: Accepted (2026-12-30). Supersedes [025](025-soft-delete-only-for-users.md).

## Context

[025](025-soft-delete-only-for-users.md) took the soft-delete behavior out of the base class and let `User` write its own: a `delete()` that sets `deleted_at`, and the conditions `ActiveRecord::notDeletedCondition()` and `deletedCondition()`, which `ActiveQuery::notDeleted()` and `deleted()` added and which `ActiveController` and `SearchModel` applied to every model. It said to extract what they share once a third model needed it.

Categories, products and customers then needed it too. Products, movements and orders point at them, so they were never deleted but "archived": a boolean `archived` column set through PATCH, and `['archived' => false]` written by hand in the order and stock services, a validation rule, three searches and the dashboard. That made two names for one idea, and four models with their own versions of it. The scopes were also still in the base classes, so every model and every list knew about soft delete, even though only one model used it.

Stockroom has no users or data in production yet, so the change could be a clean one: no compatibility for `archived`, the migrations edited in place.

yii2tech/ar-softdelete and cornernote/yii2-softdelete both split it into a model behavior and a query behavior that a model attaches. They also carry more than Stockroom needs: hard and "safe" deletes (fall back to a soft delete when a foreign key refuses), a `delete()` replaced through `EVENT_BEFORE_DELETE` (which makes it return false, and Yii's `DeleteAction` answer 500), restore values derived from the deleted ones, and a "deleted" condition that compares with the deleted value, which fails for a timestamp.

## Decision

- **`core/behaviors/SoftDeleteBehavior`** (Yii only): `softDelete()`, `restore()` and `getIsDeleted()`.
  - It is configured by `$softDeleteAttributeValues` (a closure is called with the record) and `$restoreAttributeValues` (plain values) for the same attributes. Both must be set and match, or `init()` throws.
  - By default `deleted_at` is set to the time, and null means kept.
  - Each change saves through `save()` with the attributes and `$touchAttributes` (`updated_at`, `updated_by`), so the timestamp, blame and audit behaviors run, the version goes up once, and a stale version throws `StaleObjectException` (409).
  - It raises `EVENT_BEFORE_SOFT_DELETE` / `EVENT_BEFORE_RESTORE` (cancellable) and `EVENT_AFTER_SOFT_DELETE` / `EVENT_AFTER_RESTORE`, in one transaction with the save.
  - Both operations are idempotent. A record already in the target state is left alone, with no event and no save.
- **`core/behaviors/SoftDeleteQueryBehavior`**: `notDeleted()` (every restore value) and `deleted()` (`NOT` that, which holds for a time and for a flag). Both use the model's `SoftDeleteBehavior` and the query's alias, so call `alias()` first.
- **`find()` returns every row**, as in Yii ([020](020-opt-in-soft-delete-scopes.md)'s reasons hold). There is no `withDeleted()`, since nothing needs lifting.
- **The base classes know nothing about soft delete.**
  - `ActiveRecord::delete()` and `ActiveQuery` are Yii's.
  - `ActiveController::findModel()` and its plain index start from `query()`, every row by default.
  - `SearchModel` starts from `find()`.
- **The models that keep deleted rows**:
  - `User`, `Category`, `Product` and `Customer` attach `SoftDeleteBehavior`.
  - Their query classes (`UserActiveQuery`, `CategoryQuery`, `ProductQuery`, `CustomerQuery`) attach `SoftDeleteQueryBehavior`. A `WorkspaceRecord` builds its own query class through `inWorkspace()`.
  - Each overrides `delete()` as `return $this->softDelete() ? 1 : false;`.
  - The domain services filter what they use with `notDeleted()`: a deleted customer or product can't be ordered or moved, and a deleted category can't take a product.
- **The API**:
  - Categories, products and customers: `DELETE /api/v1/<resource>/{id}` soft-deletes (204, also when already deleted), and `POST /api/v1/<resource>/{id}/restore` (`core/rest/RestoreAction`, opt-in) restores and returns the record.
  - Restoring needs `<resource>:restore`, which Admin and Manager have; deleting stays under `<resource>:write`.
  - A deleted record is still found by id.
  - Lists leave deleted records out, `?deleted=true` lists only them, and `deleted` takes only `true` or `false` (anything else is a 422).
  - The JSON has `deleted_at`.
  - Users are as before: a deleted user is a 404 and never listed (`UsersController::query()`, `UserSearch`), and there is no restore.
- **Left out until something needs them**: `hardDelete()`, a "safe" delete, and a replaced `delete()`.

## Consequences

- `archived` is gone. The columns are `deleted_at timestamptz`, the field is `deleted_at`, and the frontend reads it through `isDeleted()` (`shared/types/deletable.ts`).
- A database migrated before this change needs `./yii migrate/fresh`, since the migrations were edited in place.
- The audit log records a soft delete or restore as `updated`.
- A query, relation or `joinWith()` written by hand on these models includes deleted rows unless it calls `notDeleted()` (on a relation, in its callback).
- A new model that keeps deleted rows attaches both behaviors and overrides `delete()`. A model whose kept value isn't null needs a default rule for it, since a new record doesn't load the column's default.
- A PATCH on a deleted record is allowed and leaves it deleted.
