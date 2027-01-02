<?php

declare(strict_types=1);

namespace GateDock\Tests\Support;

use GateDock\Support\Base64Url;

final class JwtFactory
{
    public readonly string $secretKey;
    public readonly string $publicKey;
    public readonly string $kid;

    public function __construct(?string $kid = null)
    {
        $pair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($pair);
        $this->publicKey = sodium_crypto_sign_publickey($pair);
        $this->kid = $kid ?? Base64Url::encode(substr($this->publicKey, 0, 8));
    }

    /**
     * @return array<string, mixed>
     */
    public function jwk(?string $kid = null): array
    {
        return [
            'kty' => 'OKP',
            'crv' => 'Ed25519',
            'x' => Base64Url::encode($this->publicKey),
            'kid' => $kid ?? $this->kid,
            'alg' => 'EdDSA',
            'use' => 'sig',
        ];
    }

    /**
     * @param list<self> $keys
     * @return array<string, mixed>
     */
    public static function jwks(array $keys): array
    {
        return ['keys' => array_map(static fn (self $k): array => $k->jwk(), $keys)];
    }

    /**
     * @param array<string, mixed> $claims
     * @param array<string, mixed> $header
     */
    public function sign(array $claims, array $header = []): string
    {
        $header = array_merge(['alg' => 'EdDSA', 'typ' => 'JWT', 'kid' => $this->kid], $header);
        $h = Base64Url::encode(json_encode($header, JSON_THROW_ON_ERROR));
        $p = Base64Url::encode(json_encode($claims, JSON_THROW_ON_ERROR));
        $sig = sodium_crypto_sign_detached($h . '.' . $p, $this->secretKey);

        return $h . '.' . $p . '.' . Base64Url::encode($sig);
    }

    /**
     * @param array<string, mixed> $header
     * @param array<string, mixed> $claims
     */
    public static function unsigned(array $header, array $claims, string $signature = ''): string
    {
        $h = Base64Url::encode(json_encode($header, JSON_THROW_ON_ERROR));
        $p = Base64Url::encode(json_encode($claims, JSON_THROW_ON_ERROR));

        return $h . '.' . $p . '.' . Base64Url::encode($signature);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function userClaims(array $overrides = []): array
    {
        $now = time();

        return array_merge([
            'iss' => 'http://localhost:8080',
            'aud' => ['php-demo', 'http://php-demo:8088'],
            'iat' => $now,
            'exp' => $now + 60,
            'jti' => 'req-1',
            'sub' => 'usr_alice',
            'preferred_username' => 'alice',
            'email' => 'alice@example.test',
            'name' => 'Alice',
            'gd_caller_type' => 'user',
            'gd_principal_type' => 'user',
            'gd_authenticated' => true,
        ], $overrides);
    }

    /**
     * Anonymous user-route assertion: `sub` and empty `email` are omitted.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function anonymousClaims(array $overrides = []): array
    {
        $now = time();

        return array_merge([
            'iss' => 'http://localhost:8080',
            'aud' => ['php-demo', 'http://php-demo:8088'],
            'iat' => $now,
            'exp' => $now + 60,
            'jti' => 'anon-1',
            'preferred_username' => 'anonymous',
            'name' => 'Anonymous',
            'gd_caller_type' => 'anonymous',
            'gd_principal_type' => 'anonymous',
            'gd_authenticated' => false,
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function discoveryClaims(array $overrides = []): array
    {
        $now = time();

        return array_merge([
            'iss' => 'http://localhost:8080',
            'aud' => ['php-demo', 'http://php-demo:8088'],
            'iat' => $now,
            'exp' => $now + 60,
            'jti' => 'disc-1',
            'gd_caller_type' => 'gateway',
            'gd_purpose' => 'discovery',
            'gd_authenticated' => false,
        ], $overrides);
    }
}
