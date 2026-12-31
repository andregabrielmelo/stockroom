# To do

Open items to analyze and decide on later. When one is done, remove it here and record the decision (an ADR, if it's a significant one).

## Refresh tokens and revocable sessions

Sign-in is one 24-hour JWT for now, kept in the browser's `localStorage`, with nothing stored on the server ([ADR 013](docs/adr/013-one-jwt-in-local-storage.md)). That removed the refresh cookie, the `user_session` table, `token_version`, the logout endpoint, the `"client": "cli"` mode and `./yii token/prune`. It costs three things:

- any script on the page (an XSS) can read the token and use it for up to a day;
- a token can't be revoked: signing out, or changing or resetting the password, doesn't end other devices' tokens (disabling or deleting the user does, since every request looks the user up);
- tokens are long-lived, where 15 minutes used to be enough.

The design to bring back when a project needs it (it was built and tested once, in commit 30842f3):

- **Two tokens.** A 15-minute JWT kept only in `AuthService`'s memory. A refresh token, a random `OpaqueToken`, in an HttpOnly, `Secure`, `SameSite=Strict` cookie on `/api/auth` (`AUTH_COOKIE_SECURE` off for plain-HTTP development). Clients that aren't browsers send `"client": "cli"` and get it in the body.
- **A `user_session` row per sign-in**, with:
  - `user_id`;
  - `token_hash` (SHA-256 of the current refresh token, unique) and `previous_token_hash`;
  - `rotated_at`;
  - a sliding `expires_at` (`REFRESH_TOKEN_TTL`, 14 days) and `max_expires_at` (`REFRESH_TOKEN_MAX_TTL`, 30 days);
  - `revoked_at`, `user_agent`, `ip`.
- **Rotation in place.** Each refresh replaces `token_hash` with one conditional `UPDATE ... WHERE id = ? AND token_hash = ? AND revoked_at IS NULL`, so of two concurrent refreshes only one rotates. The other, and the previous token within 30 seconds (two tabs), get an access token and no new cookie. The previous token after that means it was copied, and the session is revoked.
- **Revocation.** `logout` revokes the session. `token_version` on the user, carried in the JWT as `tv`, is bumped on a password change, a disabled status or a deletion, which fails every access token and revokes every session (`UserService::endAllSessions()`).
- **Cleanup.** `./yii token/prune`, run daily, deletes expired and revoked sessions.
- **Frontend.**
  - At startup the app refreshes once to restore the session.
  - The interceptor refreshes in the token's last minute, and on a 401 refreshes once and retries.
  - A Web Lock serializes refreshes across tabs, and a `BroadcastChannel` signs them in and out together.
- **The open question.** The cookie endpoints (`refresh`, `logout`) used to require a JSON body (a 415 otherwise). That forced a CORS preflight, which the API refuses (no CORS, [ADR 004](docs/adr/004-one-origin-no-cors.md)), so a forged form POST never reached them. `SameSite=Strict` already stops cross-site requests. The check only adds protection against same-site, cross-origin pages (a sibling subdomain) and clients that ignore `SameSite`. When bringing the cookie back, decide whether to rely on `SameSite=Strict` alone, bring the JSON check back, or check `Origin`/`Sec-Fetch-Site`.

To decide: when a project needs logout that ends a session, sign-out everywhere, or a token out of reach of page scripts. Bringing it back reverses ADR 013 (a new ADR), with a migration for `user_session` and `token_version`.

## An OpenAPI description generated from the code

The swagger-php attributes, `./yii openapi/export`, `openapi/openapi.json`, the reference at `/api/docs` and the frontend's generated types (`api-types.ts`, `ApiSchema<'...'>`) were removed ([ADR 010](docs/adr/010-snake-case-json-and-hand-written-types.md)). The attributes repeated what the code already says, at greater length than the actions, and no Yii 2 tool infers a description from the code: Yii's OpenAPI packages are swagger-php underneath, and yii2-apidoc documents PHP classes, not HTTP endpoints. For now the frontend's types are written by hand.

The idea: a console command (`./yii openapi/export`, say) that builds the description from what the code already holds, so an endpoint needs at most a docblock:

- **Paths and methods** from `config/routes.php`: the explicit rules, and each `yii\rest\UrlRule`'s REST verbs for an `ActiveController`.
- **Response shapes** from the model: column types from the table schema (`getTableSchema()`, nullability included), the names in `fields()` and `extraFields()` (`?expand=`), and enums from the `@property` tags or the native enum a column casts to. A field `fields()` builds with a closure needs its type from the closure's return type or a docblock.
- **Request shapes** from the model's rules for the action's scenario (`required`, `string` with `max`, `email`, `in`/enum, `boolean`, `integer`), or from a request model's typed public properties.
- **Error responses** from what the code says: 401 unless the action is in `$noAuthActions`, 403 when a permission applies (`$resource`, `AccessControl`), 404 for an action that loads a record, 409 when the model's `optimisticLock()` returns a column, 422 when the action validates input, and anything in `@throws` (mapped through the exception's status, an `ErrorCode` for its code).
- **Summaries and descriptions** from the action's docblock, written for API readers.
- **Lists** in the API's page shape (`items`, `_links`, `_meta`), with `page`, `limit`, `sort`, `fields`, `q` and the search model's filters as query parameters.

To decide: whether it's worth it against hand-written types (how many endpoints the projects built on the template have), how much it reads by reflection at run time against static analysis (PHPStan's or nikic/php-parser's, which can see closures' return types), and whether to bring back the committed `openapi.json` with a drift check, the generated frontend types and `/api/docs`.

## Efficient lists: narrowed selects and eager loading from `fields` and `expand`

In Yii 2's REST API, `fields` and `expand` only decide what the serializer puts in the JSON; they are not database instructions. Left alone, a list runs `SELECT *` (`?fields=id,name` still reads every column and drops the rest in PHP, which matters for wide text or jsonb rows), and loads each expanded relation lazily, one query per row: `?expand=category` on a page of 100 products costs 1 + 100 queries, where `with()` makes it 2 (one per relation path, not per row).

The template's `core/base/SearchModel` used to do both automatically for every list. It selected the requested `fields` that were columns, plus the primary key. It eager-loaded the root of each `expand` name that was a relation. It checked both lists against `fields()` and `extraFields()` (a 422 on an unknown name, since the names reached SQL). And it searched `q` with `ilike` over `searchColumns()`. That was removed, and the class reduced to `q` and loading and validation, because serializer fields aren't columns, and guessing one from the other got Stockroom's own lists wrong:

- **Fields computed from other columns.** `Product.low_stock` is computed from `min_stock` and `balance`: `?fields=id,low_stock` selected only `id`, so `min_stock` was null and `low_stock` was wrong.
- **Belongs-to relations.** `?fields=id&expand=category` didn't select `category_id`, so the eager load found no category: `category: null`. The same went for `Order.customer`, `OrderLine.product` and `StockMovement.product`. A narrowed select needs the link columns on both sides.
- **Nested paths.** Only the root was eager-loaded: `expand=lines.product` loaded `lines`, then each product lazily. `StockMovementSearch` patched it by hand (`with('product.balance')`).
- **Extras that aren't relations.** `User`'s `roles` and `permissions` are getters that ask the auth manager once per user. No `with()` helps.
- **The serializer's syntax.** `fields=id,tags.label&expand=tags` is valid for Yii (each tag shows only `label`), and the validator rejected it.

Now each search model in `modules/v1/<feature>/searches/` extends the thin `SearchModel` (`q`, loading and validation) and builds its own query in `query()`: its filters, and the `with()` its list needs, always (one extra query per page when a client doesn't expand). Lists read every column. Unknown `fields`/`expand` names are ignored, as Yii does.

The design to bring back when a list needs it:

- **Layers.** The search model parses and validates the query string (`q`, `fields`, `expand`, filters). `ActiveQuery` builds the SQL with scopes. `ActiveRecord` describes attributes, relations, `fields()`/`extraFields()` and computed values. The serializer builds the JSON. The query layer optimizes for what the serializer will need, without becoming the serializer.
- **Scopes on the base `ActiveQuery`**, qualified with the query's real alias, as `notDeleted()` is. Keep it small; domain scopes go in per-model query classes (`ProductQuery`), Yii's own pattern.
  - `selectFields($fields, $expand)`: always the primary key; the requested columns; the local link columns of each expanded relation; and the columns each computed field declares.
  - `withExpand($expand)`: `with()` keeping nested paths (`lines.product`), checked segment by segment (an unknown path is a 422, not a 500). It could take a select per relation (`'category' => fn($q) => $q->select(['id', 'name'])`), which must keep the related side's link columns.
  - `searchIn($term, $columns)`: no condition without a term or columns. `ilike` is PostgreSQL's; say so.
- **Fields that aren't columns.** Plain attributes can be found automatically (`getTableSchema()`). A field computed from other columns or relations (`low_stock`, `on_hand`) needs a small declared map of what it reads. Build that only when a list needs narrowed selects. `fields=*` is explicit: no narrowing (Yii's `extractRootFields()` turns it into nothing, which would select only the key).
- **Extras that aren't relations.** Getters and aggregates (`User::roles`, a stock total) need a per-list load: a correlated subquery in `addSelect()`, or one grouped query over the page's keys. A `limit()` inside an eager-loaded has-many limits the whole related query, not each parent's rows: a per-parent limit needs a window function.
- **Pages.** `ActiveController` pages 20 rows by default, 100 at most. A sort on a column that isn't unique (`defaultOrder` by `name` for products, categories and customers) needs `id` as a tie-breaker, or rows can move between pages. Exports and jobs use `batch()`/`each()` with `with()`, never `all()`. Use keyset pagination if offset pages drift on large, busy lists.
- **Eager loading on every request.** Each search's `with()` runs whether or not the client expands that relation: products always load `category`, stock movements `product.balance`, orders `customer`. The frontend chooses a list's columns (`fields`, `expand`), so the backend can't know in advance what a page needs; that is what the base class tried to solve. The idea for when it matters: an `ActiveQuery` scope `withExpand($expand, $map)`, each search declaring a map from expand names to `with()` paths (`'category' => 'category'`, `'lines.product' => 'lines.product.balance'`), so only what the request names is loaded and nothing is guessed from `extraFields()`. Product's `balance` stays always loaded: its default fields are computed from it.
- **Tests first.** Before building it, add a functional test that lists a full page of products, each with a category and stock movements, and asserts both the response and the query count. Then a change to `fields()` or `extraFields()` can't bring back N+1 unnoticed. Test the link columns for belongs-to and has-many relations, composite keys, `via()` and `viaTable()`.
- **Model metadata.** The names in `fields()`/`extraFields()` (a static `fieldNames()`/`extraFieldNames()` on `ActiveRecord`, from a fresh instance) only make sense as long as those methods are the API's contract. That couples the table to the API, and assumes a new instance's `fields()` don't depend on its state.
- **References.** In the Yii 2 guide, [Active Record: lazy and eager loading](https://www.yiiframework.com/doc/guide/2.0/en/db-active-record#lazy-eager-loading) (with `select()`, `with()` needs the link columns) and [REST resources](https://www.yiiframework.com/doc/guide/2.0/en/rest-resources) (`fields()`, `extraFields()`).

To decide: when a list's rows are wide, or its pages slow, enough to narrow the select; whether endpoints need their own expand policies; and whether unknown `fields`/`expand` names should be a 422 again.

## Repeated methods in the models: `delete()`, `optimisticLock()`, `find()`

Several models repeat the same few lines:

- `delete()` as `return $this->softDelete() ? 1 : false;` in `User`, `Category`, `Product` and `Customer` ([ADR 018](docs/adr/018-soft-delete-behaviors.md)).
- `optimisticLock()` returning `'version'` in `Category`, `Product`, `Customer` and `Order`, and in the test models `TestItem` and `TestFlag`. Gii's template writes it too.
- `find()` building its query class with `Yii::createObject(XQuery::class, [self::class])`, which then needs a `/** @var XQuery<X> */` cast and `@throws InvalidConfigException`.

A behavior can't remove the first two. A behavior's methods are reached through `Component::__call()`, which PHP calls only for a method the class doesn't have, and `BaseActiveRecord` defines both `delete()` and `optimisticLock()`. Events don't help either: Yii calls `optimisticLock()` directly, with no event, and cancelling `EVENT_BEFORE_DELETE` makes `delete()` return false, which Yii's `DeleteAction` answers with a 500 (rejected in ADR 018). A shared base class doesn't work either: `User` isn't a `WorkspaceRecord`, and the combinations multiply.

The design, when it's worth doing:

- **Traits in `core/db/`.** `SoftDeletes` holds `delete()`, for a model that also attaches `SoftDeleteBehavior`. `OptimisticLocking` holds `optimisticLock()`, for the `version` column from `Migration::versionColumns()`; the model still writes the default-0 rule. Both get `@phpstan-require-extends ActiveRecord`, and the models keep `@mixin SoftDeleteBehavior` so PHPStan resolves `softDelete()` in the trait. Gii's template writes `use OptimisticLocking;`.
- **`find()` with `new`.** `return self::inWorkspace(new CategoryQuery(self::class));`, the form `WorkspaceRecord`'s doc already shows and Yii's Gii writes. The query classes' `@template T of X = X` default should let PHPStan type it without the cast or the `@throws`. Check that with `composer check`; the `@return` line may go too. `User::find()` keeps its cast: `User` isn't final and returns `UserActiveQuery<static>`. The method itself stays in each model: it is how PHPStan knows `Category::find()` returns a `CategoryQuery`.
- **Docs and tests.** A new ADR that partly supersedes 027's "each overrides `delete()`". Update `AGENTS.md` §3, `.github/instructions/backend.instructions.md`, `docs/adding-a-feature.md`, `backend/README.md`, and the doc comments of `SoftDeleteBehavior` and `ActiveRecord`. Add a unit test that `delete()` on `TestFlag`, through the trait, keeps the row and marks it deleted.

To decide: whether saving about 5 lines per model is worth a second place to look. Do it when a fifth model needs soft delete, or when `delete()` grows (a hard delete, a different return).

## Request bodies that aren't JSON objects

Controllers pass `Yii::$app->request->bodyParams` straight to `Controller::validate(Model $model, array $data)` (`core/rest/Controller.php`). For an `application/json` body, `yii\web\JsonParser::parse()` returns what `Json::decode()` gives, and that isn't always an array: a body of `42`, `"x"` or `true` comes back as an int, a string or a bool. Under `strict_types`, passing it to `validate()` is a `TypeError`, so the client gets a 500 where invalid input should be a 422 (or a 400). Every action that validates a body is affected: auth, users, me, orders, stock movements. PHPStan doesn't see it: `bodyParams` is `@property mixed`, and level 8 lets `mixed` through where an `array` is expected (level 9 would report it).

The options:

- **One method on `core/rest/Controller`** that reads the body and rejects anything that isn't an array, used by every action instead of `bodyParams`.
- **`validate()` takes `mixed`** and checks it, so callers stay as they are.
- **A JSON parser that refuses anything but an object or a list**, configured in `config/web.php` in place of `JsonParser`, so `bodyParams` is always an array.

Whichever it is, add a functional test that sends `42` as JSON to an endpoint that validates its body and expects the chosen status.

To decide: 400 (`BadRequestHttpException`, the body isn't the shape the API takes) or 422 (a validation error with no field), and which layer checks it.

## A reusable pessimistic lock: `SELECT ... FOR UPDATE` from a query

`StockService::lockBalances()` locks stock balances by building its query's SQL, appending `FOR UPDATE` and running it with `findBySql()`, since Yii 2's `Query` has no locking clause ([ADR 019](docs/adr/019-physical-and-reserved-stock.md)). It is the only row lock today: `OrderService` locks through it, and `ConcurrentConfirmTest` checks that two confirms wait for each other. A second table that needs row locks would copy those lines.

The design, when it's worth doing:

- **`core/behaviors/LockQueryBehavior`**, attached to a query class as `SoftDeleteQueryBehavior` is, with `lockAll()` and `lockOne()`: build the query, append `FOR UPDATE`, run it. They run the query instead of returning it, because once `ActiveQuery::$sql` is set, `createCommand()` uses it as is: a condition added after it would be ignored without an error. Both throw a `LogicException` outside a transaction, where the lock would end with the statement.
- **Lock order.** PostgreSQL takes the locks in `ORDER BY` order. The caller orders by key, so two transactions that lock overlapping rows wait for each other instead of deadlocking. The behavior's doc comment says so.
- **Stock uses it.** A `StockBalanceQuery` attaches the behavior, and `lockBalances()` becomes `StockBalance::find()->andWhere(...)->orderBy(...)->lockAll()`, keeping its check for a product without a balance.
- **A query behavior, not a model one.** Yii's `OptimisticLockBehavior` works on one record. A model `lock()` that re-reads one row `FOR UPDATE` would cost stock one query per product, with the order left to the caller. Add it when a single-record lock has a caller.
- **What it doesn't replace.** An `Idempotency-Key` (see "Idempotent receipts and adjustments" below): a lock puts concurrent changes in order, but can't tell a retry from a new request.
- **Docs and tests.** A unit test on a test model in `tests/Support/App`: `lockAll()` returns the rows in order, the SQL ends with `FOR UPDATE`, and it throws outside a transaction. `ConcurrentConfirmTest` must still pass. Update `backend/README.md`'s `behaviors/` row and ADR 019's `StockService` line.

To decide: do it when a second table needs row locks (an order's transitions, say) or when `lockBalances()` changes. `NOWAIT` and `SKIP LOCKED` only when a caller needs them.

## Idempotent receipts and adjustments

`POST /api/v1/stock-movements/receipts` and `.../adjustments` each record a movement and change the balance. When a client sends one, the server commits it and the response is lost (a timeout, a dropped connection), the client can't tell whether it worked, and a retry records the change twice. The `Idempotency-Key` that prevented this was removed to keep the ledger simple for now.

The design to bring back when a client needs it (it was built and tested once, in commit 30842f3):

- **The header.** Optional `Idempotency-Key`, 1 to 64 visible ASCII characters (`[\x21-\x7e]`, so the byte length the check counts is the character length the column counts). The controller reads and checks it, a 422 on `idempotency_key` otherwise, and passes the string to `StockService`: domain code never touches `request`.
- **The column.** `stock_movement.idempotency_key` (`string(64)`, null without a key) with a partial unique index on `(workspace_id, idempotency_key) WHERE idempotency_key IS NOT NULL`, and a migration to add both.
- **A replay.** Before recording, the service looks the key up. A movement with the same type, product and delta is the first request's: answer 200 with it, no `Location` (nothing was created), and change nothing. The same key with a different request is a client bug: a 422 on `idempotency_key`.
- **A race.** Two requests with one key both miss the lookup and both insert; the unique index fails the second. It catches `IntegrityException`, looks the key up again, and answers with the winner's movement.
- **The status.** Only the service knows whether it saved or found the movement, and it can't set the status itself, so it returns a value object (`RecordedMovement`: `movement`, `replayed`) and the controller picks 201 with `Location` or 200.
- **Frontend.** `StockMovementDialog` makes one key (`crypto.randomUUID()`) each time it opens and sends it on every submit until it closes, so resubmitting after a failed response is a replay. Spec: the request carries a UUID, and a retry after a 502 sends the same one.
- **Tests.** A retry with the same key changes the stock once (201 then 200, one movement); a key reused for a different quantity is a 422; a 65-character key is a 422.

To decide: when a client retries on its own (offline use, a barcode scanner, another system calling the API), and whether to keep it on these two endpoints or make it a `core/` behavior any POST can use.
