<?php

declare(strict_types=1);

namespace GateDock\Tests;

use GateDock\Client\GatewayClient;
use GateDock\Credentials\StaticToken;
use GateDock\Http\Response;
use GateDock\Principal;
use GateDock\Tests\Support\MockHttpClient;
use PHPUnit\Framework\TestCase;

final class GatewayClientTest extends TestCase
{
    public function testCheckPostsIamPath(): void
    {
        $http = new MockHttpClient();
        $http->enqueueJson(['allowed' => true]);
        $client = new GatewayClient('http://localhost:8080', new StaticToken('gd_test_token'), $http);
        $principal = Principal::fromClaims(['sub' => 'usr_alice', 'gd_caller_type' => 'user']);

        $this->assertTrue($client->allows($principal, '/Accounting/800101'));
        $request = $http->requests[0];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('http://localhost:8080/api/iam/check', (string) $request->getUri());
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('usr_alice', $body['userId']);
        $this->assertSame('/Accounting/800101', $body['path']);
    }

    public function testLoadGrantsAttachesPaths(): void
    {
        $http = new MockHttpClient();
        $http->enqueue(Response::json([
            ['path' => '/Accounting/*', 'inherited' => false],
            ['path' => '/Routes/php-demo', 'inherited' => true],
        ]));
        $client = new GatewayClient('http://localhost:8080', new StaticToken('gd_test_token'), $http);
        $principal = Principal::fromClaims(['sub' => 'usr_alice', 'gd_caller_type' => 'user']);
        $loaded = $client->loadGrants($principal);
        $this->assertTrue($loaded->can('/Accounting/800101'));
        $this->assertSame(
            'http://localhost:8080/api/iam/users/usr_alice/grants',
            (string) $http->requests[0]->getUri(),
        );
    }

    public function testAnonymousPrincipalUsesMeForChecks(): void
    {
        $http = new MockHttpClient();
        $http->enqueueJson(['allowed' => true]);
        $client = new GatewayClient('http://localhost:8080', new StaticToken('gd_test_token'), $http);
        $principal = Principal::fromClaims([
            'preferred_username' => 'anonymous',
            'gd_caller_type' => 'anonymous',
            'gd_principal_type' => 'anonymous',
            'gd_authenticated' => false,
            'jti' => 'anon-1',
        ]);

        $this->assertSame('', $principal->id());
        $this->assertTrue($client->allows($principal, '/Routes/php-demo'));
        $body = json_decode((string) $http->requests[0]->getBody(), true);
        $this->assertSame('me', $body['userId']);
    }
}
