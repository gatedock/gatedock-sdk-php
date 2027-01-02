<?php

declare(strict_types=1);

namespace GateDock\Tests;

use GateDock\Assertion\AssertionVerifier;
use GateDock\Cache\MemoryCache;
use GateDock\Config;
use GateDock\Exception\AssertionException;
use GateDock\Tests\Support\JwtFactory;
use GateDock\Tests\Support\MockHttpClient;
use PHPUnit\Framework\TestCase;

final class AssertionVerifierTest extends TestCase
{
    private JwtFactory $keys;
    private MockHttpClient $http;

    protected function setUp(): void
    {
        $this->keys = new JwtFactory('kid-current');
        $this->http = new MockHttpClient();
    }

    public function testValidUserAssertion(): void
    {
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $principal = $this->verifier()->verify($this->keys->sign(JwtFactory::userClaims()));
        $this->assertSame('usr_alice', $principal->id());
        $this->assertSame('alice', $principal->username());
        $this->assertSame('Alice', $principal->displayName());
        $this->assertSame('user', $principal->callerType());
        $this->assertSame('user', $principal->type());
        $this->assertSame('alice@example.test', $principal->email());
        $this->assertTrue($principal->authenticated());
        $this->assertSame('req-1', $principal->requestId());
        $this->assertSame('req-1', $principal->claims()['jti']);
        $this->assertArrayNotHasKey('uid', $principal->claims());
        $this->assertArrayNotHasKey('username', $principal->claims());
        $this->assertArrayNotHasKey('request_id', $principal->claims());
        $this->assertArrayNotHasKey('caller_type', $principal->claims());
    }

    public function testAnonymousAssertionOmitsSubAndEmail(): void
    {
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $principal = $this->verifier()->verify($this->keys->sign(JwtFactory::anonymousClaims()));
        $this->assertSame('', $principal->id());
        $this->assertSame('anonymous', $principal->username());
        $this->assertSame('Anonymous', $principal->displayName());
        $this->assertSame('', $principal->email());
        $this->assertSame('anonymous', $principal->callerType());
        $this->assertSame('anonymous', $principal->type());
        $this->assertFalse($principal->authenticated());
        $this->assertSame('anon-1', $principal->requestId());
        $this->assertArrayNotHasKey('sub', $principal->claims());
        $this->assertArrayNotHasKey('email', $principal->claims());
    }

    public function testMissingEmailClaimMapsToEmptyString(): void
    {
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $claims = JwtFactory::userClaims();
        unset($claims['email']);
        $principal = $this->verifier()->verify($this->keys->sign($claims));
        $this->assertSame('usr_alice', $principal->id());
        $this->assertSame('', $principal->email());
    }

    public function testLegacyClaimNamesAreNotAccepted(): void
    {
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('user assertion required');
        $this->verifier()->verify($this->keys->sign([
            'iss' => 'http://localhost:8080',
            'aud' => ['php-demo', 'http://php-demo:8088'],
            'iat' => time(),
            'exp' => time() + 60,
            'jti' => 'req-legacy',
            'uid' => 'usr_alice',
            'username' => 'alice',
            'caller_type' => 'user',
            'principal_type' => 'user',
            'authenticated' => true,
            'request_id' => 'req-legacy',
        ]));
    }

    public function testExpiredAssertionRejected(): void
    {
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $this->expectException(AssertionException::class);
        $this->verifier()->verify($this->keys->sign(JwtFactory::userClaims([
            'iat' => time() - 120,
            'exp' => time() - 30,
        ])));
    }

    public function testWrongAudienceRejected(): void
    {
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $this->expectException(AssertionException::class);
        $this->verifier()->verify($this->keys->sign(JwtFactory::userClaims([
            'aud' => ['other-app', 'http://other.internal'],
        ])));
    }

    public function testAlgNoneRejected(): void
    {
        $token = JwtFactory::unsigned(
            ['alg' => 'none', 'typ' => 'JWT', 'kid' => $this->keys->kid],
            JwtFactory::userClaims(),
        );
        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('unexpected alg');
        $this->verifier()->verify($token);
    }

    public function testAlgHs256Rejected(): void
    {
        $token = JwtFactory::unsigned(
            ['alg' => 'HS256', 'typ' => 'JWT', 'kid' => $this->keys->kid],
            JwtFactory::userClaims(),
            'not-a-real-hmac',
        );
        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('unexpected alg');
        $this->verifier()->verify($token);
    }

    public function testUnknownKidRefetchesJwksOnce(): void
    {
        $rotated = new JwtFactory('kid-next');
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys, $rotated]));

        $cache = new MemoryCache();
        $verifier = $this->verifier($cache);
        $verifier->verify($this->keys->sign(JwtFactory::userClaims()));
        $this->assertCount(1, $this->http->requests);

        $principal = $verifier->verify($rotated->sign(JwtFactory::userClaims()));
        $this->assertSame('alice', $principal->username());
        $this->assertCount(2, $this->http->requests);
    }

    public function testKeyRotationAcceptsPreviousAndCurrent(): void
    {
        $previous = new JwtFactory('kid-previous');
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys, $previous]));
        $verifier = $this->verifier();

        $this->assertSame('alice', $verifier->verify($this->keys->sign(JwtFactory::userClaims()))->username());
        $this->assertSame('alice', $verifier->verify($previous->sign(JwtFactory::userClaims()))->username());
        $this->assertCount(1, $this->http->requests);
    }

    public function testDiscoveryRequiresGatewayCaller(): void
    {
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $verifier = $this->verifier();
        $claims = $verifier->verifyClaims(
            $this->keys->sign(JwtFactory::discoveryClaims()),
            AssertionVerifier::MODE_DISCOVERY,
        );
        $this->assertSame('gateway', $claims['gd_caller_type']);
        $this->assertSame('discovery', $claims['gd_purpose']);
        $this->assertArrayNotHasKey('sub', $claims);

        $this->expectException(AssertionException::class);
        $verifier->verify(
            $this->keys->sign(JwtFactory::userClaims()),
            AssertionVerifier::MODE_DISCOVERY,
        );
    }

    public function testDiscoveryRequiresPurpose(): void
    {
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('discovery requires gd_purpose=discovery');
        $this->verifier()->verify(
            $this->keys->sign(JwtFactory::discoveryClaims(['gd_purpose' => ''])),
            AssertionVerifier::MODE_DISCOVERY,
        );
    }

    public function testWrongIssuerRejected(): void
    {
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $this->expectException(AssertionException::class);
        $this->verifier()->verify($this->keys->sign(JwtFactory::userClaims([
            'iss' => 'http://evil.example',
        ])));
    }

    public function testNbfInTheFutureRejected(): void
    {
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $this->expectException(AssertionException::class);
        $this->verifier()->verify($this->keys->sign(JwtFactory::userClaims([
            'nbf' => time() + 120,
        ])));
    }

    public function testAudienceMatchedByNormalizedUrl(): void
    {
        $this->http->enqueueJson(JwtFactory::jwks([$this->keys]));
        $config = new Config(
            issuers: ['http://localhost:8080'],
            jwksUrl: 'http://gatedock:8080/.well-known/jwks.json',
            appId: '',
            audiences: ['http://php-demo:8088'],
        );
        $verifier = new AssertionVerifier($config, $this->http);
        $principal = $verifier->verify($this->keys->sign(JwtFactory::userClaims([
            'aud' => ['HTTP://PHP-DEMO:8088/'],
        ])));
        $this->assertSame('alice', $principal->username());
    }

    private function verifier(?MemoryCache $cache = null): AssertionVerifier
    {
        $config = new Config(
            gatewayUrl: 'http://localhost:8080',
            issuers: ['http://localhost:8080'],
            jwksUrl: 'http://gatedock:8080/.well-known/jwks.json',
            appId: 'php-demo',
            audiences: ['http://php-demo:8088'],
        );

        return new AssertionVerifier($config, $this->http, $cache);
    }
}
