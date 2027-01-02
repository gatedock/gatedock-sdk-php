<?php

declare(strict_types=1);

namespace GateDock\Assertion;

use GateDock\Exception\AssertionException;
use GateDock\Support\Base64Url;

/**
 * Parses a Gateway JWKS document into Ed25519 public keys keyed by kid.
 */
final class Jwks
{
    /**
     * @param array<string, mixed> $document
     * @return array<string, string> kid => 32-byte public key
     */
    public static function keys(array $document): array
    {
        if (!isset($document['keys']) || !is_array($document['keys'])) {
            throw new AssertionException('invalid jwks');
        }
        $out = [];
        $index = 0;
        foreach ($document['keys'] as $jwk) {
            if (!is_array($jwk)) {
                continue;
            }
            $alg = isset($jwk['alg']) && is_string($jwk['alg']) ? $jwk['alg'] : '';
            $kty = isset($jwk['kty']) && is_string($jwk['kty']) ? $jwk['kty'] : '';
            $crv = isset($jwk['crv']) && is_string($jwk['crv']) ? $jwk['crv'] : '';
            if ($alg !== '' && $alg !== 'EdDSA') {
                continue;
            }
            if ($kty !== '' && $kty !== 'OKP') {
                continue;
            }
            if ($crv !== '' && $crv !== 'Ed25519') {
                continue;
            }
            $x = isset($jwk['x']) && is_string($jwk['x']) ? $jwk['x'] : '';
            if ($x === '') {
                continue;
            }
            try {
                $raw = Base64Url::decode($x);
            } catch (AssertionException) {
                continue;
            }
            if (strlen($raw) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                continue;
            }
            $kid = isset($jwk['kid']) && is_string($jwk['kid']) && $jwk['kid'] !== ''
                ? $jwk['kid']
                : (string) $index;
            $out[$kid] = $raw;
            ++$index;
        }
        if ($out === []) {
            throw new AssertionException('empty jwks');
        }

        return $out;
    }

    public static function pinnedKey(string $material): string
    {
        $material = trim($material);
        if ($material === '') {
            throw new AssertionException('invalid pinned key');
        }
        if ($material[0] === '{' || $material[0] === '[') {
            $json = json_decode($material, true);
            if (!is_array($json)) {
                throw new AssertionException('invalid pinned key');
            }
            if (isset($json['keys'])) {
                $keys = self::keys($json);
                $first = reset($keys);
                if (!is_string($first) || $first === '') {
                    throw new AssertionException('invalid pinned key');
                }

                return $first;
            }
            if (isset($json['x']) && is_string($json['x'])) {
                $raw = Base64Url::decode($json['x']);
                if (strlen($raw) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                    throw new AssertionException('invalid pinned key length');
                }

                return $raw;
            }
            throw new AssertionException('invalid pinned key');
        }
        if (str_contains($material, 'BEGIN')) {
            throw new AssertionException('PEM pinned keys are not supported; use JWKS JSON or a raw Ed25519 public key');
        }
        $raw = Base64Url::decode($material);
        if (strlen($raw) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new AssertionException('invalid pinned key length');
        }

        return $raw;
    }
}
