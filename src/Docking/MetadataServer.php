<?php

declare(strict_types=1);

namespace GateDock\Docking;

use GateDock\Assertion\AssertionVerifier;
use GateDock\Exception\AssertionException;
use GateDock\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Serves /.well-known/gatedock/metadata.json.
 *
 * When a verifier is supplied, discovery requests must carry a valid Gateway
 * assertion (`gd_caller_type=gateway` and `gd_purpose=discovery`). A failed
 * health callback returns 503 so the Gateway marks the app down.
 */
final class MetadataServer
{
    /** @var callable(): (?string)|null */
    private $health;

    /**
     * @param callable(): (?string)|null $health Return a reason string to answer 503.
     */
    public function __construct(
        private readonly MetadataBuilder $metadata,
        private readonly ?AssertionVerifier $verifier = null,
        ?callable $health = null,
    ) {
        $this->health = $health;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->verifier !== null) {
            try {
                $this->verifier->verify(
                    $request->getHeaderLine('X-GateDock-Assertion'),
                    AssertionVerifier::MODE_DISCOVERY,
                );
            } catch (AssertionException) {
                return Response::json(['error' => 'unauthorized'], 401);
            }
        }

        if ($this->health !== null) {
            $reason = ($this->health)();
            if (is_string($reason) && $reason !== '') {
                return Response::json(['error' => $reason], 503);
            }
        }

        return new Response(200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
        ], $this->metadata->toJson());
    }

    /**
     * Emit the metadata document for the current PHP request.
     *
     * @param array<string, mixed>|null $server
     */
    public function serve(?array $server = null): void
    {
        $server ??= $_SERVER;
        $request = \GateDock\Http\ServerRequest::fromGlobals($server);
        $response = $this->handle($request);
        http_response_code($response->getStatusCode());
        foreach ($response->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                header($name . ': ' . $value, false);
            }
        }
        echo (string) $response->getBody();
    }
}
