# 025. Soft delete only where a model needs it: users

Status: Superseded by [027](027-soft-delete-behaviors.md) (2026-12-30). Accepted 2026-12-29. Supersedes [020](020-opt-in-soft-delete-scopes.md).

## Context

The template's `ActiveRecord` attached a `SoftDeleteBehavior` to every model: `delete()` set `deleted_at`, `restore()` cleared it, `hardDelete()` and `safeDelete()` removed rows, and the behavior could soft-delete through any columns and values (an `is_deleted` flag, a status) with before and after events that `AuditLogBehavior` and `PositionBehavior` listened to. [020](020-opt-in-soft-delete-scopes.md) made the scopes opt-in: `find()` returns every row, `notDeleted()` and `deleted()` narrow it.

In Stockroom every domain model (categories, products, customers, orders and their lines, the stock tables, workspaces) unset the behavior: they delete rows, or never delete them (an order is cancelled, not deleted). Only `User` kept it, and needs it: `created_by`, `updated_by` and `audit_log.user_id` point at users, and `user_email_unique` covers only rows without `deleted_at`, so a deleted user's email can sign up again. The rest (restore, other columns, the events, `touchAttributes`, `safeDelete()`) served only the tests' own models. Every new model had to unset it, and every reader had to learn it.

## Decision

- No soft delete in the base class: `ActiveRecord::delete()` is Yii's and removes the row. There is no `SoftDeleteBehavior`, `softDelete()`, `hardDelete()`, `safeDelete()`, restore, or `Migration::softDeleteColumns()`.
- `find()` stays plain Yii: every row. `ActiveQuery::notDeleted()` and `deleted()` stay, and add the model's `notDeletedCondition($alias)` and `deletedCondition($alias)`, qualified with the query's alias (call `alias()` first). The base class returns `null` for both: `notDeleted()` keeps every row, `deleted()` none.
- `ActiveController` (index, view, update, delete) and `SearchModel::search()` still add `notDeleted()`, so a deleted record a model keeps is a 404 and is never listed.
- `User` keeps its deleted rows: it overrides `delete()` to set `deleted_at` through `save()` (so `updated_at` and `updated_by` change with it) and overrides both conditions (`deleted_at` is or isn't null). The account flows find users through `notDeleted()` (`UserActiveQuery::active()`, the email lookup).
- A model that later needs to keep its deleted rows does the same: its own column, `delete()` and conditions. When a third model needs it, extract what they share.

## Consequences

- Models no longer unset a soft-delete behavior, and new tables get no `deleted_at` column.
- The audit log records a user's deletion as `updated` (`deleted_at` from null to the time); its actions are `created`, `updated` and `removed`, no longer `soft_deleted` and `restored`.
- A deleted user can't be restored through the code; set `deleted_at` back to null in the database if one must be.
- A query written by hand, a relation, or a `joinWith()` on users includes deleted ones unless it calls `notDeleted()` (on a relation, through its callback).
- `core/` departs further from the template's; changes to the template's soft delete don't apply here.
