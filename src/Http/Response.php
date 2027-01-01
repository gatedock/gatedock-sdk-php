<?php

declare(strict_types=1);

namespace GateDock\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Minimal PSR-7 response.
 */
final class Response implements ResponseInterface
{
    use MessageTrait;

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(
        private int $status = 200,
        array $headers = [],
        StreamInterface|string|null $body = null,
        private string $reason = '',
    ) {
        $this->setHeaders($headers);
        $this->body = $body instanceof StreamInterface ? $body : new Stream((string) $body);
        if ($this->reason === '') {
            $this->reason = self::reasonPhrase($status);
        }
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new self($status, ['Content-Type' => 'application/json'], $encoded);
    }

    public function getStatusCode(): int
    {
        return $this->status;
    }

    public function withStatus(int $code, string $reasonPhrase = ''): ResponseInterface
    {
        $clone = clone $this;
        $clone->status = $code;
        $clone->reason = $reasonPhrase !== '' ? $reasonPhrase : self::reasonPhrase($code);

        return $clone;
    }

    public function getReasonPhrase(): string
    {
        return $this->reason;
    }

    private static function reasonPhrase(int $status): string
    {
        return match ($status) {
            200 => 'OK',
            201 => 'Created',
            204 => 'No Content',
            304 => 'Not Modified',
            400 => 'Bad Request',
            401 => 'Unauthorized',
            403 => 'Forbidden',
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            500 => 'Internal Server Error',
            503 => 'Service Unavailable',
            default => '',
        };
    }
}
