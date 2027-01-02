<?php

declare(strict_types=1);

namespace GateDock\Http;

use Psr\Http\Message\StreamInterface;

/**
 * Shared PSR-7 header and body handling.
 *
 * @phpstan-require-implements \Psr\Http\Message\MessageInterface
 */
trait MessageTrait
{
    private string $protocol = '1.1';

    /** @var array<string, list<string>> */
    private array $headers = [];

    /** @var array<string, string> */
    private array $headerNames = [];

    private StreamInterface $body;

    public function getProtocolVersion(): string
    {
        return $this->protocol;
    }

    public function withProtocolVersion(string $version): self
    {
        $clone = clone $this;
        $clone->protocol = $version;

        return $clone;
    }

    public function getHeaders(): array
    {
        $out = [];
        foreach ($this->headers as $lower => $values) {
            $out[$this->headerNames[$lower]] = $values;
        }

        return $out;
    }

    public function hasHeader(string $name): bool
    {
        return isset($this->headers[strtolower($name)]);
    }

    public function getHeader(string $name): array
    {
        return $this->headers[strtolower($name)] ?? [];
    }

    public function getHeaderLine(string $name): string
    {
        return implode(', ', $this->getHeader($name));
    }

    public function withHeader(string $name, $value): self
    {
        $clone = clone $this;
        $lower = strtolower($name);
        $clone->headers[$lower] = array_values(is_array($value) ? $value : [$value]);
        $clone->headerNames[$lower] = $name;

        return $clone;
    }

    public function withAddedHeader(string $name, $value): self
    {
        $clone = clone $this;
        $lower = strtolower($name);
        $added = array_values(is_array($value) ? $value : [$value]);
        if (!isset($clone->headers[$lower])) {
            $clone->headers[$lower] = $added;
            $clone->headerNames[$lower] = $name;
        } else {
            $clone->headers[$lower] = array_merge($clone->headers[$lower], $added);
        }

        return $clone;
    }

    public function withoutHeader(string $name): self
    {
        $clone = clone $this;
        $lower = strtolower($name);
        unset($clone->headers[$lower], $clone->headerNames[$lower]);

        return $clone;
    }

    public function getBody(): StreamInterface
    {
        return $this->body;
    }

    public function withBody(StreamInterface $body): self
    {
        $clone = clone $this;
        $clone->body = $body;

        return $clone;
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    private function setHeaders(array $headers): void
    {
        foreach ($headers as $name => $value) {
            $lower = strtolower((string) $name);
            $this->headers[$lower] = array_values(is_array($value) ? $value : [$value]);
            $this->headerNames[$lower] = (string) $name;
        }
    }
}
