<?php

declare(strict_types=1);

namespace GateDock\Credentials;

/**
 * Supplies the bearer token a Docked App uses to call the Gateway.
 *
 * v0.1 ships {@see StaticToken}. Automatic key-pair credentials
 * (gatedock/gatedock#57) will implement this interface later: the SDK
 * generates an Ed25519 key, publishes the JWKS in docking metadata, and
 * exchanges a `private_key_jwt` client assertion for a short-lived token.
 * The Gateway does not support that exchange yet, so this SDK does not
 * implement it.
 */
interface Credentials
{
    /**
     * Current bearer token, without the `Bearer ` prefix.
     */
    public function token(): string;
}
