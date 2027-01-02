# Plain PHP Docked App

Minimal server-rendered app that verifies `X-GateDock-Assertion` with `gatedock/sdk`. The home page reads `Principal` accessors (`displayName()`, `username()`, `id()`, `callerType()`, `requestId()`), which map to the JWT/OIDC claims `name`, `preferred_username`, `sub`, `gd_caller_type`, and `jti`. `/api/whoami` dumps the raw claims.

## Run behind a local GateDock

From this directory:

```bash
docker compose up --build
```

Then:

1. Open http://localhost:8080 and sign in with `admin` / `admin`.
2. Open **Identity → SDK Demo**, or go to http://localhost:8080/apps/php-demo/.
3. Direct hits on the app without a Gateway assertion return 401. From the Compose network, metadata without a Gateway assertion also returns 401.

The Compose file uses `ghcr.io/gatedock/gatedock:edge` and `GATEDOCK_DEV=true`. `GATEDOCK_ISSUERS` is the public issuer (`http://localhost:8080`). `GATEDOCK_JWKS_URL` is the in-network JWKS address.

To mint an App PAT for Gateway calls, open IAM Admin, create a token for the `php-demo` App principal, and set `GATEDOCK_TOKEN` on the `php-demo` service.

## Run on the host

```bash
composer update
GATEDOCK_ISSUERS=http://localhost:8080 \
GATEDOCK_JWKS_URL=http://localhost:8080/.well-known/jwks.json \
GATEDOCK_APP_ID=php-demo \
GATEDOCK_AUDIENCES=http://localhost:8088 \
php -S 127.0.0.1:8088 -t public public/index.php
```

Register `php-demo` at `http://localhost:8088` in **Admin → Docked Apps**, or start GateDock with `--app php-demo=http://localhost:8088`.
