<?php

declare(strict_types=1);

namespace GateDock\Client;

use GateDock\Exception\CapabilityException;
use GateDock\Exception\HttpException;

/**
 * Looks up GET /api/capabilities/<type> and picks a healthy provider.
 */
final class CapabilityResolver
{
    public function __construct(
        private readonly GatewayClient $gateway,
    ) {
    }

    /**
     * @param string|null $preferredAppId Optional provider chosen in app config.
     */
    public function resolve(string $type, ?int $major = null, ?string $preferredAppId = null): CapabilityClient
    {
        $type = trim($type);
        if ($type === '' || str_contains($type, '/')) {
            throw new CapabilityException('capability type required');
        }
        // $major is accepted for gatedock/gatedock#156 (`type@major`) and ignored
        // until the Gateway publishes versioned contracts.
        unset($major);

        $lookupType = $type;
        if (str_contains($type, '@')) {
            $lookupType = explode('@', $type, 2)[0];
        }

        try {
            $payload = $this->gateway->callJson('GET', '/api/capabilities/' . rawurlencode($lookupType));
        } catch (HttpException $e) {
            throw new CapabilityException('capability lookup failed: ' . $e->getMessage(), 0, $e);
        }

        $providers = $payload['providers'] ?? [];
        if (!is_array($providers) || $providers === []) {
            throw new CapabilityException('no provider for capability ' . $lookupType);
        }

        $healthy = [];
        foreach ($providers as $provider) {
            if (!is_array($provider)) {
                continue;
            }
            if (($provider['healthy'] ?? false) === true) {
                $healthy[] = $provider;
            }
        }
        if ($healthy === []) {
            throw new CapabilityException('no healthy provider for capability ' . $lookupType);
        }

        $chosen = $healthy[0];
        if ($preferredAppId !== null && $preferredAppId !== '') {
            $chosen = null;
            foreach ($healthy as $provider) {
                if (($provider['id'] ?? '') === $preferredAppId) {
                    $chosen = $provider;
                    break;
                }
            }
            if ($chosen === null) {
                throw new CapabilityException(
                    'preferred provider ' . $preferredAppId . ' is not a healthy provider of ' . $lookupType,
                );
            }
        }

        return new CapabilityClient($this->gateway, $lookupType, $chosen);
    }
}
