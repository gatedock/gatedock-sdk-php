# GateDock PHP SDK

PHP SDK for building GateDock Docked Apps. Protocol-only: verify the Gateway assertion, serve docking metadata, and call the Gateway. No framework lock-in.

**Status:** v0.1 pre-release. Kevin will test before a tag.

```bash
composer require gatedock/sdk
```

Requires PHP >= 8.1 and `ext-sodium`. Runtime dependencies are PSR interfaces only (PSR-7/15/17/18 and PSR-16).

## Five-minute quickstart: plain PHP

A legacy page behind the Gateway. The SDK reads `X-GateDock-Assertion` from `$_SERVER`.

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use GateDock\GateDock;

$principal = GateDock::fromGlobals()->principal();

header('Content-Type: text/plain; charset=utf-8');
echo 'Hello, ' . $principal->displayName() . "\n";
```

Map verification failures to HTTP 401. Do not echo the exception message.

```php
try {
    $principal = GateDock::fromGlobals()->principal();
} catch (\GateDock\Exception\AssertionException) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo '{"error":"unauthorized"}';
    exit;
}
```

Serve docking metadata (the Gateway signs this fetch with `gd_caller_type=gateway` and `gd_purpose=discovery`):

```php
$metadata = \GateDock\Docking\MetadataBuilder::create('PHP Demo')
    ->defaultUIMode('server-rendered')
    ->page(['category' => 'Identity', 'label' => 'Home', 'path' => '/'])
    ->permission('/Routes/{app-id}');

(new \GateDock\Docking\MetadataServer($metadata, GateDock::fromEnv()->verifier()))->serve();
```

## Five-minute quickstart: PSR-15

```php
use GateDock\GateDock;
use GateDock\Middleware\AssertionMiddleware;

$gd = GateDock::fromEnv();
$app->add($gd->middleware()); // 401 when the assertion is missing or invalid

// In a handler:
$principal = $request->getAttribute(AssertionMiddleware::ATTRIBUTE);
```

Allow anonymous access (missing assertion continues; a present but invalid assertion still returns 401):

```php
$app->add($gd->middleware(allowAnonymous: true));
```

## Permissions

The Gateway does **not** put grant lists in the assertion. `$principal->can('/Accounting/800101')` matches locally only after grants are loaded:

```php
$principal = $gd->loadGrants($gd->principal());
if ($principal->can('/Accounting/800101')) {
    // ...
}
```

Or ask the Gateway on each check (`POST /api/iam/check`):

```php
if ($gd->client()->allows($principal, '/Accounting/800101')) {
    // ...
}
```

Checking another user requires `/IAM/Directory/Read` on the app token. Wildcard rules match the Gateway: `/Accounting/*` covers `/Accounting` and everything below it; `/*` is the root grant.

## Gateway client and capabilities

```php
$gd = GateDock::fromEnv(); // GATEDOCK_URL + GATEDOCK_TOKEN

$response = $gd->call('GET', '/apps/ipam/api/networks');

$profiles = $gd->capability('user-context');
$me = $profiles->call('GET', '/api/me');
```

`capability()` calls `GET /api/capabilities/<type>`, picks a healthy provider, and scopes `call()` to `/apps/<id>`. Contract-based `operationId` calls are reserved for [gatedock/gatedock#156](https://github.com/gatedock/gatedock/issues/156) via `$client->operation(...)`.

## Credentials

v0.1 uses an admin-created App PAT:

```php
new \GateDock\Credentials\StaticToken(getenv('GATEDOCK_TOKEN'));
```

Automatic key-pair credentials ([gatedock/gatedock#57](https://github.com/gatedock/gatedock/issues/57)) will implement `Credentials` later: the SDK generates an Ed25519 key, publishes the JWKS in docking metadata, and exchanges a `private_key_jwt` assertion for a short-lived token. The Gateway does not support that exchange yet.

## Environment

| Variable | Meaning |
|---|---|
| `GATEDOCK_URL` | Gateway base URL. Also the default issuer and JWKS origin (`/.well-known/jwks.json`). |
| `GATEDOCK_TOKEN` | App PAT for Gateway and app-to-app calls. |
| `GATEDOCK_ISSUERS` | Comma-separated trusted `iss` values. Defaults to `GATEDOCK_URL`. |
| `GATEDOCK_JWKS_URL` | JWKS URL reachable from this process. Defaults to `{GATEDOCK_URL}/.well-known/jwks.json`. |
| `GATEDOCK_APP_ID` | This app's registered instance id (`aud`). |
| `GATEDOCK_AUDIENCES` | Comma-separated registered base URLs (`aud`). |
| `GATEDOCK_PUBLIC_KEY` | Optional pinned Ed25519 key (JWKS JSON, JWK JSON, or base64). Safe only when the key never rotates. |
| `GATEDOCK_SKIP_AUDIENCE` | Set to `1` to skip the `aud` check. Logs a warning. Safe only on a private network reachable solely by the Gateway. |
| `GATEDOCK_JWKS_CACHE_TTL` | JWKS cache lifetime in seconds (default 300). |

When GateDock runs in Compose, set `GATEDOCK_ISSUERS` to the public issuer (`http://localhost:8080`) and `GATEDOCK_JWKS_URL` to an address this process can reach (`http://gatedock:8080/.well-known/jwks.json`).

## Assertion checks

1. Pin `alg` to `EdDSA`. Reject `none`, `HS256`, and every other algorithm.
2. Fetch JWKS, cache it (PSR-16 or in memory), select the key by `kid`, refetch once on an unknown `kid`.
3. Verify the Ed25519 signature with libsodium.
4. Check `iss`, `aud`, `exp`, `nbf`, and `iat` with a few seconds of leeway.
5. User routes require a non-gateway `gd_caller_type`. Discovery requires `gd_caller_type=gateway` and `gd_purpose=discovery`.

## Assertion claims

`X-GateDock-Assertion` uses JWT/OIDC claim names where a standard claim fits. GateDock-specific claims use the `gd_` prefix. This is a pre-1.0 wire-format change from [gatedock/gatedock#166](https://github.com/gatedock/gatedock/issues/166): former names are not accepted.

| Claim | `Principal` accessor | Notes |
|---|---|---|
| `sub` | `id()` | Principal ID. Omitted for anonymous callers and discovery; `id()` is then `''`. |
| `preferred_username` | `username()` | OIDC username. Anonymous: `anonymous`. |
| `email` | `email()` | Omitted when empty; `email()` is then `''`. |
| `name` | `displayName()` | Unchanged. |
| `gd_caller_type` | `callerType()` | `user`, `pat`, `obo`, `service`, `anonymous`, or `gateway`. |
| `gd_principal_type` | `type()` | IAM principal kind. Omitted on discovery. |
| `gd_authenticated` | `authenticated()` | `true` for a signed-in caller. |
| `jti` | `requestId()` | Assertion id and Gateway request id. There is no `request_id` claim. |
| `gd_purpose` | `claim('gd_purpose')` | Present on discovery assertions (`discovery`). |
| `iss`, `aud`, `exp`, `iat` | `claim(...)` | Unchanged. |

Breaking change: `Principal::fromClaims()` now reads `sub`, `preferred_username`, `gd_principal_type`, `gd_caller_type`, `gd_authenticated`, and `jti`. Accessor method names are unchanged.

## Example

See [`examples/plain-php`](examples/plain-php) for a minimal docked app and a Compose file that runs it behind `ghcr.io/gatedock/gatedock:edge`.

## Development

```bash
composer update
composer test
composer stan
composer cs
```

## License

Apache-2.0. See [LICENSE](LICENSE).
