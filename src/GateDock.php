<?php

declare(strict_types=1);

namespace GateDock;

use GateDock\Assertion\AssertionVerifier;
use GateDock\Client\CapabilityClient;
use GateDock\Client\CapabilityResolver;
use GateDock\Client\GatewayClient;
use GateDock\Exception\AssertionException;
use GateDock\Http\ServerRequest;
use GateDock\Middleware\AssertionMiddleware;
use Psr\Http\Client\ClientInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Framework-free entry point for plain PHP and legacy apps.
 *
 * ```php
 * $principal = \GateDock\GateDock::fromGlobals()->principal();
 * ```
 */
final class GateDock
{
    private ?Principal $principal = null;
    private bool $principalResolved = false;
    private ?GatewayClient $client = null;

    /**
     * @param array<string, mixed>|null $server
     */
    public function __construct(
        private readonly Config $config,
        private readonly AssertionVerifier $verifier,
        private readonly ?ClientInterface $http = null,
        private readonly ?array $server = null,
        private readonly bool $allowAnonymous = false,
    ) {
    }

    public static function fromEnv(
        ?ClientInterface $http = null,
        ?CacheInterface $cache = null,
        bool $allowAnonymous = false,
    ): self {
        $config = Config::fromEnv();

        return new self($config, new AssertionVerifier($config, $http, $cache), $http, null, $allowAnonymous);
    }

    /**
     * @param array<string, mixed>|null $server
     */
    public static function fromGlobals(
        ?array $server = null,
        ?Config $config = null,
        ?ClientInterface $http = null,
        ?CacheInterface $cache = null,
        bool $allowAnonymous = false,
    ): self {
        $config ??= Config::fromEnv();

        return new self(
            $config,
            new AssertionVerifier($config, $http, $cache),
            $http,
            $server,
            $allowAnonymous,
        );
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function verifier(): AssertionVerifier
    {
        return $this->verifier;
    }

    /**
     * Verify the current request assertion and return the Principal.
     *
     * @throws AssertionException when the assertion is missing or invalid
     *         and anonymous access is not allowed
     */
    public function principal(): ?Principal
    {
        if ($this->principalResolved) {
            return $this->principal;
        }
        $this->principalResolved = true;
        $server = $this->server ?? $_SERVER;
        $token = AssertionVerifier::tokenFromServer($server);
        if ($token === '' && $this->allowAnonymous) {
            $this->principal = null;

            return null;
        }
        $this->principal = $this->verifier->verify($token, AssertionVerifier::MODE_USER);

        return $this->principal;
    }

    public function middleware(bool $allowAnonymous = false): AssertionMiddleware
    {
        return new AssertionMiddleware($this->verifier, $allowAnonymous);
    }

    public function client(): GatewayClient
    {
        if ($this->client === null) {
            $this->client = GatewayClient::fromConfig($this->config, $this->http);
        }

        return $this->client;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function call(string $method, string $path, array $options = []): \Psr\Http\Message\ResponseInterface
    {
        return $this->client()->call($method, $path, $options);
    }

    public function capability(string $type, ?int $major = null, ?string $preferredAppId = null): CapabilityClient
    {
        return (new CapabilityResolver($this->client()))->resolve($type, $major, $preferredAppId);
    }

    public function check(string $path, ?string $userId = null): bool
    {
        return $this->client()->check($path, $userId);
    }

    public function loadGrants(Principal $principal): Principal
    {
        return $this->client()->loadGrants($principal);
    }

    public function request(): ServerRequest
    {
        return ServerRequest::fromGlobals($this->server);
    }
}
