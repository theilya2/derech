#!/usr/bin/env bash
# Build and (re)start the Derech stack on the VPS.
# Run from a clone of the repository:  bash deploy/deploy.sh
# Touches only the "derech" Docker project; other projects on the server are left alone.
set -euo pipefail

cd "$(dirname "$0")"

if [ ! -f .env ]; then
  echo "Creating deploy/.env with fresh secrets"
  cp .env.production.example .env
  rand() { openssl rand -hex "$1"; }
  sed -i \
    -e "s#^APP_KEY=.*#APP_KEY=base64:$(openssl rand -base64 32)#" \
    -e "s#^DB_PASSWORD=.*#DB_PASSWORD=$(rand 24)#" \
    -e "s#^REVERB_APP_KEY=.*#REVERB_APP_KEY=$(rand 16)#" \
    -e "s#^REVERB_APP_SECRET=.*#REVERB_APP_SECRET=$(rand 24)#" \
    .env
  chmod 600 .env
fi

set -a; . ./.env; set +a
if ! docker network inspect "${PROXY_NETWORK:-proxy}" >/dev/null 2>&1; then
  echo "Docker network '${PROXY_NETWORK:-proxy}' not found. Set PROXY_NETWORK in deploy/.env to the Caddy proxy's network." >&2
  exit 1
fi

if [ -d ../.git ]; then
  git -C .. pull --ff-only
fi

docker compose build web
docker compose up -d --remove-orphans
docker compose exec -T web php artisan migrate --force
docker compose exec -T web php artisan optimize
# Long-running workers keep old code in memory until restarted.
docker compose restart reverb scheduler queue

docker compose ps
echo "Health: $(docker compose exec -T web curl -fsS -o /dev/null -w '%{http_code}' http://localhost:8080/up)"
