<?php

declare(strict_types=1);

namespace GateDock\Client;

use Psr\Http\Message\ResponseInterface;

/**
 * Client scoped to one healthy capability provider.
 *
 * call() is available now. Contract-based operationId calls
 * (gatedock/gatedock#156) will plug in through {@see operation()}.
 */
final class CapabilityClient
{
    /**
     * @param array<string, mixed> $provider
     */
    public function __construct(
        private readonly GatewayClient $gateway,
        private readonly string $type,
        private readonly array $provider,
    ) {
    }

    public function type(): string
    {
        return $this->type;
    }

    public function appId(): string
    {
        $id = $this->provider['id'] ?? '';

        return is_string($id) ? $id : '';
    }

    /**
     * @return array<string, mixed>
     */
    public function provider(): array
    {
        return $this->provider;
    }

    public function metadata(): mixed
    {
        return $this->provider['metadata'] ?? null;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function call(string $method, string $path, array $options = []): ResponseInterface
    {
        return $this->gateway->app($this->appId())->call($method, $path, $options);
    }

    /**
     * Hook for contract-based operationId calls (gatedock/gatedock#156).
     *
     * @param array<string, mixed> $arguments
     */
    public function operation(string $operationId, array $arguments = []): never
    {
        throw new \LogicException(
            'Contract-based operationId calls are not available yet (gatedock/gatedock#156). '
            . 'Use call($method, $path) against the provider base URL.',
        );
    }
}
