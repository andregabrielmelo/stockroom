#!/usr/bin/env bash
# Deploys one published release of Stockroom on the server: points API_IMAGE and WEB_IMAGE at the
# commit's images, pulls them and starts them with Docker Compose, which runs the migrations (the
# one-shot `migrate` service) before the API. The Deploy job in images.yml runs it over SSH as the
# forced command of its own key, so that key can run nothing else (deploy/README.md, Automatic
# deploys). Run it by hand to deploy or roll back to any published commit.
#
# On the server:
#   install -m 0755 deploy.sh ~/stockroom/deploy.sh
#   ~/stockroom/deploy.sh <commit SHA>
#
# Over SSH the commit is the command the client asked for (SSH_ORIGINAL_COMMAND). When the
# release's compose.prod.yaml arrives on standard input, as CI sends it, the script refuses a
# release whose Compose file differs from the server's: a topology change needs the new file, and
# any new .env variable, put in place by hand first.
#
# .env changes only once the release is up. If pulling or starting it fails, the script starts the
# release .env still names again, and exits non-zero.
set -euo pipefail

deployment="${STOCKROOM_DEPLOYMENT:-/home/deploy/stockroom}"
images=(API_IMAGE WEB_IMAGE)

fail() {
    echo "error: $*" >&2
    exit 1
}

tag="${1:-${SSH_ORIGINAL_COMMAND:-}}"
[[ $tag =~ ^[0-9a-f]{40}$ ]] || fail "expected a full commit SHA (40 lowercase hex digits), got '$tag'"

cd "$deployment"

exec 9> .deploy.lock
flock -n 9 || fail "another deploy is running"

if [[ ! -t 0 ]]; then
    incoming="$(mktemp)"
    trap 'rm -f "$incoming"' EXIT
    cat > "$incoming"
    if [[ -s $incoming ]] && ! cmp -s "$incoming" compose.prod.yaml; then
        diff -u compose.prod.yaml "$incoming" >&2 || true
        fail "this release's compose.prod.yaml differs from the server's (diff above). Copy deploy/compose.prod.yaml from commit $tag here, add any new variable from its env.template to .env, then run: ~/stockroom/deploy.sh $tag"
    fi
fi

compose() {
    docker compose -f compose.prod.yaml --env-file .env "$@"
}

# The new references, exported: Compose prefers the shell's variables to .env's.
for name in "${images[@]}"; do
    current="$(grep -E "^$name=" .env | tail -n 1 | cut -d= -f2- || true)"
    [[ ${current##*/} == *:* ]] || fail "$name in .env should look like registry/repository/name:tag, got '$current'"
    export "$name=${current%:*}:$tag"
done

echo "Deploying $tag"
if ! compose pull --quiet || ! compose up -d --wait; then
    echo "Deploying $tag failed; starting the release .env names again" >&2
    env -u API_IMAGE -u WEB_IMAGE docker compose -f compose.prod.yaml --env-file .env up -d || true
    exit 1
fi

for name in "${images[@]}"; do
    sed -i "s#^$name=.*#$name=${!name}#" .env
done

compose ps
echo "Deployed $tag"
