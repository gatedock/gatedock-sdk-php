<?php

declare(strict_types=1);

namespace GateDock\Tests;

use GateDock\Config;
use GateDock\Exception\AssertionException;
use GateDock\GateDock;
use GateDock\Tests\Support\JwtFactory;
use GateDock\Tests\Support\MockHttpClient;
use PHPUnit\Framework\TestCase;

final class GateDockFromGlobalsTest extends TestCase
{
    public function testFromGlobalsReadsAssertionHeader(): void
    {
        $keys = new JwtFactory('kid-current');
        $http = new MockHttpClient();
        $http->enqueueJson(JwtFactory::jwks([$keys]));
        $config = new Config(
            issuers: ['http://localhost:8080'],
            jwksUrl: 'http://gatedock:8080/.well-known/jwks.json',
            appId: 'php-demo',
        );
        $gd = GateDock::fromGlobals([
            'HTTP_X_GATEDOCK_ASSERTION' => $keys->sign(JwtFactory::userClaims()),
        ], $config, $http);

        $principal = $gd->principal();
        $this->assertNotNull($principal);
        $this->assertSame('alice', $principal->username());
    }

    public function testFromGlobalsRejectsMissingAssertion(): void
    {
        $http = new MockHttpClient();
        $config = new Config(
            issuers: ['http://localhost:8080'],
            jwksUrl: 'http://gatedock:8080/.well-known/jwks.json',
            appId: 'php-demo',
        );
        $gd = GateDock::fromGlobals([], $config, $http);
        $this->expectException(AssertionException::class);
        $gd->principal();
    }
}
