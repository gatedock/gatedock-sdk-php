<?php

declare(strict_types=1);

namespace GateDock\Middleware;

use GateDock\Assertion\AssertionVerifier;
use GateDock\Exception\AssertionException;
use GateDock\Http\Response;
use GateDock\Principal;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * PSR-15 middleware that verifies X-GateDock-Assertion and attaches Principal.
 */
final class AssertionMiddleware implements MiddlewareInterface
{
    public const ATTRIBUTE = 'gatedock.principal';

    public function __construct(
        private readonly AssertionVerifier $verifier,
        private readonly bool $allowAnonymous = false,
        private readonly ?ResponseFactoryInterface $responseFactory = null,
        private readonly string $mode = AssertionVerifier::MODE_USER,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $token = $request->getHeaderLine('X-GateDock-Assertion');
        if ($token === '') {
            if ($this->allowAnonymous) {
                return $handler->handle($request);
            }

            return $this->unauthorized();
        }

        try {
            $principal = $this->verifier->verify($token, $this->mode);
        } catch (AssertionException) {
            return $this->unauthorized();
        }

        return $handler->handle($request->withAttribute(self::ATTRIBUTE, $principal));
    }

    public static function principalFrom(ServerRequestInterface $request): ?Principal
    {
        $value = $request->getAttribute(self::ATTRIBUTE);

        return $value instanceof Principal ? $value : null;
    }

    private function unauthorized(): ResponseInterface
    {
        $body = '{"error":"unauthorized"}';
        if ($this->responseFactory !== null) {
            $response = $this->responseFactory->createResponse(401);
            $response->getBody()->write($body);

            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Cache-Control', 'no-store');
        }

        return Response::json(['error' => 'unauthorized'], 401)
            ->withHeader('Cache-Control', 'no-store');
    }
}
