<?php

declare(strict_types=1);

namespace GateDock\Tests;

use GateDock\Assertion\AssertionVerifier;
use GateDock\Config;
use GateDock\Docking\MetadataBuilder;
use GateDock\Docking\MetadataServer;
use GateDock\Http\ServerRequest;
use GateDock\Http\Uri;
use GateDock\Tests\Support\JwtFactory;
use GateDock\Tests\Support\MockHttpClient;
use PHPUnit\Framework\TestCase;

final class MetadataBuilderTest extends TestCase
{
    public function testBuilderEmitsDiscoveryDocument(): void
    {
        $doc = MetadataBuilder::create('PHP Demo')
            ->version('0.1.0')
            ->defaultUIMode('server-rendered')
            ->provide('user-context', ['source' => 'demo'])
            ->requireCapability('object-store', 'Stores uploaded files')
            ->page([
                'category' => 'Identity',
                'label' => 'Home',
                'path' => '/',
            ])
            ->permission('/Routes/{app-id}')
            ->permission('/Routes/{app-id}/api/whoami')
            ->role('user', 'Demo User', ['/Routes/{app-id}', '/Routes/{app-id}/api/whoami'])
            ->packages(['php' => PHP_VERSION])
            ->toArray();

        $this->assertSame('PHP Demo', $doc['name']);
        $this->assertSame('server-rendered', $doc['defaultUIMode']);
        $this->assertSame([['type' => 'user-context', 'metadata' => ['source' => 'demo']]], $doc['provides']);
        $this->assertSame([['capability' => 'object-store', 'reason' => 'Stores uploaded files']], $doc['requires']);
        $this->assertSame(['/Routes/{app-id}', '/Routes/{app-id}/api/whoami'], $doc['permissions']);
        $this->assertSame('user', $doc['roles'][0]['roleId']);
        $this->assertArrayNotHasKey('routes', $doc);
    }

    public function testMetadataServerVerifiesDiscoveryAssertion(): void
    {
        $keys = new JwtFactory('kid-current');
        $http = new MockHttpClient();
        $http->enqueueJson(JwtFactory::jwks([$keys]));
        $verifier = new AssertionVerifier(new Config(
            issuers: ['http://localhost:8080'],
            jwksUrl: 'http://gatedock:8080/.well-known/jwks.json',
            appId: 'php-demo',
        ), $http);

        $server = new MetadataServer(MetadataBuilder::create('PHP Demo'), $verifier);
        $denied = $server->handle(new ServerRequest('GET', new Uri('http', '', '', 'php-demo', 8088, '/.well-known/gatedock/metadata.json')));
        $this->assertSame(401, $denied->getStatusCode());

        $ok = $server->handle(
            (new ServerRequest('GET', new Uri('http', '', '', 'php-demo', 8088, '/.well-known/gatedock/metadata.json')))
                ->withHeader('X-GateDock-Assertion', $keys->sign(JwtFactory::discoveryClaims())),
        );
        $this->assertSame(200, $ok->getStatusCode());
        $body = json_decode((string) $ok->getBody(), true);
        $this->assertSame('PHP Demo', $body['name']);

        $missingPurpose = $server->handle(
            (new ServerRequest('GET', new Uri('http', '', '', 'php-demo', 8088, '/.well-known/gatedock/metadata.json')))
                ->withHeader(
                    'X-GateDock-Assertion',
                    $keys->sign(JwtFactory::discoveryClaims(['gd_purpose' => ''])),
                ),
        );
        $this->assertSame(401, $missingPurpose->getStatusCode());
    }

    public function testHealthCallbackCanReturn503(): void
    {
        $server = new MetadataServer(
            MetadataBuilder::create('PHP Demo'),
            null,
            static fn (): string => 'database unavailable',
        );
        $response = $server->handle(new ServerRequest('GET', new Uri('http', '', '', 'php-demo', 8088, '/')));
        $this->assertSame(503, $response->getStatusCode());
    }
}
