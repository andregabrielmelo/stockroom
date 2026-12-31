# 026. `domain/<feature>/` for Stockroom's own code, `core/` for the framework layer

Status: Accepted (2026-12-30). Supersedes [002](002-one-yii-application.md). Its flat feature folders are superseded by [028](028-domain-subfolders.md) (2026-12-30).

## Context

[002](002-one-yii-application.md) put everything that isn't web code in `core/`, in folders named for their kind (`models/`, `enums/`, `services/`), and dropped a `domain/<feature>/` folder because it held one feature that the core already depended on. Stockroom now has five features (catalog, inventory, orders, users, workspaces), with ten models and five services, all next to the classes that extend Yii. `core/` no longer shows what is framework and what is app: a rule about stock sits in `core/services/` next to `UserService`, and the next model for orders goes in the same folder as `AuditLog`.

Moving the models into `modules/v1/<feature>/` was tried and dropped. `core/services/`, the console commands and the tests' scripts then import from a versioned web module, and a `v2` would import `v1`'s models. The Yii guide's REST versioning keeps the shared models out of the version modules, and the version modules only extend them, for the same reason.

The framework folders of `core/` already name no domain class except `db/WorkspaceRecord` and `components/CurrentWorkspace`, which are the workspace rules of [021](021-workspaces-for-guests.md), so the split is a move with no change in behavior.

## Decision

- The backend stays one application in the `app\` namespace. 002's config files, entry points and `@app` alias don't change.
- `core/` (`app\core\`) is the framework layer only: `auth/`, `base/`, `behaviors/`, `components/`, `db/`, `enums/` (the `Values` trait), `exceptions/` (`ErrorCode`, `ValidationException`), `helpers/`, `log/`, `messages/`, `models/` (`AuditLog`, which `AuditLogBehavior` writes), `rest/`, `web/`. Nothing in it names a domain class.
- `domain/` (`app\domain\`) holds Stockroom's own code, one flat folder per feature: `catalog/`, `inventory/`, `orders/`, `users/`, `workspaces/`. A feature's models, query classes, enums, services with their interfaces, and exceptions sit together: `app\domain\orders\Order`, `OrderStatus`, `OrderService`. Services are still bound by their interface in `config/common.php` ([003](003-services-behind-interfaces.md)).
- `Role` and `Permission` go in `domain/users/`. Every feature adds permissions to them, but only users are assigned roles ([012](012-rbac-roles-in-code.md)).
- `modules/v1/<feature>/` stays web-only (`controllers/`, `requests/`, `searches/`: [024](024-versioned-urls.md)). Where a feature has both, the folder has the same name in `domain/` and in `modules/v1/`.
- Dependencies go one way: `modules/`, `controllers/` and `commands/` → `domain/` → `core/`. A domain feature may use another one (`orders` uses `inventory`'s `StockService`). `core/` uses neither of them, and `domain/` never uses `modules/`.
- Gii writes a model to its feature's namespace: `./yii gii/model --ns='app\domain\<feature>'`.
- As before, nothing in `core/` or `domain/` reaches for `request`, `response` or the signed-in `user`.

## Consequences

- A rule about orders is in `domain/orders/`; an extension of Yii is in `core/`. A new feature gets a `domain/<feature>/` folder and, if it has endpoints, a `modules/v1/<feature>/` one.
- `core/` can be compared with the template's `core/` again: anything that differs is a framework change, not app code.
- No tool enforces the direction of the dependencies. AGENTS.md states it, and a `grep` for `app\modules` in `core/` and `domain/` checks it.
- Every class outside `core/`'s framework folders changes namespace once. The API, the JSON and the database don't change.
- The tools that list folders one by one must name `domain/`: Composer's PSR-4 map, PHPStan's `paths`, Rector, PHP-CS-Fixer, PHPUnit's `<source>`, `MessagesTest`'s folders, and the `COPY` lines of the production `Dockerfile`.
