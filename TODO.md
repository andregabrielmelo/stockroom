# To do

Open items to analyze and decide on later. When one is done, remove it here and record the decision (an ADR, if it's a significant one).

## Refresh tokens and revocable sessions

Sign-in is one 24-hour JWT for now, kept in the browser's `localStorage`, with nothing stored on the server ([ADR 011](docs/adr/011-one-jwt-in-local-storage.md)). That removed the refresh cookie, the `user_session` table, `token_version`, the logout endpoint, the `"client": "cli"` mode and `./yii token/prune`. It costs three things:

- any script on the page (an XSS) can read the token and use it for up to a day;
- a token can't be revoked: signing out, or changing or resetting the password, doesn't end other devices' tokens (disabling or deleting the user does, since every request looks the user up);
- tokens are long-lived, where 15 minutes used to be enough.

The design to bring back when a project needs it (it was built and tested once, on this branch's history):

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
- **The open question.** The cookie endpoints (`refresh`, `logout`) used to require a JSON body (a 415 otherwise). That forced a CORS preflight, which the API refuses (no CORS, [ADR 007](docs/adr/007-one-origin-no-cors.md)), so a forged form POST never reached them. `SameSite=Strict` already stops cross-site requests. The check only adds protection against same-site, cross-origin pages (a sibling subdomain) and clients that ignore `SameSite`. When bringing the cookie back, decide whether to rely on `SameSite=Strict` alone, bring the JSON check back, or check `Origin`/`Sec-Fetch-Site`.

To decide: when a project needs logout that ends a session, sign-out everywhere, or a token out of reach of page scripts. Bringing it back reverses ADR 011 (a new ADR), with a migration for `user_session` and `token_version`.

## An OpenAPI description generated from the code

The swagger-php attributes, `./yii openapi/export`, `openapi/openapi.json`, the reference at `/api/docs` and the frontend's generated types (`api-types.ts`, `ApiSchema<'...'>`) were removed ([ADR 009](docs/adr/009-snake-case-json-and-hand-written-types.md)). The attributes repeated what the code already says, at greater length than the actions, and no Yii 2 tool infers a description from the code: Yii's OpenAPI packages are swagger-php underneath, and yii2-apidoc documents PHP classes, not HTTP endpoints. For now the frontend's types are written by hand.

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
