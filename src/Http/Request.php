<?php

declare(strict_types=1);

namespace GateDock\Http;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;

/**
 * Minimal PSR-7 request used by the built-in HTTP client.
 */
final class Request implements RequestInterface
{
    use MessageTrait;

    private ?string $requestTarget = null;

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(
        private string $method,
        private UriInterface $uri,
        array $headers = [],
        StreamInterface|string|null $body = null,
    ) {
        $this->setHeaders($headers);
        $this->body = $body instanceof StreamInterface ? $body : new Stream((string) $body);
        if (!$this->hasHeader('Host') && $uri->getHost() !== '') {
            $host = $uri->getHost();
            if ($uri->getPort() !== null) {
                $host .= ':' . $uri->getPort();
            }
            $this->headers['host'] = [$host];
            $this->headerNames['host'] = 'Host';
        }
    }

    public function getRequestTarget(): string
    {
        if ($this->requestTarget !== null) {
            return $this->requestTarget;
        }
        $target = $this->uri->getPath();
        if ($target === '') {
            $target = '/';
        }
        if ($this->uri->getQuery() !== '') {
            $target .= '?' . $this->uri->getQuery();
        }

        return $target;
    }

    public function withRequestTarget(string $requestTarget): RequestInterface
    {
        $clone = clone $this;
        $clone->requestTarget = $requestTarget;

        return $clone;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function withMethod(string $method): RequestInterface
    {
        $clone = clone $this;
        $clone->method = $method;

        return $clone;
    }

    public function getUri(): UriInterface
    {
        return $this->uri;
    }

    public function withUri(UriInterface $uri, bool $preserveHost = false): RequestInterface
    {
        $clone = clone $this;
        $clone->uri = $uri;
        if (!$preserveHost && $uri->getHost() !== '') {
            $host = $uri->getHost();
            if ($uri->getPort() !== null) {
                $host .= ':' . $uri->getPort();
            }
            $clone->headers['host'] = [$host];
            $clone->headerNames['host'] = 'Host';
        }

        return $clone;
    }
}
