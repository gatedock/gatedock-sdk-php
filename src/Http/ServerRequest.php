<?php

declare(strict_types=1);

namespace GateDock\Http;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Message\UriInterface;

/**
 * Minimal PSR-7 server request built from PHP globals.
 */
final class ServerRequest implements ServerRequestInterface
{
    use MessageTrait;

    /** @var array<string, mixed> */
    private array $attributes = [];

    /**
     * @param array<string, mixed> $serverParams
     * @param array<string, mixed> $cookieParams
     * @param array<string, mixed> $queryParams
     * @param array<string|int, mixed>|object|null $parsedBody
     * @param array<string, UploadedFileInterface> $uploadedFiles
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(
        private string $method,
        private UriInterface $uri,
        array $headers = [],
        StreamInterface|string|null $body = null,
        private array $serverParams = [],
        private array $cookieParams = [],
        private array $queryParams = [],
        private array|object|null $parsedBody = null,
        private array $uploadedFiles = [],
    ) {
        $this->setHeaders($headers);
        $this->body = $body instanceof StreamInterface ? $body : new Stream((string) $body);
    }

    /**
     * @param array<string, mixed>|null $server
     */
    public static function fromGlobals(?array $server = null): self
    {
        $server ??= $_SERVER;
        $method = isset($server['REQUEST_METHOD']) && is_string($server['REQUEST_METHOD'])
            ? $server['REQUEST_METHOD']
            : 'GET';
        $uri = self::uriFromServer($server);
        $headers = self::headersFromServer($server);
        $body = file_get_contents('php://input');
        if ($body === false) {
            $body = '';
        }

        return new self(
            $method,
            $uri,
            $headers,
            $body,
            $server,
            $_COOKIE,
            $_GET,
            $_POST,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getServerParams(): array
    {
        return $this->serverParams;
    }

    /**
     * @return array<string, mixed>
     */
    public function getCookieParams(): array
    {
        return $this->cookieParams;
    }

    /**
     * @param array<string, mixed> $cookies
     */
    public function withCookieParams(array $cookies): ServerRequestInterface
    {
        $clone = clone $this;
        $clone->cookieParams = $cookies;

        return $clone;
    }

    /**
     * @return array<string, mixed>
     */
    public function getQueryParams(): array
    {
        return $this->queryParams;
    }

    /**
     * @param array<string, mixed> $query
     */
    public function withQueryParams(array $query): ServerRequestInterface
    {
        $clone = clone $this;
        $clone->queryParams = $query;

        return $clone;
    }

    /**
     * @return array<string, UploadedFileInterface>
     */
    public function getUploadedFiles(): array
    {
        return $this->uploadedFiles;
    }

    /**
     * @param array<string, UploadedFileInterface> $uploadedFiles
     */
    public function withUploadedFiles(array $uploadedFiles): ServerRequestInterface
    {
        $clone = clone $this;
        $clone->uploadedFiles = $uploadedFiles;

        return $clone;
    }

    /**
     * @return array<string|int, mixed>|object|null
     */
    public function getParsedBody(): array|object|null
    {
        return $this->parsedBody;
    }

    /**
     * @param array<string|int, mixed>|object|null $data
     */
    public function withParsedBody($data): ServerRequestInterface
    {
        if ($data !== null && !is_array($data) && !is_object($data)) {
            throw new \InvalidArgumentException('parsed body must be an array, object, or null');
        }
        $clone = clone $this;
        $clone->parsedBody = $data;

        return $clone;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    public function getAttribute(string $name, mixed $default = null): mixed
    {
        return array_key_exists($name, $this->attributes) ? $this->attributes[$name] : $default;
    }

    public function withAttribute(string $name, mixed $value): ServerRequestInterface
    {
        $clone = clone $this;
        $clone->attributes[$name] = $value;

        return $clone;
    }

    public function withoutAttribute(string $name): ServerRequestInterface
    {
        $clone = clone $this;
        unset($clone->attributes[$name]);

        return $clone;
    }

    public function getRequestTarget(): string
    {
        $target = $this->uri->getPath();
        if ($target === '') {
            $target = '/';
        }
        if ($this->uri->getQuery() !== '') {
            $target .= '?' . $this->uri->getQuery();
        }

        return $target;
    }

    public function withRequestTarget(string $requestTarget): self
    {
        return $this;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function withMethod(string $method): self
    {
        $clone = clone $this;
        $clone->method = $method;

        return $clone;
    }

    public function getUri(): UriInterface
    {
        return $this->uri;
    }

    public function withUri(UriInterface $uri, bool $preserveHost = false): self
    {
        $clone = clone $this;
        $clone->uri = $uri;

        return $clone;
    }

    /**
     * @param array<string, mixed> $server
     */
    private static function uriFromServer(array $server): Uri
    {
        $https = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off')
            || ((string) ($server['SERVER_PORT'] ?? '') === '443');
        $scheme = $https ? 'https' : 'http';
        $hostHeader = isset($server['HTTP_HOST']) && is_string($server['HTTP_HOST'])
            ? $server['HTTP_HOST']
            : (isset($server['SERVER_NAME']) && is_string($server['SERVER_NAME']) ? $server['SERVER_NAME'] : 'localhost');
        $host = $hostHeader;
        $port = null;
        if (str_contains($hostHeader, ':') && !str_starts_with($hostHeader, '[')) {
            [$host, $portStr] = explode(':', $hostHeader, 2);
            $port = (int) $portStr;
        }
        $requestUri = isset($server['REQUEST_URI']) && is_string($server['REQUEST_URI']) ? $server['REQUEST_URI'] : '/';
        $path = parse_url($requestUri, PHP_URL_PATH);
        $query = parse_url($requestUri, PHP_URL_QUERY);

        return new Uri(
            $scheme,
            '',
            '',
            strtolower($host),
            $port,
            is_string($path) && $path !== '' ? $path : '/',
            is_string($query) ? $query : '',
        );
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private static function headersFromServer(array $server): array
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$name] = $value;
            }
        }
        if (isset($server['CONTENT_TYPE']) && is_string($server['CONTENT_TYPE'])) {
            $headers['Content-Type'] = $server['CONTENT_TYPE'];
        }
        if (isset($server['CONTENT_LENGTH']) && is_string($server['CONTENT_LENGTH'])) {
            $headers['Content-Length'] = $server['CONTENT_LENGTH'];
        }

        return $headers;
    }
}
