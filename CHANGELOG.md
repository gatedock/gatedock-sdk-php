# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Changed

- **Breaking:** read the renamed `X-GateDock-Assertion` claims from [gatedock/gatedock#166](https://github.com/gatedock/gatedock/issues/166). Former names (`uid`, `username`, `request_id`, `caller_type`, `principal_type`, `authenticated`, `purpose`) are not accepted.
  - `uid` → `sub` (`Principal::id()`; omitted for anonymous and discovery)
  - `username` → `preferred_username` (`Principal::username()`)
  - `request_id` removed; `Principal::requestId()` reads `jti`
  - `caller_type` → `gd_caller_type`
  - `principal_type` → `gd_principal_type`
  - `authenticated` → `gd_authenticated`
  - `purpose` → `gd_purpose` (discovery requires `gd_purpose=discovery`)
  - `email` omitted when empty; `Principal::email()` returns `''`

### Added

- v0.1 PHP SDK for Docked Apps:
  - Verify `X-GateDock-Assertion` JWTs with JWKS fetch, cache, multi-key lookup, and one refetch on an unknown `kid`
  - Pin `alg` to `EdDSA` / Ed25519 via `ext-sodium`
  - Immutable `Principal` with raw claims
  - PSR-15 `AssertionMiddleware` and `GateDock::fromGlobals()->principal()`
  - Docking Protocol `MetadataBuilder` and `MetadataServer`
  - Gateway permission-path matcher and IAM check helpers
  - PSR-18 Gateway client, `StaticToken` credentials, and capability resolver
- PHPUnit, PHPStan, PSR-12, and a PHP 8.1–8.4 CI matrix
- Plain-PHP example with a local GateDock Compose snippet

## [0.0.1] - 2026-12-31

- Packagist placeholder for `gatedock/sdk`
