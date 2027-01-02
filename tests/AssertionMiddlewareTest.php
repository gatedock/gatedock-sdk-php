<?php

declare(strict_types=1);

namespace GateDock\Tests;

use GateDock\Assertion\AssertionVerifier;
use GateDock\Config;
use GateDock\Http\ServerRequest;
use GateDock\Http\Uri;
use GateDock\Middleware\AssertionMiddleware;
use GateDock\Principal;
use GateDock\Tests\Support\JwtFactory;
use GateDock\Tests\Support\MockHttpClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class AssertionMiddlewareTest extends TestCase
{
    public function testValidAssertionAttachesPrincipal(): void
    {
        $keys = new JwtFactory('kid-current');
        $http = new MockHttpClient();
        $http->enqueueJson(JwtFactory::jwks([$keys]));
        $middleware = new AssertionMiddleware($this->verifier($http));

        $request = (new ServerRequest('GET', new Uri('http', '', '', 'php-demo', 8088, '/')))
            ->withHeader('X-GateDock-Assertion', $keys->sign(JwtFactory::userClaims()));

        $handler = new class () implements RequestHandlerInterface {
            public ?Principal $seen = null;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $principal = $request->getAttribute(AssertionMiddleware::ATTRIBUTE);
                $this->seen = $principal instanceof Principal ? $principal : null;

                return new Response(200);
            }
        };

        $response = $middleware->process($request, $handler);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertNotNull($handler->seen);
        $this->assertSame('alice', $handler->seen->username());
    }

    public function testMissingAssertionReturns401(): void
    {
        $http = new MockHttpClient();
        $middleware = new AssertionMiddleware($this->verifier($http));
        $request = new ServerRequest('GET', new Uri('http', '', '', 'php-demo', 8088, '/'));
        $handler = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };
        $response = $middleware->process($request, $handler);
        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('{"error":"unauthorized"}', (string) $response->getBody());
    }

    public function testInvalidAssertionReturns401(): void
    {
        $http = new MockHttpClient();
        $middleware = new AssertionMiddleware($this->verifier($http));
        $request = (new ServerRequest('GET', new Uri('http', '', '', 'php-demo', 8088, '/')))
            ->withHeader('X-GateDock-Assertion', 'not-a-jwt');
        $handler = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };
        $this->assertSame(401, $middleware->process($request, $handler)->getStatusCode());
    }

    public function testAllowAnonymousContinuesWithoutPrincipal(): void
    {
        $http = new MockHttpClient();
        $middleware = new AssertionMiddleware($this->verifier($http), true);
        $request = new ServerRequest('GET', new Uri('http', '', '', 'php-demo', 8088, '/'));
        $handler = new class () implements RequestHandlerInterface {
            public bool $called = false;
            public mixed $principal = 'unset';

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->called = true;
                $this->principal = $request->getAttribute(AssertionMiddleware::ATTRIBUTE);

                return new Response(204);
            }
        };
        $response = $middleware->process($request, $handler);
        $this->assertSame(204, $response->getStatusCode());
        $this->assertTrue($handler->called);
        $this->assertNull($handler->principal);
    }

    private function verifier(MockHttpClient $http): AssertionVerifier
    {
        return new AssertionVerifier(new Config(
            issuers: ['http://localhost:8080'],
            jwksUrl: 'http://gatedock:8080/.well-known/jwks.json',
            appId: 'php-demo',
            audiences: ['http://php-demo:8088'],
        ), $http);
    }
}
