<?php

declare(strict_types=1);

namespace GateDock\Assertion;

use GateDock\Config;
use GateDock\Exception\AssertionException;
use GateDock\Http\CurlClient;
use GateDock\Http\Request;
use GateDock\Http\Uri;
use GateDock\Principal;
use GateDock\Support\Base64Url;
use Psr\Http\Client\ClientInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Strict EdDSA verification of X-GateDock-Assertion JWTs.
 */
final class AssertionVerifier
{
    public const MODE_USER = 'user';
    public const MODE_DISCOVERY = 'discovery';

    /** @var list<string> */
    private array $issuers;
    /** @var list<string> */
    private array $audiences;
    private ClientInterface $http;
    private ?CacheInterface $cache;
    /** @var array<string, mixed>|null */
    private ?array $memoryJwks = null;
    private int $memoryFetchedAt = 0;
    private bool $refetched = false;

    public function __construct(
        private readonly Config $config,
        ?ClientInterface $http = null,
        ?CacheInterface $cache = null,
    ) {
        $this->config->requireIssuers();
        $this->issuers = $config->issuers;
        $this->audiences = $config->audiences;
        $this->http = $http ?? new CurlClient();
        $this->cache = $cache;
        if ($config->skipAudience) {
            $this->warnSkipAudience();
        }
    }

    public static function fromEnv(?ClientInterface $http = null, ?CacheInterface $cache = null): self
    {
        return new self(Config::fromEnv(), $http, $cache);
    }

    public function verify(?string $token, string $mode = self::MODE_USER): Principal
    {
        $claims = $this->verifyClaims($token, $mode);

        return Principal::fromClaims($claims);
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyClaims(?string $token, string $mode = self::MODE_USER): array
    {
        $token = is_string($token) ? trim($token) : '';
        if ($token === '') {
            throw new AssertionException('missing assertion');
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] === '' || $parts[1] === '') {
            throw new AssertionException('malformed assertion');
        }

        $header = $this->decodeJson($parts[0]);
        $alg = isset($header['alg']) && is_string($header['alg']) ? $header['alg'] : '';
        if ($alg !== 'EdDSA') {
            throw new AssertionException('unexpected alg');
        }
        if (isset($header['crit'])) {
            throw new AssertionException('unsupported crit');
        }
        $kid = isset($header['kid']) && is_string($header['kid']) ? $header['kid'] : '';

        $this->refetched = false;
        $key = $this->requirePublicKey($this->resolveKey($kid, false));
        $signingInput = $parts[0] . '.' . $parts[1];
        if ($parts[2] === '') {
            throw new AssertionException('invalid signature');
        }
        $signature = Base64Url::decode($parts[2]);
        if (strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new AssertionException('invalid signature');
        }
        if (!sodium_crypto_sign_verify_detached($signature, $signingInput, $key)) {
            if ($this->config->pinnedPublicKey === null && !$this->refetched) {
                $key = $this->requirePublicKey($this->resolveKey($kid, true));
                if (!sodium_crypto_sign_verify_detached($signature, $signingInput, $key)) {
                    throw new AssertionException('invalid signature');
                }
            } else {
                throw new AssertionException('invalid signature');
            }
        }

        $claims = $this->decodeJson($parts[1]);
        $this->assertRegisteredClaims($claims);
        $this->assertCaller($claims, $mode);

        return $claims;
    }

    /**
     * @param array<string, mixed>|null $server
     */
    public static function tokenFromServer(?array $server = null): string
    {
        $server ??= $_SERVER;
        $token = $server['HTTP_X_GATEDOCK_ASSERTION'] ?? '';

        return is_string($token) ? $token : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(string $b64): array
    {
        $json = Base64Url::decode($b64);
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw new AssertionException('malformed assertion');
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function assertRegisteredClaims(array $claims): void
    {
        $iss = isset($claims['iss']) && is_string($claims['iss']) ? $claims['iss'] : '';
        if ($iss === '' || !in_array($iss, $this->issuers, true)) {
            throw new AssertionException('untrusted issuer');
        }
        if (!$this->config->skipAudience && !$this->audienceMatches($claims['aud'] ?? null)) {
            throw new AssertionException('audience mismatch');
        }

        $now = time();
        $leeway = $this->config->leewaySeconds;
        if (!isset($claims['exp']) || !is_numeric($claims['exp'])) {
            throw new AssertionException('missing exp');
        }
        if ($now - $leeway >= (int) $claims['exp']) {
            throw new AssertionException('assertion expired');
        }
        if (isset($claims['nbf']) && is_numeric($claims['nbf']) && $now + $leeway < (int) $claims['nbf']) {
            throw new AssertionException('assertion not yet valid');
        }
        if (isset($claims['iat']) && is_numeric($claims['iat']) && $now + $leeway < (int) $claims['iat']) {
            throw new AssertionException('assertion issued in the future');
        }
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function assertCaller(array $claims, string $mode): void
    {
        $caller = isset($claims['gd_caller_type']) && is_string($claims['gd_caller_type']) ? $claims['gd_caller_type'] : '';
        if ($mode === self::MODE_DISCOVERY) {
            if ($caller !== 'gateway') {
                throw new AssertionException('discovery requires gateway assertion');
            }
            $purpose = isset($claims['gd_purpose']) && is_string($claims['gd_purpose']) ? $claims['gd_purpose'] : '';
            if ($purpose !== 'discovery') {
                throw new AssertionException('discovery requires gd_purpose=discovery');
            }

            return;
        }
        if ($caller === '' || $caller === 'gateway') {
            throw new AssertionException('user assertion required');
        }
    }

    private function resolveKey(string $kid, bool $forceRefresh): string
    {
        $pinned = $this->config->pinnedPublicKey;
        if ($pinned !== null && $pinned !== '') {
            return Jwks::pinnedKey($pinned);
        }

        $keys = Jwks::keys($this->loadJwks($forceRefresh));
        if ($kid !== '' && !isset($keys[$kid]) && !$forceRefresh && !$this->refetched) {
            $this->refetched = true;
            $keys = Jwks::keys($this->loadJwks(true));
        }
        if ($kid !== '') {
            if (!isset($keys[$kid])) {
                throw new AssertionException('unknown kid');
            }

            return $keys[$kid];
        }
        $first = reset($keys);
        if (!is_string($first)) {
            throw new AssertionException('empty jwks');
        }

        return $first;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadJwks(bool $forceRefresh): array
    {
        $ttl = $this->config->jwksCacheTtl;
        if (!$forceRefresh) {
            if ($this->cache !== null) {
                $cached = $this->cache->get($this->cacheKey());
                if (is_array($cached)) {
                    return $cached;
                }
            } elseif ($this->memoryJwks !== null && (time() - $this->memoryFetchedAt) < $ttl) {
                return $this->memoryJwks;
            }
        }

        $url = $this->config->jwksUrl;
        if ($url === null || $url === '') {
            throw new AssertionException('jwks url missing');
        }
        $response = $this->http->sendRequest(new Request('GET', Uri::fromString($url), [
            'Accept' => 'application/json',
        ]));
        if ($response->getStatusCode() !== 200) {
            throw new AssertionException('jwks fetch failed');
        }
        $decoded = json_decode((string) $response->getBody(), true);
        if (!is_array($decoded)) {
            throw new AssertionException('invalid jwks');
        }
        $this->memoryJwks = $decoded;
        $this->memoryFetchedAt = time();
        if ($this->cache !== null) {
            $this->cache->set($this->cacheKey(), $decoded, $ttl);
        }

        return $decoded;
    }

    private function cacheKey(): string
    {
        return 'gatedock.jwks.' . sha1((string) $this->config->jwksUrl);
    }

    private function audienceMatches(mixed $aud): bool
    {
        $values = [];
        if (is_string($aud) && $aud !== '') {
            $values[] = $aud;
        } elseif (is_array($aud)) {
            foreach ($aud as $item) {
                if (is_string($item) && $item !== '') {
                    $values[] = $item;
                }
            }
        }
        if ($values === []) {
            return false;
        }
        foreach ($values as $value) {
            if ($this->config->appId !== '' && hash_equals($this->config->appId, $value)) {
                return true;
            }
            $normalizedValue = self::normalizeAudience($value);
            foreach ($this->audiences as $configured) {
                if (hash_equals($configured, $value) || hash_equals(self::normalizeAudience($configured), $normalizedValue)) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function normalizeAudience(string $value): string
    {
        $value = trim($value);
        $parts = parse_url($value);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return $value;
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? null;
        $default = ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80);
        $authority = $host;
        if ($port !== null && !$default) {
            $authority .= ':' . $port;
        }
        $path = $parts['path'] ?? '';
        if ($path === '/') {
            $path = '';
        } elseif (str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        return $scheme . '://' . $authority . $path;
    }

    /**
     * @return non-empty-string
     */
    private function requirePublicKey(string $key): string
    {
        if (strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new AssertionException('invalid public key');
        }

        return $key;
    }

    private function warnSkipAudience(): void
    {
        $msg = 'WARNING: GATEDOCK_SKIP_AUDIENCE=1; assertion aud is not checked. '
            . 'This is safe only when the app is reachable solely by the Gateway.';
        error_log($msg);
    }
}
