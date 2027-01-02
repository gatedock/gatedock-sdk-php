<?php

declare(strict_types=1);

namespace GateDock\Http;

use GateDock\Exception\HttpException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * PSR-18 client backed by ext-curl, with a stream fallback.
 */
final class CurlClient implements ClientInterface
{
    public function __construct(
        private readonly int $timeoutSeconds = 10,
    ) {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        if (function_exists('curl_init')) {
            return $this->sendCurl($request);
        }

        return $this->sendStream($request);
    }

    private function sendCurl(RequestInterface $request): ResponseInterface
    {
        $ch = curl_init((string) $request->getUri());
        if ($ch === false) {
            throw new HttpException('HTTP request failed to start');
        }

        $method = $request->getMethod();
        if ($method === '') {
            throw new HttpException('HTTP method is empty');
        }

        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                $headers[] = $name . ': ' . $value;
            }
        }

        $body = (string) $request->getBody();
        $responseHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $trim = trim($line);
                if ($trim === '' || !str_contains($trim, ':')) {
                    return strlen($line);
                }
                [$name, $value] = explode(':', $trim, 2);
                $responseHeaders[trim($name)][] = trim($value);

                return strlen($line);
            },
        ]);
        if ($body !== '' || in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if (!is_string($raw)) {
            throw new HttpException('HTTP request failed' . ($error !== '' ? ': ' . $error : ''));
        }

        return new Response($status, $responseHeaders, $raw);
    }

    private function sendStream(RequestInterface $request): ResponseInterface
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                $headers[] = $name . ': ' . $value;
            }
        }
        $context = stream_context_create([
            'http' => [
                'method' => $request->getMethod(),
                'header' => implode("\r\n", $headers),
                'content' => (string) $request->getBody(),
                'timeout' => $this->timeoutSeconds,
                'ignore_errors' => true,
                'follow_location' => 0,
            ],
        ]);
        $raw = @file_get_contents((string) $request->getUri(), false, $context);
        if (!is_string($raw)) {
            throw new HttpException('HTTP request failed');
        }
        $status = 0;
        $responseHeaders = [];
        foreach ($http_response_header as $i => $line) {
            if ($i === 0 && preg_match('#HTTP/\S+\s+(\d+)#', $line, $m) === 1) {
                $status = (int) $m[1];
                continue;
            }
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $responseHeaders[trim($name)][] = trim($value);
            }
        }

        return new Response($status, $responseHeaders, $raw);
    }
}
