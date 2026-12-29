# 021. Workspaces: one shared, one per guest

Status: Accepted (2026-12-29). Supersedes [015](015-single-tenant.md).

## Context

Stockroom is a portfolio app: visitors try it as guests, without signing up. Guests must be able to create products, receive stock and confirm orders, which is to say change data, without seeing or changing anyone else's, and without leaving data behind forever. ADR 015 kept the template single-tenant and named where a tenant filter would plug in.

## Decision

- A `workspace` table. The migration creates the one shared workspace (a unique index allows only one with `is_guest = false`); each guest gets a workspace of their own with an `expires_at`.
- Every user belongs to a workspace (`user.workspace_id`). A new user joins the current workspace, or the shared one when there is none (signing up).
- `CurrentWorkspace` (`Yii::$app->workspace`) holds the workspace the running code works in. The API sets it from the signed-in user (the `user` component's `afterLogin`, in `web.php`); console commands set it themselves. `core/` reads it there, never from the signed-in user.
- Every domain model extends `WorkspaceRecord`: `find()` adds `workspace_id = <current>`, and a new record gets the current workspace on insert. Without a current workspace both throw, so no query sees every workspace by mistake. Clients never send or see `workspace_id`.
- Unique rules and indexes include `workspace_id` (`(workspace_id, sku)`), so two guests can use the same SKU.
- Domain tables reference `workspace` with `ON DELETE CASCADE`, and each other with the default `NO ACTION`, checked at the end of the statement: deleting a guest workspace removes the guest user and everything in it in one statement.
- The users admin lists and finds only its own workspace's users.

## Consequences

- One filter, in one place, keeps guests apart; a query that bypasses `find()` (`updateAll()`, `deleteAll()`, raw SQL) must add `workspace_id` itself.
- Tests run in the shared workspace (`TestCase::setUp()`); signing in switches to the user's, as the API does.
- Real tenancy (companies signing up) would build on this: a workspace per company instead of per guest.
