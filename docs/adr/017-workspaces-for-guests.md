# 017. Workspaces: one shared, one per guest

Status: Accepted (2026-12-29)

## Context

Stockroom is a portfolio app: visitors try it as guests, without signing up. Guests must be able to change data (create products, receive stock, confirm orders) without seeing anyone else's, and without leaving data behind forever.

## Decision

- **Workspaces.** A `workspace` table holds the one shared workspace (a unique index allows only one with `is_guest = false`) and one workspace per guest, each with an `expires_at`. Every user belongs to one (`user.workspace_id`).
- **The current workspace.** `CurrentWorkspace` (`Yii::$app->workspace`) is the workspace the running code works in. The API sets it from the signed-in user (`afterLogin` in `web.php`), and console commands set it themselves.
- **Scoping.** Every domain model extends `WorkspaceRecord`:
  - `find()` adds `workspace_id = <current>`;
  - a new record joins the current workspace;
  - both throw when no workspace is set.

  Clients never send or see `workspace_id`. `User` is the exception: it extends `ActiveRecord`, because signing in finds a user before any workspace is known. The users admin filters by workspace itself.
- **Database.** Unique indexes include `workspace_id` (`(workspace_id, sku)`). Domain tables reference `workspace` with `ON DELETE CASCADE`, so deleting a workspace removes everything in it in one statement.
- **Guests.** `POST /api/v1/auth/guest` (`GuestService`) creates a workspace that expires after 24 hours, fills it with demo data through the same services real use goes through, and creates a Manager whose only way in is the token returned then. Limits: 5 guests per address per hour, and 100 live guest workspaces.
- **Pruning.** Expired guest workspaces are pruned on every guest sign-in and by `./yii demo/prune`: their role assignments and audit entries first, then the workspace.

## Consequences

- One filter in one place keeps guests apart. Anything that bypasses `find()` (`updateAll()`, `deleteAll()`, raw SQL) must add `workspace_id` itself.
- Tests run in the shared workspace. Signing in switches to the user's workspace, as the API does.
- Real multi-tenancy (companies signing up) could build on this, with a workspace per company.
