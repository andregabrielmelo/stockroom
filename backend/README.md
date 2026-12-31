# Backend

The Yii2 REST API. It runs in Docker (`compose.yaml` at the repository root): PHP 8.5 FPM in the `api` container, behind `nginx` on <http://localhost:8080>. Every route lives under `/api`. The stack's versions and docs (the Yii 2 guide and API, the PHP manual, PostgreSQL, the tools) are in [Stack and references](../docs/references.md#backend).

Run PHP, Composer and `./yii` **inside the `api` container**, so they use its PHP version and extensions:

```bash
docker compose exec api composer install
docker compose exec api composer check          # composer validate + code style + PHPStan + Rector (what CI runs)
docker compose exec api composer test           # migrate the test database (tests/bin/yii), run the Unit and Functional suites
docker compose exec api composer cs:fix         # fix code style (PHP-CS-Fixer, PER-CS)
docker compose exec api composer rector:fix     # apply Rector's changes
docker compose exec api ./yii migrate           # apply migrations (also done when the container starts)
docker compose exec api ./yii migrate/create 'app\migrations\CreatePostTable'   # a table with the core columns
docker compose exec api ./yii gii/model --tableName=post --modelClass=Post --ns='app\domain\posts\models'
docker compose exec api ./yii rbac/sync         # write the Role and Permission enums to the RBAC tables
```

## Layout

| Folder | What goes there |
| --- | --- |
| `config/` | `common.php` (shared by both applications: db, mailer, log, i18n, auth), `web.php` (the API, with the APCu cache ([ADR 016](../docs/adr/016-apcu-cache.md))), `console.php` (`./yii`, with an `ArrayCache`), `test.php` (the tests), `routes.php` (every route), `params.php`; Gii's settings are in `common.php`, in development only |
| `controllers/` | The API's own controllers (`site`) |
| `modules/v1/` | The endpoints: `Module.php` lists the controllers, and each feature has a folder (`auth/`, `users/`) with `controllers/`, `requests/` input models and `searches/` ([ADR 009](../docs/adr/009-versioned-urls.md)) |
| `core/` | The framework layer (below): what extends Yii, shared by the API and the console |
| `domain/` | Stockroom's own code, a folder per feature: models, enums, services (below, [ADR 005](../docs/adr/005-backend-layout.md)) |
| `commands/` | The console's controllers (`rbac`) |
| `migrations/` | Namespaced migrations (`app\migrations\M<yymmddhhmmss><Name>`); `templates/` holds what `./yii migrate/create` writes |
| `mail/` | Email views |
| `web/` | `index.php`, the API's entry point (`yii` is the console's) |
| `runtime/` | Logs, caches and the debug panel's data (not committed) |
| `tests/` | PHPUnit (`phpunit.xml.dist`): `Unit/`, `Functional/`, `Support/` (`TestCase`, `ApiTestCase` and its `TestResponse`, `TestMailer`; test-only models and endpoints in `App/`, their tables in `Migrations/`), and `bin/yii`, the console on the test database |
| `tools/` | Development tools that aren't part of the app: `CodeStyle/`, the template's own PHP-CS-Fixer rules (not in the production image) |
| `stubs/` | For PHPStan only: `Application.php`, the type of `Yii::$app` with the app's components |
| `docker/` | The PHP image (`Dockerfile`: targets `dev`, and `prod` for production), PHP and FPM settings, the dev entrypoint, the production `migrate.sh`, the dev nginx config |

One application, two entry points: `web/index.php` merges `config/common.php` with `config/web.php`, and `yii` merges it with `config/console.php` ([ADR 005](../docs/adr/005-backend-layout.md)). Everything is in the `app\` namespace, autoloaded through Composer's PSR-4 map (`tests\` in development); `@app` is the backend folder. Code the console runs (`core/`, `domain/`) never uses web-only classes such as `Yii::$app->request`.

## The core layer (`core`)

The framework layer every feature builds on. It names no class from `domain/` or `modules/`, and nothing in it reaches for `request`, `response` or the signed-in `user`.

| Folder | What it gives you |
| --- | --- |
| `models/`, `enums/` | `AuditLog` (the `audit_log` rows `AuditLogBehavior` writes), and the `Values` trait (gives a backed enum a `values()` list) |
| `auth/` | `Jwt` (the `jwt` component: signs and verifies access tokens), `JwtHttpBearerAuth` (the bearer-token filter every `Controller` uses), `OpaqueToken` (random tokens, stored hashed), `SystemClock` |
| `rest/` | `Controller`: JSON (or XML on request), bearer-token auth except for `$noAuthActions`, Yii's `RateLimiter` for signed-in users, `validate($model, $data)`, Yii's `Serializer` (lists as `{items, _links, _meta}`), and a model returned with errors as a 422. `ActiveController`: Yii's index/view/create/update/delete/options actions for one model, with `<resource>:read`/`:write` permissions (Yii's `AccessControl`; `checkAccess()` for rules about one record), pagination (`page`, `limit` ≤ 100), `sort=-name,id`, and a search model (`SearchModel`); `findModel()` and the plain index start from `query()`. `RestoreAction`: `POST .../{id}/restore` for a model with `SoftDeleteBehavior`, opt-in (in `actions()` under `RestoreAction::NAME`) |
| `base/` | `SearchModel`: `q` (a text search, at most 200 characters) and loading and validation (a 422) for a list's search; a subclass declares its filters and builds the query, with its eager loading, in `query()` |
| `db/` | `ActiveRecord`: the same behaviors for every model (below); `find()` is Yii's, and a model's own query class extends `yii\db\ActiveQuery`. `Migration`: `timestampColumns()`, `blameColumns()`, `versionColumns()`, `positionColumn()`, `addPositionConstraint()` |
| `behaviors/` | `AuditLogBehavior` (writes `AuditLog` rows), `BooleanTypecastBehavior`, `CloneableBehavior` (copy a record and what it owns), `PositionBehavior` (a 1..n order per group), `SoftDeleteBehavior` and `SoftDeleteQueryBehavior` (below), `RequestLoggerBehavior` (one log line per request, and the `X-Request-ID` header; attached to the `response` component in `config/web.php`) |
| `exceptions/` | `ErrorCode` (the int codes a client tells apart: `EmailNotConfirmed = 1`, `ValidationFailed = 2`), `ValidationException` (422); `domain/users/exceptions/` has `EmailNotConfirmedException` (403). Everything else throws Yii's HTTP exceptions ([ADR 011](../docs/adr/011-yii-error-format.md)) |
| `web/` | `ErrorHandler`: Yii's error shape plus a 422's `errors`, and a `StaleObjectException` as a 409 |
| `components/`, `log/` | `RequestId` (`X-Request-ID`), `FileTarget` (a file under `runtime/logs/`, optionally one a day) |
| `helpers/` | `CorsHelper` (the origins in `CORS_ALLOWED_ORIGINS`, empty by default), `DateHelper` (a stored timestamp as ISO 8601 in the app's time zone) |
| `messages/` | pt-BR translations of the `app` and `app/error` categories (English is the source) |

### Models

Generate a model with Gii, `./yii gii/model --tableName=project --modelClass=Project --ns='app\domain\projects\models'` (or the Model Generator at <http://localhost:8080/gii>). Its template, `tools/gii/model/model.php`, writes a final class on `app\core\db\ActiveRecord` with `fields()` (timestamps through `DateHelper`, secret-looking columns and `deleted_at` left out) and `optimisticLock()` with a default-0 `version` rule when the table has a `version` column. The template also writes a `behaviors()` that unsets what the table has no columns for. Keep only the rules for what a client may set, and the fields clients need ([the feature guide](../docs/adding-a-feature.md), step 2).

`ActiveRecord::behaviors()` returns the same list for every model, for the columns the migration template gives every table (`Migration`'s column sets):

| Key | Columns | Behavior |
| --- | --- | --- |
| `BooleanTypecastBehavior::NAME` | (`boolean` rules) | Booleans typecast after find |
| `timestamp` | `created_at`, `updated_at` (`timestamptz`) | Set on insert and update |
| `blameable` | `created_by`, `updated_by` | The signed-in user's id (null in the console) |
| `AuditLogBehavior::NAME` | (any) | Every insert, update and delete is written to `audit_log` |

A model whose table lacks a behavior's columns, or that isn't audited, unsets it; one left by mistake fails on the first save or query, naming the column:

```php
public function behaviors(): array
{
    $behaviors = parent::behaviors();
    unset($behaviors['blameable'], $behaviors[AuditLogBehavior::NAME]);

    return $behaviors;
}
```

A `version` column starts at 0 (the model's `[['version'], 'default', 'value' => 0]` rule, which Gii writes, sets it for a create that sends none); with `optimisticLock()` returning `'version'`, an update with an old `version` throws `StaleObjectException`, and the API answers 409. Every core behavior has a `NAME` constant, its key in `behaviors()`. A new model doesn't load its columns' defaults: call `loadDefaultValues()`, or `refresh()` after saving, when you need them.

### Soft delete

`find()` returns every row and `delete()` removes it, as in Yii; the base classes know nothing of soft delete. A model that keeps its deleted rows attaches two behaviors ([ADR 018](../docs/adr/018-soft-delete-behaviors.md)): `User` (the blame columns and the audit log point at users, and `user_email_unique` frees a deleted user's email), `Category`, `Product` and `Customer` (products, movements and orders point at them).

```php
// The model: softDelete(), restore() and isDeleted, on `deleted_at` by default.
public function behaviors(): array
{
    return [...parent::behaviors(), SoftDeleteBehavior::NAME => SoftDeleteBehavior::class];
}

// Yii's DeleteAction calls delete(), and answers 500 when it returns false.
public function delete(): false|int
{
    return $this->softDelete() ? 1 : false;
}

// Its query class (`find()` returns it; a WorkspaceRecord builds it through inWorkspace()):
public function behaviors(): array
{
    return [SoftDeleteQueryBehavior::NAME => SoftDeleteQueryBehavior::class];
}

Product::find()->all();               // every row
Product::find()->notDeleted()->all(); // rows that aren't deleted
Product::find()->deleted()->all();    // only deleted rows
$query->joinWith(['product' => fn(ProductQuery $q) => $q->notDeleted()]);  // a join or relation, through its callback
```

- **`SoftDeleteBehavior`** sets `$softDeleteAttributeValues` (default `deleted_at` to the time; a closure is called with the record) or `$restoreAttributeValues` (default null), for the same attributes, through `save()` with `$touchAttributes` (`updated_at`, `updated_by`): the timestamp, blame and audit behaviors run (the audit log records an `updated`), the version goes up once, and a stale version throws `StaleObjectException`. `EVENT_BEFORE_SOFT_DELETE` and `EVENT_BEFORE_RESTORE` can cancel; the after events run in the same transaction. Both are idempotent: a record already in that state is left alone. `tests/Support/App/TestFlag.php` uses an `is_deleted` flag instead (a non-null kept value needs a default rule: a new record doesn't load the column's default).
- **`SoftDeleteQueryBehavior`**: a kept row holds every restore value, a deleted one doesn't. The columns are qualified with the query's alias, so call `alias()` before a scope. The query class declares the scopes with `@method $this notDeleted()` for PHPStan.
- **The API**: `ActiveController::findModel()` and its plain index start from `query()`, every row; `UsersController` overrides it so a deleted user is a 404. Categories, products and customers keep the `delete` action (a soft delete) and add `RestoreAction` (`POST .../{id}/restore`, behind `<resource>:restore`); their searches leave deleted rows out unless `deleted=true`.
- Yii's `refresh()`, `findOne()`, validators and relations see every row: a validator on such a table says which rows count itself (`User`'s email rule, `Product`'s category rule).

### Copying and ordering records

Two behaviors a model attaches itself, in `behaviors()`:

```php
public function behaviors(): array
{
    return [
        ...parent::behaviors(),
        // $step->moveFirst(), or a PATCH {"position": 1}: the other steps of the checklist shift.
        PositionBehavior::NAME => ['class' => PositionBehavior::class, 'groupAttributes' => ['checklist_id']],
        // $step->cloneActiveRecord(['name' => 'Copy']): the step and its notes, in one transaction.
        CloneableBehavior::NAME => ['class' => CloneableBehavior::class, 'relations' => ['notes']],
    ];
}
```

- **`PositionBehavior`** keeps `position` as 1..n within each group: a new row goes where it asks or last; a saved `position` moves it, shifting the rows in between; a delete closes the gap. It uses only Yii's insert, update and delete events: to take a row out of the order without deleting it, save it with `position` set to null, and give it a position again to put it back. `moveTo()`, `moveFirst()`, `moveLast()`, `movePrevious()` and `moveNext()` do the same from code (false when the row didn't move), and `currentPosition`, `countGroupRecords`, `isFirst`, `isLast`, `findPrevious()`, `findNext()`, `findFirst()` and `findLast()` read its neighbours. Its column is `$this->positionColumn()` in the migration, with `$this->addPositionConstraint('{{%step}}', ['checklist_id'])` (unique, checked at commit) to catch any duplicate. Each change takes an advisory lock on the group until the transaction ends, so the model's `transactions()` returns `[self::SCENARIO_DEFAULT => self::OP_ALL]` (a change outside a transaction throws). Rows it shifts don't get a new `version`.
- **`CloneableBehavior`** copies `$fields` (every column when null) but the primary key, and the records each relation in `$relations` returns, which must point at this record's key; related records with their own behavior bring theirs. It needs only Yii and looks at no other behavior: the timestamp and blame behaviors set their columns on the copy's insert anyway, the copy keeps the `version` and the `position` (a copy in the same group takes its source's place; pass `'position' => null` to put it last), and a relation that should leave records behind says so in its query (`notDeleted()` on a model that keeps deleted rows). An invalid copy is returned unsaved with its errors, a related copy's under its path (`steps.1.name`), and nothing is saved, so the caller throws `new ValidationException($copy->errors)` for a 422; it returns null when an `EVENT_BEFORE_CLONE` handler cancels. There is no clone endpoint: call `cloneActiveRecord()` from a service or an action of your own.

### Errors

Every error response is Yii's own shape, plus the field errors on a 422 ([ADR 011](../docs/adr/011-yii-error-format.md)):

```json
{"name": "Unprocessable entity", "message": "The data is invalid.", "code": 2, "status": 422,
 "errors": {"name": ["Name cannot be blank."]}}
```

`code` is 0 unless it's an `ErrorCode`. Throw an exception; don't build the response. Messages a client sees go through `Yii::t()` and follow `Accept-Language` (`en-US`, `pt-BR`). An unexpected error is a 500 with Yii's generic message; its own message is in the error log, under the request id the `X-Request-ID` header carries.

### Auth

Requests carry an access token, `Authorization: Bearer <jwt>`: HS256 with `JWT_SECRET`, valid 24 hours (`ACCESS_TOKEN_TTL`), claim `sub` (the user id). It is the only token, and nothing about it is stored ([ADR 013](../docs/adr/013-one-jwt-in-local-storage.md)): it can't be revoked, but the user is looked up on every request, so a disabled or deleted user is refused on their next one.

| Endpoint (POST, under `/api/v1/auth`) | What it does |
| --- | --- |
| `register` → 202 | Creates an inactive user and emails a confirmation link (`APP_URL/auth/confirm-email#token=…`; the token is in the fragment, which no server logs) |
| `confirm-email` → 204, `resend-confirmation` → 202 | Activates the user; sends the link again (always 202) |
| `login` → 200 | `{access_token, token_type, expires_in}` |
| `refresh` → 200 | Signed in: a new access token for a still-valid one |
| `forgot-password` → 202, `reset-password` → 204 | Emails a one-hour reset link (always 202); sets the password |
| `change-password` → 204 | Signed in: checks `current_password`, sets the password; the token keeps working |

There is no logout endpoint: a client signs out by forgetting its token.

Users have one or more roles (`app\domain\users\enums\Role`: `admin`, `user`), each a set of permissions (`Permission`: `users:read`, `users:write`); a user has the permissions of all their roles. `GET /api/v1/users/me` returns the profile with `roles` and `permissions`; `PATCH /api/v1/users/me` changes the name. `/api/v1/users` is the admin (users:read, users:write): list with `q`, `status`, `role` (users who have it), `?expand=roles,permissions`; create and update take `name`, `email`, `password`, `status`, `roles` (the whole list).

### API description

There is no OpenAPI description for now ([ADR 010](../docs/adr/010-snake-case-json-and-hand-written-types.md)): an endpoint is its route, its action and its models, and the frontend's types mirror `fields()` and the request models by hand. A generator that reads the PHP types and docblocks is an open item in [`TODO.md`](../TODO.md).

### Logs

The API logs to files in `runtime/logs/`, one a day per kind: `error/`, `warning/` (both with the query string, and neither with client errors: a 4xx or a stale version's 409), `request/` (one line per request, failed ones included), and `debug/` (warnings logged under the `debug` category), as `<yyyymmdd>_app.log`. In production they are on the `logs` volume (`deploy/compose.prod.yaml`), so they survive a deploy ([ADR 015](../docs/adr/015-log-files.md)). Apart from that query string, no log target records request variables: bodies hold passwords and tokens, and `$_SERVER` and `$_ENV` the secrets.

## The domain (`domain`)

What makes Stockroom Stockroom, one folder per feature, split by kind, the namespace following the folder (`app\domain\orders\models\Order`): `models/`, `queries/`, `services/` (each behind an interface next to it, bound in `config/common.php`: [ADR 006](../docs/adr/006-services-behind-interfaces.md)), `enums/`, `exceptions/` and `components/`, only those a feature needs ([ADR 005](../docs/adr/005-backend-layout.md)). It builds on `core/`, and never uses `modules/` ([ADR 005](../docs/adr/005-backend-layout.md)). Nothing in it reaches for `request`, `response` or the signed-in `user`.

| Folder | What it holds |
| --- | --- |
| `catalog/` | `models/`: `Category`, `Product`; `queries/`: `CategoryQuery`, `ProductQuery` |
| `inventory/` | `models/`: `StockMovement` (the ledger), `StockBalance`, `StockReservation`; `enums/`: `StockMovementType`; `services/`: `StockService` (the only writer of stock: receipts, adjustments, and orders' reservations, shipments and releases: [ADR 019](../docs/adr/019-physical-and-reserved-stock.md)) |
| `orders/` | `models/`: `Customer`, `Order`, `OrderLine`; `queries/`: `CustomerQuery`; `enums/`: `OrderStatus`; `services/`: `OrderService` (the transitions that move stock: [ADR 020](../docs/adr/020-orders.md)) |
| `users/` | `models/`: `User` (mirrors its table: `password_hash` and no password, read-only `roles` and `permissions` from the RBAC assignments); `queries/`: `UserActiveQuery` (`byEmail()`, `active()`); `enums/`: `Role`, `Permission`, `UserStatus`; `services/`: `UserService` (registration, sign-in, password reset, the access token, creating and updating users with their password and roles); `exceptions/`: `EmailNotConfirmedException` |
| `workspaces/` | `models/`: `Workspace`, `WorkspaceRecord` (the base class of every domain model: limits queries to the current workspace); `components/`: `CurrentWorkspace` (the `workspace` component); `services/`: `GuestService`, `DemoData` ([ADR 017](../docs/adr/017-workspaces-for-guests.md)) |

## Configuration

Settings come from environment variables, read with `env('NAME')` from `GlobalFunctions.php`. Every one is required: `env()` throws when a variable isn't set, and the code writes no defaults (`env('APP_NAME')`, `(int) env('ACCESS_TOKEN_TTL')`). `compose.yaml` and `deploy/compose.prod.yaml` pass them all; the database is one `DB_DSN` (`DB_TEST_DSN` for the tests). To run PHP outside Compose, copy `.env.example` to `.env`: the entry points (`web/index.php`, `yii`, `tests/_bootstrap.php`) load it, and a variable that is already set always wins over it. The images never contain it, and there are no `*-local.php` files ([ADR 003](../docs/adr/003-configuration-from-environment-variables.md)).

`YII_ENV` (`dev`, `test`, `prod`) and `YII_DEBUG` come from the environment too, defined by the entry points. In `dev`, the debug panel (`/debug`) and Gii (`/gii`) are on, open to any address (the development ports bind to 127.0.0.1).

## Tests

`composer test` applies the migrations to the test database (`DB_TEST_DSN`, `<DB_NAME>_test`) with `tests/bin/yii`, which also applies `tests/Support/Migrations`, syncs the RBAC tables, and runs PHPUnit ([ADR 008](../docs/adr/008-phpunit.md)). `tests/_bootstrap.php`, which both load, sets `DB_DSN` to `DB_TEST_DSN`, so the app always reads `DB_DSN` and the tests can't reach the development database. Each test builds the app from `tests/_config/test.php` and runs inside a transaction that is rolled back (`tests/Support/TestCase`).

- `Unit`: classes on their own, with the database (`tests/Unit/*Test.php`, extending `TestCase`).
- `Functional`: HTTP requests through the whole app, in-process (`tests/Functional/*Test.php`, extending `ApiTestCase`). `$this->signInAs(Role::Admin)` or `$this->signInWith('x:read')` signs in as a new user; `$this->get()`, `post()`, `patch()`, `put()` and `delete()` return a `TestResponse` (`assertStatus()`, `assertJsonContains()`, `json()`, `header()`); `sentEmails()` lists what the app sent. An HTTP exception becomes its response; any other exception reaches the test.

The test app (`tests/_config/test.php`) is `config/test.php` plus the test-only endpoints from `tests/Support/App` and `TestMailer`.

## Static analysis

PHPStan runs at level 8 (`phpstan.neon`). Code reads components as `Yii::$app->db`: `phpstan-bootstrap.php` types `Yii::$app` as `stubs/Application.php`, the web application with the components `config/` adds (`jwt`, `requestId`...). Add a `@property-read` line there for a new component.

## IDE (PhpStorm)

The checks are `composer check` and `composer test`; set the IDE up so it agrees with them (`.idea/` isn't in the repository):

- **Yii::$app's type:** PhpStorm sees two `Yii` classes, the framework's and the one `phpstan-bootstrap.php` declares for PHPStan. Mark `vendor/yiisoft/yii2/Yii.php` as plain text (right-click → Override File Type → Plain text), so it uses the typed one. No IDE helper package is needed.
- **Code style:** use PHP CS Fixer as the formatter (Settings → PHP → Quality Tools → PHP CS Fixer, with `backend/.php-cs-fixer.dist.php` and the `api` container's interpreter), or the PER Coding Style preset. The default formatter writes `(string)$x` and other things the fixer undoes.
- **PHPStan:** point its inspection at `backend/phpstan.neon`, through the same interpreter, so it matches CI.
- **Inspections that fight the tools:** turn off "Missing @return tag" (Rector and the fixer remove tags that repeat the type) and the missing-`@throws` ones (or set their call-tree depth to 0): nothing removes the tags they add. A getter quick-fix to a magic property is only safe for a public getter on an object that can't be null.
