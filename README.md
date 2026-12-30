# Stockroom

A small inventory and orders app: products and categories, a stock ledger that keeps physical and reserved quantities apart, customers, and orders that move from draft to confirmed (stock reserved), shipped (stock leaves the warehouse) or cancelled (the reservation is released). Built with **Yii2** (PHP 8.5) on **PostgreSQL** and **Angular**, run and shipped with **Docker Compose**.

It starts from my open-source [Yii2 + Angular Docker template](https://github.com/andregabrielmelo/yii2-angular-docker-template), which provides sign-in, users, roles and permissions, the REST core, the Angular shell, CI and the production images. Stockroom's own work is the domain: stock consistency under concurrent orders, order state transitions, and guest workspaces.

What changed in each release is in [CHANGELOG.md](CHANGELOG.md).

## Roles

| | Admin | Manager | Clerk |
| --- | :-: | :-: | :-: |
| Users | ✓ | | |
| Categories, products, customers | ✓ | ✓ | read |
| Stock (receive, adjust) | ✓ | ✓ | ✓ |
| Orders | ✓ | ✓ | ✓ |
| Dashboard | ✓ | ✓ | ✓ |

A new account is a plain user until an admin gives it a role. On a fresh database, make yourself the first admin once you've signed up and confirmed your address:

```bash
docker compose exec api ./yii user/assign-role you@example.com admin
```

## Trying it

**Try it as a guest** on the sign-in page needs no account: it makes a workspace of your own, filled with fictional sample data (25 products in 5 categories, customers, and orders in every status), and signs you in there as a Manager. Nobody else sees it, and it's deleted after 24 hours ([ADR 021](docs/adr/021-workspaces-for-guests.md)). One address gets 5 guests an hour, and at most 100 are alive at once.

The same sample data can fill the shared workspace, while it has no products:

```bash
docker compose exec api ./yii demo/seed       # the shared workspace (demo/seed 7: workspace 7)
docker compose exec api ./yii demo/prune      # delete expired guests (signing in as a guest also does)
```

## What runs

| Service | What it is | Address |
| --- | --- | --- |
| `frontend` | The Angular dev server; passes `/api` to nginx | <http://localhost:4200>. Register an account; the database starts empty |
| `nginx` + `api` | The Yii2 API (PHP 8.5, FPM) behind nginx | <http://localhost:8080/api/health-check>; debug panel at <http://localhost:8080/debug> |
| `db` | PostgreSQL 18, with `app` and `app_test` databases | `localhost:5432` (user and password `app`) |
| `mailpit` | Catches outgoing email | SMTP `localhost:1025`, inbox at <http://localhost:8025> |

## Getting started

You need Docker with Compose v2.

```bash
cp .env.example .env   # optional: every value has a default
docker compose up -d
docker compose ps      # db should be "healthy"
curl http://localhost:8080/api/health-check   # {"status":"ok","checks":{"db":"ok"}}
```

The first start takes a little longer: the API container installs its Composer packages into `backend/vendor/`, and applies the migrations; the frontend container installs its npm packages (into a volume) and compiles the app. Then open <http://localhost:4200>. Emails (confirm your address, reset your password) arrive in Mailpit, with links back to the app.

```bash
curl -s -H 'Content-Type: application/json' -d '{"email":"you@example.com","password":"your-password"}' \
  http://localhost:8080/api/v1/auth/login          # {"access_token": "...", "token_type": "Bearer", "expires_in": 900}
curl -s -H "Authorization: Bearer <access_token>" http://localhost:8080/api/v1/users/me
```
[USAGE.md](USAGE.md) has every command; [backend/README.md](backend/README.md) and [frontend/README.md](frontend/README.md) describe each side.

If another project already uses port 4200, 8080, 5432, 1025 or 8025, set `FRONTEND_HOST_PORT`, `API_HOST_PORT`, `DB_HOST_PORT`, `MAILPIT_SMTP_PORT` or `MAILPIT_UI_PORT` in `.env`.

The database is created on the first start, from `docker/postgres/initdb/`. To start over with an empty one:

```bash
docker compose down --volumes
```

## Production

`deploy/compose.prod.yaml` runs the built app: nginx serving the Angular build and passing `/api` to PHP-FPM, a migration job, and PostgreSQL, configured from an env file (`deploy/env.template`). [deploy/README.md](deploy/README.md) walks through the first deploy, TLS, updates and backups. `scripts/smoke-test.sh` builds the images and checks the whole stack locally.

## Documentation

[docs/](docs/README.md) indexes everything: the feature guide, the architecture decisions, the rules the code follows ([AGENTS.md](AGENTS.md)), each side's README, and [the stack](docs/references.md) with the version of each part and its official docs.

## Contributing

The branching model (Gitflow) and the commit format (Conventional Commits) are described in [CLAUDE.md](CLAUDE.md#git-workflow). GitHub Actions check every PR: the backend and frontend suites, a smoke test of the production images, the branch and commit conventions, a secret scan and CodeQL; merges to `main` push the images to GitHub's registry. [.github/workflows/README.md](.github/workflows/README.md) describes each workflow and the checks to require.

## License

[MIT](LICENSE)
