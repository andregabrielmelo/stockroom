# 009. Versioned URLs: the endpoints under `/api/v1`

Status: Accepted (2026-12-29)

## Context

While the only client is the Angular app, deployed together with the API, a version in the URL promises nothing to anyone. Without one, though, the cost lands on the day a second client arrives (a mobile app, an integration): every existing URL then has to move. Adding a prefix now costs one path segment, and the code already sits in a `v1` module.

## Decision

- The endpoints are under `/api/v1/` (`/api/v1/auth/login`, `/api/v1/orders/{id}/confirm`). `config/routes.php` lists every route explicitly, and URLs that match no rule are 404s.
- The health check stays at `/api/health-check`: it is a probe for the infrastructure, not part of the API.
- `modules/v1/` serves `/api/v1/`. An incompatible change gets a `v2` module and `api/v2/` rules beside the `v1` ones. Compatible changes (a new field, endpoint or optional parameter) stay in `v1`.

## Consequences

- The frontend's `API_BASE` is `api/v1`. Yii builds URLs from the rules (`Url::toRoute()`, the `Location` header, pagination links), so code never writes the prefix.
- The rules stay in the one `config/routes.php`. In Yii the first matching rule wins, and one file keeps that order visible. When a `v2` arrives, each version module registers its own rules at bootstrap (`BootstrapInterface`, `UrlManager::addRules()`). Rules aren't split per feature.
- nginx rate-limits `/api/v1/auth/` by path. A new version's auth routes need their own `location` block, and the smoke test checks the limit.
