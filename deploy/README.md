# Deploying the backend

The backend runs as its own Docker Compose project (`derech`) on a VPS that already has a shared
Caddy reverse proxy. Nothing is published on host ports: Caddy reaches the containers over its
Docker network and handles HTTPS.

| Service   | What it runs                                  |
|-----------|-----------------------------------------------|
| web       | nginx + PHP-FPM: API, admin panel (`/admin`)   |
| reverb    | WebSocket server for live ride updates        |
| scheduler | `schedule:work` (expires driver offers every 5s) |
| queue     | `queue:work`                                  |
| db        | PostgreSQL 16 (own volume)                    |
| redis     | Redis 7 for cache, sessions and queue (own volume) |

## First install

```bash
git clone git@github.com:theilya2/derech.git /srv/projects/derech
cd /srv/projects/derech
bash deploy/deploy.sh          # creates deploy/.env with random secrets on first run
```

If the proxy's Docker network isn't called `proxy`, set `PROXY_NETWORK` in `deploy/.env` and run
the script again.

Then add the site to Caddy and reload it:

```bash
cp deploy/derech.caddy /etc/caddy/sites/derech.caddy
# validate, then reload the proxy container (no downtime for other sites)
```

Create the first admin:

```bash
docker compose -f deploy/compose.yaml exec web php artisan admin:create
```

## Updates

```bash
cd /srv/projects/derech && bash deploy/deploy.sh
```

The script pulls, rebuilds the image, runs migrations, caches config and restarts the workers.

## Mobile apps

Point the apps at the server in `mobile/.env`:

```
EXPO_PUBLIC_API_URL=https://derech.185-250-36-27.sslip.io
EXPO_PUBLIC_REVERB_HOST=derech.185-250-36-27.sslip.io
EXPO_PUBLIC_REVERB_PORT=443
EXPO_PUBLIC_REVERB_SCHEME=https
EXPO_PUBLIC_REVERB_APP_KEY=<REVERB_APP_KEY from deploy/.env>
```

## Before real users

- Login codes are only written to the log (`docker compose logs web`) until an SMS provider is connected.
- Replace the sslip.io host with the real domain in `derech.caddy`, `APP_URL` and the mobile config.
