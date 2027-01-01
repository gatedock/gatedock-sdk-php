<?php

declare(strict_types=1);

namespace GateDock\Tests;

use GateDock\Client\CapabilityResolver;
use GateDock\Client\GatewayClient;
use GateDock\Credentials\StaticToken;
use GateDock\Exception\CapabilityException;
use GateDock\Tests\Support\MockHttpClient;
use PHPUnit\Framework\TestCase;

final class CapabilityResolverTest extends TestCase
{
    public function testPicksHealthyProviderAndScopesCalls(): void
    {
        $http = new MockHttpClient();
        $http->enqueueJson([
            'type' => 'user-context',
            'providers' => [
                ['id' => 'down', 'name' => 'Down', 'healthy' => false, 'metadata' => null],
                ['id' => 'profiles', 'name' => 'Profiles', 'healthy' => true, 'metadata' => ['v' => 1]],
            ],
        ]);
        $http->enqueueJson(['ok' => true]);

        $gateway = new GatewayClient('http://localhost:8080', new StaticToken('gd_test_token'), $http);
        $client = (new CapabilityResolver($gateway))->resolve('user-context');

        $this->assertSame('profiles', $client->appId());
        $this->assertSame(['v' => 1], $client->metadata());
        $this->assertSame('GET', $http->requests[0]->getMethod());
        $this->assertSame('http://localhost:8080/api/capabilities/user-context', (string) $http->requests[0]->getUri());
        $this->assertSame('Bearer gd_test_token', $http->requests[0]->getHeaderLine('Authorization'));

        $response = $client->call('GET', '/api/me');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('http://localhost:8080/apps/profiles/api/me', (string) $http->requests[1]->getUri());
    }

    public function testNoHealthyProviderThrows(): void
    {
        $http = new MockHttpClient();
        $http->enqueueJson([
            'type' => 'user-context',
            'providers' => [
                ['id' => 'down', 'name' => 'Down', 'healthy' => false],
            ],
        ]);
        $gateway = new GatewayClient('http://localhost:8080', new StaticToken('gd_test_token'), $http);
        $this->expectException(CapabilityException::class);
        (new CapabilityResolver($gateway))->resolve('user-context');
    }

    public function testOperationIdHookIsReserved(): void
    {
        $http = new MockHttpClient();
        $http->enqueueJson([
            'type' => 'user-context',
            'providers' => [
                ['id' => 'profiles', 'name' => 'Profiles', 'healthy' => true],
            ],
        ]);
        $gateway = new GatewayClient('http://localhost:8080', new StaticToken('gd_test_token'), $http);
        $client = (new CapabilityResolver($gateway))->resolve('user-context');
        $this->expectException(\LogicException::class);
        $client->operation('getUser');
    }
}
