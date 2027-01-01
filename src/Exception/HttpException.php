<?php

declare(strict_types=1);

namespace GateDock\Exception;

/**
 * A Gateway or Docked App HTTP call failed.
 */
final class HttpException extends GateDockException
{
    public function __construct(
        string $message,
        private readonly int $statusCode = 0,
        private readonly string $responseBody = '',
    ) {
        parent::__construct($message);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function responseBody(): string
    {
        return $this->responseBody;
    }
}
