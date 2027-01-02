<?php

declare(strict_types=1);

namespace GateDock;

use GateDock\Credentials\Credentials;
use GateDock\Credentials\StaticToken;
use GateDock\Exception\ConfigurationException;

/**
 * SDK configuration, typically loaded from environment variables.
 */
final class Config
{
    /**
     * @param list<string> $issuers
     * @param list<string> $audiences
     */
    public function __construct(
        public readonly string $gatewayUrl = '',
        public readonly array $issuers = [],
        public readonly ?string $jwksUrl = null,
        public readonly ?string $pinnedPublicKey = null,
        public readonly string $appId = '',
        public readonly array $audiences = [],
        public readonly bool $skipAudience = false,
        public readonly int $jwksCacheTtl = 300,
        public readonly int $leewaySeconds = 5,
        public readonly ?Credentials $credentials = null,
    ) {
    }

    public static function fromEnv(): self
    {
        $url = self::env('GATEDOCK_URL');
        $issuers = self::splitCsv(self::env('GATEDOCK_ISSUERS'));
        if ($issuers === [] && $url !== '') {
            $issuers = [$url];
        }
        $jwks = self::env('GATEDOCK_JWKS_URL');
        if ($jwks === '' && $url !== '') {
            $jwks = rtrim($url, '/') . '/.well-known/jwks.json';
        }
        $token = self::env('GATEDOCK_TOKEN');
        $ttl = (int) (self::env('GATEDOCK_JWKS_CACHE_TTL') ?: '300');

        return new self(
            gatewayUrl: $url,
            issuers: $issuers,
            jwksUrl: $jwks !== '' ? $jwks : null,
            pinnedPublicKey: self::env('GATEDOCK_PUBLIC_KEY') ?: null,
            appId: self::env('GATEDOCK_APP_ID'),
            audiences: self::splitCsv(self::env('GATEDOCK_AUDIENCES')),
            skipAudience: self::env('GATEDOCK_SKIP_AUDIENCE') === '1',
            jwksCacheTtl: $ttl > 0 ? $ttl : 300,
            credentials: $token !== '' ? new StaticToken($token) : null,
        );
    }

    public function requireIssuers(): void
    {
        if ($this->issuers === []) {
            throw new ConfigurationException('GATEDOCK_ISSUERS or GATEDOCK_URL is required');
        }
        if ($this->jwksUrl === null && ($this->pinnedPublicKey === null || $this->pinnedPublicKey === '')) {
            throw new ConfigurationException('GATEDOCK_JWKS_URL, GATEDOCK_URL, or GATEDOCK_PUBLIC_KEY is required');
        }
        if (!$this->skipAudience && $this->appId === '' && $this->audiences === []) {
            throw new ConfigurationException(
                'GATEDOCK_APP_ID or GATEDOCK_AUDIENCES is required unless GATEDOCK_SKIP_AUDIENCE=1',
            );
        }
    }

    public function requireGateway(): void
    {
        if ($this->gatewayUrl === '') {
            throw new ConfigurationException('GATEDOCK_URL is required');
        }
        if ($this->credentials === null) {
            throw new ConfigurationException('GATEDOCK_TOKEN is required');
        }
    }

    /**
     * @return list<string>
     */
    private static function splitCsv(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $v): bool => $v !== ''));
    }

    private static function env(string $name): string
    {
        $value = getenv($name);
        if (is_string($value) && $value !== '') {
            return $value;
        }
        $fromEnv = $_ENV[$name] ?? $_SERVER[$name] ?? '';

        return is_string($fromEnv) ? $fromEnv : '';
    }
}
