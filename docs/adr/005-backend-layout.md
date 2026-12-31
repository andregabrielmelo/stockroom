# 005. One Yii application: `core/`, `domain/<feature>/`, `modules/v1/`

Status: Accepted (2026-12-30)

## Context

The backend began with yii2-app-advanced's `api/`, `console/` and `common/`. That layout suits several Yii web applications sharing models. Here the only web application is the API, so the split cost three config trees and three namespaces for nothing.

Two later layouts didn't hold up either:

- Everything that isn't web code went in `core/`, in folders by kind. That mixed stock rules with Yii extensions.
- Models went inside `modules/v1/`. Services and commands then imported from a versioned web module, and a `v2` module would have had to import `v1`'s models. Yii's guide keeps shared models out of version modules for this reason.

## Decision

- **One application** in the `app\` namespace, laid out like Yii's basic template: `config/`, `controllers/`, `modules/`, `core/`, `domain/`, `commands/`, `migrations/`, `mail/`, `web/`, `tests/`. `config/common.php` holds what both entry points share. `web/index.php` adds `config/web.php` and `yii` adds `config/console.php`.
- **`core/`** is the framework layer: what extends Yii (`auth/`, `behaviors/`, `db/`, `rest/`, `web/`...). It names no domain class.
- **`domain/<feature>/`** holds Stockroom's code (`catalog`, `inventory`, `orders`, `users`, `workspaces`), split by kind into `models/`, `queries/`, `services/`, `enums/`, `exceptions/` and `components/`. A feature only has the folders it needs, and the namespace follows the folder (`app\domain\orders\models\Order`). `Role` and `Permission` live in `users/enums/`.
- **`modules/v1/<feature>/`** holds the endpoints: `controllers/`, `requests/`, `searches/`. The controllers are listed in `v1\Module::$controllerMap` ([009](009-versioned-urls.md)).
- **Dependencies go one way.** `modules/` and `commands/` use `domain/`, which uses `core/`. One feature may use another (orders use `StockService`). Code under `core/` and `domain/` also runs in the console, so it never reaches for `request`, `response` or the signed-in `user`.
- Gii takes the feature's namespaces: `--ns='app\domain\<feature>\models' --queryNs='app\domain\<feature>\queries'`.

## Consequences

- A rule about orders is in `domain/orders/`, and an extension of Yii is in `core/`. Code in `core/` can be compared with the template's.
- No tool enforces the dependency direction. A `grep` for `app\modules` in `core/` and `domain/` checks it.
- Classes of one feature import each other across kinds (`Order` imports `enums\OrderStatus`).
