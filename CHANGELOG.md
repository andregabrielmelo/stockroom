# Changelog

Releases follow [Semantic Versioning](https://semver.org/); each is a `release/<version>` (or, for a fix, `hotfix/<version>`) branch merged into `main` and tagged `v<version>`. The template's own history is in [its changelog](https://github.com/andregabrielmelo/yii2-angular-docker-template/blob/main/CHANGELOG.md).

## Unreleased

## 0.5.0 (2026-12-31)

- **`PermissionResource` is now `Resource`** (`app\domain\users\enums\Resource`): the enum an `ActiveController`'s `$resource` takes, renamed to read as the property does. Its cases and values are unchanged, so the permissions, the roles and the API stay as they were; no `rbac/sync` needed.

## 0.4.0 (2026-12-31)

- **Searches ignore accents:** `q` on every list matches through PostgreSQL's `unaccent` (`SearchModel::textMatches()`), so "sao joao" finds "São João".
- **Quieter error log:** client errors (4xx, and a stale version's 409) no longer reach `runtime/logs/error/` or `warning/`. `request/` now has every request, failed ones included, at info level, with its status.
- **CORS without credentials:** the API no longer sends `Access-Control-Allow-Credentials: true`. It reads no cookie, so it allows no credentials.
- **`StockService` is the only writer of stock:** confirming, shipping and cancelling an order go through `reserve()`, `ship()` and `release()`, and `OrderService` no longer locks balances or writes reservations itself. No change to the API.
- The unused `logout` route is gone; `/api/v1/auth/logout` is still a 404.
- **ADRs consolidated** ([`docs/adr/`](docs/adr/README.md)): superseded records were folded into the ones that replaced them, and the 29 records became 21, renumbered by topic. The ADR index maps the old numbers, which the releases below still use.
- **Layer dependencies checked:** `composer check` fails when `core/` names a domain class or `core/` or `domain/` uses `modules/` (`disallowedNamespaces` in `phpstan.neon`, [ADR 005](docs/adr/005-backend-layout.md)).

## 0.3.1 (2026-12-31)

- **Row actions:** the categories, products, customers and users lists open a row's actions from a ⋯ menu instead of inline buttons, shown only when the user may take one. Delete is the red item and still asks for confirmation; a deleted row offers Restore.
- **Filters:** the orders status filter and the stock ledger type filter show "All statuses" and "All types" instead of a blank trigger.
- **Layout:** the dashboard's summary cards no longer touch the "Recent stock movements" card; the order page's quantities are left-aligned, and "Cancel order" is red.

## 0.3.0 (2026-12-31)

- **Breaking: versioned URLs** ([ADR 024](docs/adr/009-versioned-urls.md), superseding 008): the endpoints moved from `/api/...` to `/api/v1/...` (`/api/v1/auth/login`, `/api/v1/orders/{id}/confirm`); the health check stays at `/api/health-check`. nginx's auth rate limit moved with them, and the smoke test checks it.
- **Breaking: soft delete for categories, products and customers** ([ADR 027](docs/adr/018-soft-delete-behaviors.md)): `archived` is gone from the API and the pages, replaced by `deleted_at`. `DELETE /api/v1/{categories,products,customers}/{id}` soft-deletes the record and `POST .../{id}/restore` brings it back, behind the new `categories:restore`, `products:restore` and `customers:restore` (Admin and Manager). Lists leave deleted records out, and `?deleted=true` lists only those; a deleted record can still be read by id. The list pages get a "Deleted only" filter, a Deleted badge, and Delete and Restore actions. A user's deletion is now in the audit log as `updated` (with `deleted_at` set) instead of `soft_deleted`.
- **Breaking: order lines are their own resource** ([ADR 029](docs/adr/020-orders.md), superseding part of 023): POST and PATCH `/api/v1/orders` no longer take `lines`; `POST /api/v1/orders/{id}/lines` adds one, and `PATCH` or `DELETE .../lines/{lineId}` changes or removes it. The order page edits a draft one line at a time. A transition or edit the order's status doesn't allow (shipping a draft, confirming twice, editing a confirmed order) is now a 422 on `status`, not a 409; a stale `version` is still a 409.
- **Lists:** unknown `fields` and `expand` names are ignored, as Yii does, instead of a 422. Lists read every column and load the relations they show up front.
- **Fix:** confirming or cancelling an order now updates the stock balance's `updated_at`.
- **`Location` on every 201:** creating an order, a receipt or an adjustment now names the new resource, as users, categories, products and customers already did.
- **No `Idempotency-Key` on stock for now** ([ADR 022](docs/adr/019-physical-and-reserved-stock.md)): receipts and adjustments no longer take the header, and the `stock_movement.idempotency_key` column is gone; a retry records the movement again. The design to bring back is in `TODO.md`. Stock movements and orders also no longer write business-log lines: the ledger and `audit_log` already say who changed what, and when.
- **`domain/` folder** ([ADR 026](docs/adr/005-backend-layout.md), superseding 002, and [ADR 028](docs/adr/005-backend-layout.md)): Stockroom's models, queries, services and enums moved from `backend/core/` to `backend/domain/<feature>/`, a subfolder per kind (`app\domain\orders\models\Order`); `core/` keeps only the framework layer, whose behaviors now depend on Yii alone.

## 0.2.1 (2026-12-29)

- **Fail fast:** the mailer is built at startup, so a bad `MAILER_DSN` (a typo, or a scheme like `resend://` whose bridge isn't installed) stops `migrate`, and with it the deploy, instead of answering every sign-in with a 500.
- **Forms:** selects show the chosen option's label instead of its value (an id) in the product, order and stock movement dialogs and in the list filters; number inputs leave a space between the value and the spin buttons.

## 0.2.0 (2026-12-29)

- **Deploy:** images are also pushed as `latest`, which the server's `.env` names and the Deploy job pulls; `deploy.sh <sha>` rolls back to a commit's images. The server keeps Stockroom in `/opt/stockroom` as `compose.yaml` and `.env`, so plain `docker compose` works there. A failed deploy restarts the images that were running before, by digest.

## 0.1.1 (2026-12-29)

- **CI:** Secret Scan ignores a made-up `Idempotency-Key` in a test that gitleaks reported as a key. This release's push to `main` publishes the first images to GitHub's registry.

## 0.1.0 (2026-12-28)


- Started from yii2-angular-docker-template v0.3.0, renamed to Stockroom.
- **Roles:** `manager` (everything but the users admin) and `clerk` (stock and orders over a read-only catalog) join `admin` and `user`, with the permissions for categories, products, customers, stock, orders and the dashboard.
- **Workspaces** ([ADR 021](docs/adr/017-workspaces-for-guests.md)): one shared workspace and one per guest. Users belong to one; `WorkspaceRecord` limits every domain query to the current workspace. The users admin sees only its own workspace's users.
- `./yii user/assign-role <email> <role>` gives the first admin their role.
- **Catalog:** categories and products (`/api/categories`, `/api/products`), archived instead of deleted. A product has a SKU unique in its workspace, an exact two-decimal price, a minimum stock, and a stock balance (on hand, reserved, available). The products page filters by category, low stock and archived.
- **Inventory** ([ADR 022](docs/adr/019-physical-and-reserved-stock.md)): a stock ledger (`/api/stock-movements`) of receipts, shipments and adjustments, each changing the balance in one transaction that locks it. Receipts and adjustments take an `Idempotency-Key`; stock never goes under what's reserved. Business events are logged to `runtime/logs/business/`.
- **Orders** ([ADR 023](docs/adr/020-orders.md)): customers (`/api/customers`, archived instead of deleted) and orders (`/api/orders`). Drafts are edited with optimistic locking; confirm reserves the stock of every line or none, ship takes it out through the ledger, cancel releases it. A double click or a stale tab is a 409; two confirms racing for the last units reserve them once.
- **Dashboard** (`/api/dashboard`, the home page for those with `dashboard:read`): active products, low-stock products, orders by status and the latest stock movements, each from one query. The stock ledger, the order page and the dashboard load products with their stock up front (no query per row).
- **Guests and demo data:** "Try it as a guest" (`POST /api/auth/guest`) signs in to a new workspace of fictional sample data, as a Manager, for 24 hours; limited to 5 an hour per address and 100 alive at once. `./yii demo/seed` fills an empty workspace; `./yii demo/prune` (and every guest sign-in) deletes expired guests with their data, role assignments and audit entries.
- **Hardening:** nginx limits `/api/auth/` per client address (10 a minute, bursts of 10; 429 beyond), closing the template's TODO. Refused requests are logged as business events with the user and route. The smoke test also signs in as a guest.
- **Dependencies:** egulias/email-validator 4.0.7, for two advisories against 4.0.5 (SMTP command injection, quadratic CPU use on long Unicode domain labels).
