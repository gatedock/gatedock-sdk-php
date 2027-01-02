<?php

declare(strict_types=1);

namespace GateDock\Http;

use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;

/**
 * Built-in PSR-17 factories so the SDK can run without a separate HTTP library.
 */
final class Psr17Factory implements
    RequestFactoryInterface,
    ResponseFactoryInterface,
    ServerRequestFactoryInterface,
    StreamFactoryInterface,
    UriFactoryInterface,
    UploadedFileFactoryInterface
{
    public function createRequest(string $method, $uri): RequestInterface
    {
        return new Request($method, $uri instanceof UriInterface ? $uri : Uri::fromString((string) $uri));
    }

    public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
    {
        return new Response($code, [], '', $reasonPhrase);
    }

    /**
     * @param array<string, mixed> $serverParams
     */
    public function createServerRequest(string $method, $uri, array $serverParams = []): ServerRequestInterface
    {
        return new ServerRequest(
            $method,
            $uri instanceof UriInterface ? $uri : Uri::fromString((string) $uri),
            [],
            '',
            $serverParams,
        );
    }

    public function createStream(string $content = ''): StreamInterface
    {
        return new Stream($content);
    }

    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        $contents = file_get_contents($filename);
        if ($contents === false) {
            throw new \RuntimeException('unable to read file');
        }

        return new Stream($contents);
    }

    public function createStreamFromResource($resource): StreamInterface
    {
        $contents = stream_get_contents($resource);
        if ($contents === false) {
            throw new \RuntimeException('unable to read stream');
        }

        return new Stream($contents);
    }

    public function createUri(string $uri = ''): UriInterface
    {
        return $uri === '' ? new Uri() : Uri::fromString($uri);
    }

    public function createUploadedFile(
        StreamInterface $stream,
        ?int $size = null,
        int $error = \UPLOAD_ERR_OK,
        ?string $clientFilename = null,
        ?string $clientMediaType = null,
    ): UploadedFileInterface {
        throw new \RuntimeException('uploaded files are not implemented by the built-in factory');
    }
}
