<?php

declare(strict_types=1);

namespace GateDock\Client;

use GateDock\Config;
use GateDock\Credentials\Credentials;
use GateDock\Exception\ConfigurationException;
use GateDock\Exception\HttpException;
use GateDock\Http\CurlClient;
use GateDock\Http\Psr17Factory;
use GateDock\Http\Uri;
use GateDock\Principal;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * PSR-18 client for the Gateway and Docked Apps mounted at /apps/<id>/...
 */
final class GatewayClient
{
    private ClientInterface $http;
    private RequestFactoryInterface $requests;
    private StreamFactoryInterface $streams;
    private string $baseUrl;
    private Credentials $credentials;

    public function __construct(
        string $gatewayUrl,
        Credentials $credentials,
        ?ClientInterface $http = null,
        ?RequestFactoryInterface $requests = null,
        ?StreamFactoryInterface $streams = null,
        private readonly string $appBasePath = '',
    ) {
        $gatewayUrl = rtrim($gatewayUrl, '/');
        if ($gatewayUrl === '') {
            throw new ConfigurationException('GATEDOCK_URL is required');
        }
        $this->baseUrl = $gatewayUrl;
        $this->credentials = $credentials;
        $factory = new Psr17Factory();
        $this->http = $http ?? new CurlClient();
        $this->requests = $requests ?? $factory;
        $this->streams = $streams ?? $factory;
    }

    public static function fromConfig(
        Config $config,
        ?ClientInterface $http = null,
    ): self {
        $config->requireGateway();
        /** @var Credentials $credentials */
        $credentials = $config->credentials;

        return new self($config->gatewayUrl, $credentials, $http);
    }

    public function gatewayUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Client scoped to one Docked App: {gateway}/apps/{id}.
     */
    public function app(string $appId): self
    {
        $appId = trim($appId, '/');
        if ($appId === '') {
            throw new ConfigurationException('app id is required');
        }

        return new self(
            $this->baseUrl,
            $this->credentials,
            $this->http,
            $this->requests,
            $this->streams,
            '/apps/' . $appId,
        );
    }

    /**
     * @param array{
     *     headers?: array<string, string>,
     *     query?: array<string, scalar>,
     *     json?: mixed,
     *     body?: string,
     *     onBehalfOf?: string
     * } $options
     */
    public function call(string $method, string $path, array $options = []): ResponseInterface
    {
        $url = $this->resolveUrl($path, $options['query'] ?? []);
        $request = $this->requests->createRequest(strtoupper($method), $url);
        $request = $request->withHeader('Authorization', 'Bearer ' . $this->credentials->token());
        $request = $request->withHeader('Accept', 'application/json');
        if (isset($options['onBehalfOf']) && is_string($options['onBehalfOf']) && $options['onBehalfOf'] !== '') {
            $request = $request->withHeader('X-GateDock-On-Behalf-Of', $options['onBehalfOf']);
        }
        foreach ($options['headers'] ?? [] as $name => $value) {
            $request = $request->withHeader((string) $name, (string) $value);
        }
        if (array_key_exists('json', $options)) {
            $encoded = json_encode($options['json'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streams->createStream($encoded));
        } elseif (isset($options['body']) && is_string($options['body'])) {
            $request = $request->withBody($this->streams->createStream($options['body']));
        }

        return $this->http->sendRequest($request);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function callJson(string $method, string $path, array $options = []): array
    {
        $response = $this->call($method, $path, $options);
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();
        if ($status < 200 || $status >= 300) {
            throw new HttpException('Gateway request failed with HTTP ' . $status, $status, $body);
        }
        if ($body === '') {
            return [];
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new HttpException('Gateway response is not JSON', $status, $body);
        }

        return $decoded;
    }

    /**
     * POST /api/iam/check. The assertion does not carry grants.
     *
     * Querying another principal requires /IAM/Directory/Read on the app token.
     */
    public function check(string $path, ?string $userId = null): bool
    {
        $payload = ['path' => $path];
        if ($userId !== null && $userId !== '') {
            $payload['userId'] = $userId;
        }
        $result = $this->callJson('POST', '/api/iam/check', ['json' => $payload]);

        return (bool) ($result['allowed'] ?? false);
    }

    public function allows(Principal $principal, string $path): bool
    {
        $userId = $principal->id() !== '' ? $principal->id() : 'me';

        return $this->check($path, $userId);
    }

    /**
     * GET /api/iam/users/{userId}/grants and attach the paths to the principal.
     */
    public function loadGrants(Principal $principal): Principal
    {
        $userId = $principal->id() !== '' ? rawurlencode($principal->id()) : 'me';
        $response = $this->call('GET', '/api/iam/users/' . $userId . '/grants');
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();
        if ($status < 200 || $status >= 300) {
            throw new HttpException('Gateway request failed with HTTP ' . $status, $status, $body);
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new HttpException('Gateway response is not JSON', $status, $body);
        }
        $paths = [];
        foreach ($decoded as $grant) {
            if (is_array($grant) && isset($grant['path']) && is_string($grant['path']) && $grant['path'] !== '') {
                $paths[] = $grant['path'];
            } elseif (is_string($grant) && $grant !== '') {
                $paths[] = $grant;
            }
        }

        return $principal->withGrants($paths);
    }

    /**
     * @param array<string, scalar> $query
     */
    private function resolveUrl(string $path, array $query): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $url = $path;
        } else {
            $prefix = $this->appBasePath;
            if ($path === '') {
                $path = '/';
            }
            if (!str_starts_with($path, '/')) {
                $path = '/' . $path;
            }
            if ($prefix !== '' && !str_starts_with($path, '/apps/')) {
                $url = $this->baseUrl . $prefix . ($path === '/' ? '/' : $path);
            } else {
                $url = $this->baseUrl . $path;
            }
        }
        if ($query !== []) {
            $uri = Uri::fromString($url);
            $existing = $uri->getQuery();
            $built = http_build_query($query);
            $url = (string) $uri->withQuery($existing === '' ? $built : $existing . '&' . $built);
        }

        return $url;
    }
}
