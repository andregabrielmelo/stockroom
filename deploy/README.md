# Deploying

`compose.prod.yaml` runs the app on one host with Docker Compose:

| Service | Image | What it does |
| --- | --- | --- |
| `web` | `frontend/Dockerfile`, target `web` | nginx: the built Angular app (falling back to `index.html` for its routes) and `/api` to `api` over FastCGI; security headers, gzip, a year's cache for hashed files |
| `api` | `backend/docker/Dockerfile`, target `prod` | PHP-FPM with the code and its production dependencies baked in, opcache without timestamp checks, run as `www-data` |
| `migrate` | the `api` image, `app-migrate` | On every `up`: migrations and `rbac/sync`. `api` starts only once it succeeds |
| `db` | `postgres:18-alpine` | The database, in the `db-data` volume; no published port |

Only `web` publishes a port, on `127.0.0.1:8080` by default. TLS goes in front of it (below).

## First deploy

On the server, with Docker and Compose v2:

1. Copy `compose.prod.yaml` and `env.template` to a folder of their own, e.g. `/srv/app`.
2. `cp env.template .env` and fill it in. The required values are `APP_URL`, `DB_PASSWORD` (`openssl rand -base64 32`), `JWT_SECRET` (`openssl rand -base64 48`), `MAILER_DSN` and `MAILER_FROM`; Compose refuses to start without them, and the API refuses the development JWT secret. Keep the file on the server only (`chmod 600 .env`).
3. Point `API_IMAGE` and `WEB_IMAGE` at your registry's images, tagged per release (CI builds and pushes them; by hand, `docker compose -f deploy/compose.prod.yaml build` and `docker push`).
4. Start it:

   ```bash
   docker compose -f compose.prod.yaml --env-file .env pull
   docker compose -f compose.prod.yaml --env-file .env up -d --wait
   curl http://127.0.0.1:8080/api/health-check   # "OK"
   ```

## TLS

Put a proxy that terminates TLS in front of `web`, on the same host. With [Caddy](https://caddyserver.com), which gets and renews the certificate itself:

```
app.example.com {
    reverse_proxy 127.0.0.1:8080
    header Strict-Transport-Security "max-age=31536000; includeSubDomains"
}
```

nginx or Traefik work the same way: pass everything to `127.0.0.1:8080`, send `X-Forwarded-For`, and add HSTS. Then set `TRUSTED_PROXIES` to the proxy's address as `web` sees it (with Docker's port mapping, the bridge network's gateway, so `172.16.0.0/12` covers it): nginx then takes the client's address from `X-Forwarded-For`, which the API's logs and rate limits use. Leave it empty while nothing is in front, so a client can't choose its own address.

## Updating

Set the new tags in `.env`, then `pull` and `up -d --wait` again. `migrate` runs first; `api` and `web` are replaced once it has succeeded. To roll back, put the previous tags back. A migration that already ran stays applied, so write migrations the previous release can live with, or roll them back by hand (`docker compose ... run --rm api ./yii migrate/down 1`).

The cache (rate-limit counts, RBAC data, the schema) is APCu, in the `api` container's memory ([ADR 016](../docs/adr/016-apcu-cache.md)): each deploy starts it empty. After changing roles or permissions outside a deploy (`./yii rbac/sync`), restart `api` so it drops the old RBAC data. Run one `api` container: with more, each keeps its own cache and rate-limit counts, so switch the cache to Redis first.

## Day to day

```bash
docker compose -f compose.prod.yaml --env-file .env exec api sh -c 'tail -f runtime/logs/request/*_app.log'   # one line per request, with its status (error/ has server errors, warning/ too; the logs volume)
docker compose -f compose.prod.yaml --env-file .env exec db pg_dump -U app app | gzip > app-$(date +%F).sql.gz   # a backup
```

## Checking the stack

`scripts/smoke-test.sh` (from the repository root) builds both images, starts this stack under the `stockroom-smoke` project with throwaway secrets on port 18090, and checks the app, a deep link, the headers, the cache, signing in, refreshing the token and an authenticated request, then removes it. `--keep` leaves it running.

## Stockroom on stockroom.andremelo.me

The live site runs on the same server as Cartly (`127.0.0.1:8080`) and the portfolio (`127.0.0.1:18090`), behind its shared nginx, so Stockroom's `web` listens on `127.0.0.1:18100`. It lives in `/opt/stockroom`, as `compose.yaml` (this folder's `compose.prod.yaml`) and `.env`, so plain `docker compose` commands work there. `.env` names the `latest` images: merges into `main` publish the images (`images.yml`) as `latest` and as the commit, and the Deploy job then runs [`server/deploy.sh`](server/deploy.sh) on the server, which pulls and starts `latest`. It skips until the repository variable `DEPLOY_HOST` is set.

### First time on the server

Once DNS for `stockroom.andremelo.me` points at the server, make the folder (`sudo install -d -o deploy -g deploy /opt/stockroom`) and, as the `deploy` user (who can run Docker):

```bash
cd /opt/stockroom
curl -fsSL -o compose.yaml https://raw.githubusercontent.com/andregabrielmelo/stockroom/main/deploy/compose.prod.yaml
curl -fsSL -o .env https://raw.githubusercontent.com/andregabrielmelo/stockroom/main/deploy/env.template
curl -fsSLO https://raw.githubusercontent.com/andregabrielmelo/stockroom/main/deploy/server/deploy.sh
curl -fsSLO https://raw.githubusercontent.com/andregabrielmelo/stockroom/main/deploy/nginx/stockroom.andremelo.me.conf
chmod 755 deploy.sh && chmod 600 .env
```

In `.env` set:

- `API_IMAGE=ghcr.io/andregabrielmelo/stockroom/api:latest` and `WEB_IMAGE=ghcr.io/andregabrielmelo/stockroom/web:latest`;
- `APP_URL=https://stockroom.andremelo.me`, `WEB_PORT=18100`, `TRUSTED_PROXIES=172.16.0.0/12`;
- `DB_PASSWORD` (`openssl rand -base64 32`), `JWT_SECRET` (`openssl rand -base64 48`), `MAILER_DSN` and `MAILER_FROM`.

Then start it, get the certificate and enable the site:

```bash
./deploy.sh
curl -s http://127.0.0.1:18100/api/health-check
sudo certbot certonly --nginx -d stockroom.andremelo.me
sudo cp stockroom.andremelo.me.conf /etc/nginx/sites-available/stockroom.andremelo.me
sudo ln -s /etc/nginx/sites-available/stockroom.andremelo.me /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

The images start private on GitHub's registry: make the `stockroom/api` and `stockroom/web` packages public (Package settings → Change visibility), or `docker login ghcr.io` on the server with a token that can read them. Don't run `docker compose build` or `up --build` here: the server has no source, and a failed pull makes Compose try to build (`additional privileges requested: … fs.read=..`); fix the pull instead.

Sign up at the site, confirm the address, then make yourself the admin:

```bash
docker compose exec api ./yii user/assign-role you@example.com admin
```

Guests prune expired guests each time one signs in. To keep a quiet server tidy too, run the prune hourly from the `deploy` user's crontab (`crontab -e`):

```cron
17 * * * * cd /opt/stockroom && docker compose exec -T api ./yii demo/prune >/dev/null
```

### Updating and rolling back

`./deploy.sh` (or `docker compose pull && docker compose up -d --wait`) runs the newest release. The Deploy job does the same after every merge into `main`. To roll back, run `./deploy.sh <an older commit SHA>`: it starts that commit's images without changing `.env`, so the next deploy (or `docker compose up`) is back on `latest`. If a deploy fails, the script starts the images that were running before again and exits non-zero.

### Automatic deploys

The Deploy job's key can do nothing but deploy: `authorized_keys` gives it `deploy.sh` as its forced command, with `restrict`, and the script accepts nothing but an optional commit SHA.

1. On your machine, make a key used for nothing else: `ssh-keygen -t ed25519 -N '' -C stockroom-deploy -f stockroom-deploy`.
2. On the server, add its public half to `~deploy/.ssh/authorized_keys`:

   ```text
   restrict,command="/opt/stockroom/deploy.sh" ssh-ed25519 AAAA… stockroom-deploy
   ```

3. The host key, so the job trusts only your server: on the server, `echo "andremelo.me $(cut -d' ' -f1,2 /etc/ssh/ssh_host_ed25519_key.pub)"`. The first word must be exactly `DEPLOY_HOST`'s value.
4. In the GitHub repository, Settings → Environments → `production`: add the secrets `DEPLOY_SSH_KEY` (the private key file) and `DEPLOY_KNOWN_HOSTS` (the line from step 3). Under Settings → Secrets and variables → Actions → Variables, add `DEPLOY_HOST` = `andremelo.me`. Delete the key from your machine.

If `compose.prod.yaml` changes in a release, the Deploy job prints the difference and stops: copy the new file to `/opt/stockroom/compose.yaml` (and any new variable into `.env`), then run `./deploy.sh`.
