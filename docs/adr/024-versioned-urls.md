# 024. Versioned URLs: the endpoints under `/api/v1`

Status: Accepted (2026-12-29). Supersedes [008](008-unversioned-urls-and-the-v1-module.md).

## Context

[008](008-unversioned-urls-and-the-v1-module.md) left the version out of the URLs: the only client was the Angular app, deployed with the API, so a version promised compatibility to nobody, and a `v2` prefix could wait for the first incompatible change. That reasoning holds for the frontend, but it puts the cost on the day a second client arrives (a mobile app, an integration, a script someone keeps), which can't change in the same deploy: then every existing URL has to move, or stay as an unmarked first version next to the marked ones. A prefix now costs one path segment, and the code already sits in a `v1` module.

## Decision

- The endpoints are under `/api/v1/`: `/api/v1/users`, `/api/v1/auth/login`, `/api/v1/orders/{id}/confirm`. `config/routes.php` still lists every route explicitly; `UrlRule`s take `'prefix' => 'api/v1'`.
- The health check stays at `/api/health-check`. It's a probe for Compose, the deploy and the smoke test, not part of the API's contract, and doesn't change with it.
- The module and the prefix agree: `modules/v1/` serves `/api/v1/`. An endpoint that needs an incompatible change gets a `v2` module and `api/v2/` rules next to the `v1` ones, and the `v1` route stays until its clients are gone.
- Compatible changes (a new field, a new endpoint, a new optional parameter) stay in `v1`.
- Test-only endpoints (`tests/Support/App`, `tests/_config/test.php`) stay under `/api/`: they exercise the `core` layer, not the API's contract.

## Consequences

- The version is in each URL a client writes: the frontend's `API_BASE` is `api/v1`, and every path in the tests, the smoke test and the docs carries it.
- nginx rate-limits the public auth endpoints by path (`location ^~ /api/v1/auth/` in `frontend/docker/nginx/default.conf.template`). A new version's auth routes need their own location, or they lose the limit without an error; the smoke test checks that `/api/v1/auth/` answers 429 under load.
- Yii builds URLs from the rules (`Url::toRoute()`, the `Location` of a 201, pagination links), so code doesn't write the prefix.
- A version is a promise: once a client outside this repository uses `v1`, an incompatible change can't be made in place.
