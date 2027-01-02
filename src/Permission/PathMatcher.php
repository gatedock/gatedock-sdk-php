<?php

declare(strict_types=1);

namespace GateDock\Permission;

/**
 * Gateway permission-path matcher (RFC 01 §2).
 *
 * Paths are case-sensitive and `/`-separated. `*` matches a subtree only as
 * the final segment: `/Accounting/*` covers `/Accounting` and everything
 * below it. `/*` is the root grant.
 */
final class PathMatcher
{
    public static function match(string $grantPath, string $requestPath): bool
    {
        $grantPath = self::normalize($grantPath);
        $requestPath = self::normalize($requestPath);

        if ($grantPath === '/*' || $grantPath === '*') {
            return true;
        }
        if ($grantPath === $requestPath) {
            return true;
        }
        if (str_ends_with($grantPath, '/*')) {
            $prefix = substr($grantPath, 0, -2);
            if ($prefix === '') {
                return true;
            }
            if ($requestPath === $prefix) {
                return true;
            }

            return str_starts_with($requestPath, $prefix . '/');
        }

        return false;
    }

    /**
     * @param list<string> $grants
     */
    public static function anyMatch(array $grants, string $requestPath): bool
    {
        foreach ($grants as $grant) {
            if (self::match($grant, $requestPath)) {
                return true;
            }
        }

        return false;
    }

    public static function normalize(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '/';
        }
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        if (strlen($path) > 1 && str_ends_with($path, '/') && !str_ends_with($path, '/*')) {
            $path = rtrim($path, '/');
        }

        return $path;
    }
}
