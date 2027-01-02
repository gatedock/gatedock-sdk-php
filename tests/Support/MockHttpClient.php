<?php

declare(strict_types=1);

namespace GateDock\Tests\Support;

use GateDock\Http\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class MockHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<callable(RequestInterface): ResponseInterface|ResponseInterface> */
    private array $queue = [];

    public function enqueue(ResponseInterface|callable $response): void
    {
        $this->queue[] = $response;
    }

    /**
     * @param array<string, mixed> $json
     */
    public function enqueueJson(array $json, int $status = 200): void
    {
        $this->enqueue(Response::json($json, $status));
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        if ($this->queue === []) {
            throw new \RuntimeException('unexpected HTTP request: ' . $request->getMethod() . ' ' . $request->getUri());
        }
        $next = array_shift($this->queue);
        if (is_callable($next)) {
            return $next($request);
        }

        return $next;
    }
}
