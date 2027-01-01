<?php

declare(strict_types=1);

namespace GateDock\Support;

use GateDock\Exception\AssertionException;

/**
 * Unpadded base64url encoding used by JWS and JWKS.
 */
final class Base64Url
{
    public static function encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function decode(string $value): string
    {
        $value = strtr($value, '-_', '+/');
        $pad = strlen($value) % 4;
        if ($pad > 0) {
            $value .= str_repeat('=', 4 - $pad);
        }
        $raw = base64_decode($value, true);
        if ($raw === false) {
            throw new AssertionException('invalid base64url');
        }

        return $raw;
    }
}
