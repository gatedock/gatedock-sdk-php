<?php

declare(strict_types=1);

namespace GateDock;

use GateDock\Exception\GrantsUnavailableException;
use GateDock\Permission\PathMatcher;

/**
 * Immutable identity carried by a verified X-GateDock-Assertion.
 *
 * The Gateway does not put grant lists in the assertion. {@see can()} matches
 * locally only after grants have been attached with {@see withGrants()}.
 * Otherwise call {@see GateDock::check()} which uses POST /api/iam/check.
 */
final class Principal
{
    /**
     * @param list<string> $groups
     * @param list<string> $roles
     * @param list<string>|null $grants
     * @param array<string, mixed> $claims
     */
    public function __construct(
        private readonly string $id,
        private readonly string $type,
        private readonly string $username,
        private readonly string $displayName,
        private readonly string $email,
        private readonly array $groups,
        private readonly array $roles,
        private readonly string $callerType,
        private readonly bool $authenticated,
        private readonly string $requestId,
        private readonly array $claims,
        private readonly ?array $grants = null,
    ) {
    }

    /**
     * Map JWT/OIDC assertion claims onto the Principal accessors.
     *
     * `id()` reads `sub` (omitted for anonymous and discovery callers).
     * `username()` reads `preferred_username`. `requestId()` reads `jti`.
     * `email()` is empty when the `email` claim is omitted.
     *
     * @param array<string, mixed> $claims
     */
    public static function fromClaims(array $claims): self
    {
        return new self(
            self::stringClaim($claims, 'sub'),
            self::stringClaim($claims, 'gd_principal_type'),
            self::stringClaim($claims, 'preferred_username'),
            self::stringClaim($claims, 'name'),
            self::stringClaim($claims, 'email'),
            self::stringList($claims['groups'] ?? []),
            self::stringList($claims['roles'] ?? []),
            self::stringClaim($claims, 'gd_caller_type'),
            (bool) ($claims['gd_authenticated'] ?? false),
            self::stringClaim($claims, 'jti'),
            $claims,
        );
    }

    public function id(): string
    {
        return $this->id;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function username(): string
    {
        return $this->username;
    }

    public function displayName(): string
    {
        return $this->displayName;
    }

    public function email(): string
    {
        return $this->email;
    }

    /**
     * @return list<string>
     */
    public function groups(): array
    {
        return $this->groups;
    }

    /**
     * @return list<string>
     */
    public function roles(): array
    {
        return $this->roles;
    }

    public function callerType(): string
    {
        return $this->callerType;
    }

    public function authenticated(): bool
    {
        return $this->authenticated;
    }

    public function requestId(): string
    {
        return $this->requestId;
    }

    /**
     * @return array<string, mixed>
     */
    public function claims(): array
    {
        return $this->claims;
    }

    public function claim(string $name, mixed $default = null): mixed
    {
        return $this->claims[$name] ?? $default;
    }

    /**
     * @return list<string>|null
     */
    public function grants(): ?array
    {
        return $this->grants;
    }

    /**
     * @param list<string> $grants
     */
    public function withGrants(array $grants): self
    {
        return new self(
            $this->id,
            $this->type,
            $this->username,
            $this->displayName,
            $this->email,
            $this->groups,
            $this->roles,
            $this->callerType,
            $this->authenticated,
            $this->requestId,
            $this->claims,
            array_values($grants),
        );
    }

    /**
     * Local wildcard match against grants attached to this principal.
     *
     * @throws GrantsUnavailableException when grants have not been loaded
     */
    public function can(string $path): bool
    {
        if ($this->grants === null) {
            throw new GrantsUnavailableException(
                'The assertion does not carry permission grants. '
                . 'Load them with GateDock::loadGrants() or call GateDock::check().',
            );
        }

        return PathMatcher::anyMatch($this->grants, $path);
    }

    /**
     * @param array<string, mixed> $claims
     */
    private static function stringClaim(array $claims, string $name): string
    {
        $value = $claims[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $out[] = $item;
            }
        }

        return $out;
    }
}
