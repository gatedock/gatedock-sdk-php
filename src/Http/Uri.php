<?php

declare(strict_types=1);

namespace GateDock\Http;

use Psr\Http\Message\UriInterface;

/**
 * Minimal PSR-7 URI.
 */
final class Uri implements UriInterface
{
    public function __construct(
        private readonly string $scheme = '',
        private readonly string $user = '',
        private readonly string $password = '',
        private readonly string $host = '',
        private readonly ?int $port = null,
        private readonly string $path = '',
        private readonly string $query = '',
        private readonly string $fragment = '',
    ) {
    }

    public static function fromString(string $uri): self
    {
        $parts = parse_url($uri);
        if ($parts === false) {
            throw new \InvalidArgumentException('invalid URI');
        }
        $user = isset($parts['user']) ? rawurldecode($parts['user']) : '';
        $password = isset($parts['pass']) ? rawurldecode($parts['pass']) : '';

        return new self(
            isset($parts['scheme']) ? strtolower($parts['scheme']) : '',
            $user,
            $password,
            isset($parts['host']) ? strtolower($parts['host']) : '',
            $parts['port'] ?? null,
            $parts['path'] ?? '',
            $parts['query'] ?? '',
            $parts['fragment'] ?? '',
        );
    }

    public function getScheme(): string
    {
        return $this->scheme;
    }

    public function getAuthority(): string
    {
        $authority = $this->host;
        if ($this->user !== '') {
            $authority = rawurlencode($this->user);
            if ($this->password !== '') {
                $authority .= ':' . rawurlencode($this->password);
            }
            $authority .= '@' . $this->host;
        }
        if ($this->port !== null && !$this->isDefaultPort()) {
            $authority .= ':' . $this->port;
        }

        return $authority;
    }

    public function getUserInfo(): string
    {
        if ($this->user === '') {
            return '';
        }
        $info = rawurlencode($this->user);
        if ($this->password !== '') {
            $info .= ':' . rawurlencode($this->password);
        }

        return $info;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPort(): ?int
    {
        if ($this->port === null || $this->isDefaultPort()) {
            return null;
        }

        return $this->port;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getQuery(): string
    {
        return $this->query;
    }

    public function getFragment(): string
    {
        return $this->fragment;
    }

    public function withScheme(string $scheme): UriInterface
    {
        return $this->copy(scheme: strtolower($scheme));
    }

    public function withUserInfo(string $user, ?string $password = null): UriInterface
    {
        return $this->copy(user: $user, password: $password ?? '');
    }

    public function withHost(string $host): UriInterface
    {
        return $this->copy(host: strtolower($host));
    }

    public function withPort(?int $port): UriInterface
    {
        return $this->copy(port: $port, portSet: true);
    }

    public function withPath(string $path): UriInterface
    {
        return $this->copy(path: $path);
    }

    public function withQuery(string $query): UriInterface
    {
        return $this->copy(query: ltrim($query, '?'));
    }

    public function withFragment(string $fragment): UriInterface
    {
        return $this->copy(fragment: ltrim($fragment, '#'));
    }

    public function __toString(): string
    {
        $uri = '';
        if ($this->scheme !== '') {
            $uri .= $this->scheme . ':';
        }
        $authority = $this->getAuthority();
        if ($authority !== '') {
            $uri .= '//' . $authority;
        }
        $path = $this->path;
        if ($authority !== '' && $path !== '' && $path[0] !== '/') {
            $path = '/' . $path;
        }
        $uri .= $path;
        if ($this->query !== '') {
            $uri .= '?' . $this->query;
        }
        if ($this->fragment !== '') {
            $uri .= '#' . $this->fragment;
        }

        return $uri;
    }

    private function isDefaultPort(): bool
    {
        return ($this->scheme === 'http' && $this->port === 80)
            || ($this->scheme === 'https' && $this->port === 443);
    }

    private function copy(
        ?string $scheme = null,
        ?string $user = null,
        ?string $password = null,
        ?string $host = null,
        ?int $port = null,
        bool $portSet = false,
        ?string $path = null,
        ?string $query = null,
        ?string $fragment = null,
    ): self {
        return new self(
            $scheme ?? $this->scheme,
            $user ?? $this->user,
            $password ?? $this->password,
            $host ?? $this->host,
            $portSet ? $port : $this->port,
            $path ?? $this->path,
            $query ?? $this->query,
            $fragment ?? $this->fragment,
        );
    }
}
