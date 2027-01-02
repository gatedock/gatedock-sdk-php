<?php

declare(strict_types=1);

namespace GateDock\Http;

use Psr\Http\Message\StreamInterface;

/**
 * Minimal in-memory PSR-7 stream.
 */
final class Stream implements StreamInterface
{
    private string $contents;
    private int $position = 0;
    private bool $closed = false;

    public function __construct(string $contents = '')
    {
        $this->contents = $contents;
    }

    public function __toString(): string
    {
        return $this->contents;
    }

    public function close(): void
    {
        $this->closed = true;
        $this->contents = '';
        $this->position = 0;
    }

    public function detach()
    {
        $this->close();

        return null;
    }

    public function getSize(): ?int
    {
        return $this->closed ? null : strlen($this->contents);
    }

    public function tell(): int
    {
        $this->assertOpen();

        return $this->position;
    }

    public function eof(): bool
    {
        return $this->closed || $this->position >= strlen($this->contents);
    }

    public function isSeekable(): bool
    {
        return !$this->closed;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        $this->assertOpen();
        $length = strlen($this->contents);
        $position = match ($whence) {
            SEEK_SET => $offset,
            SEEK_CUR => $this->position + $offset,
            SEEK_END => $length + $offset,
            default => throw new \RuntimeException('invalid whence'),
        };
        if ($position < 0) {
            throw new \RuntimeException('cannot seek before start');
        }
        $this->position = $position;
    }

    public function rewind(): void
    {
        $this->seek(0);
    }

    public function isWritable(): bool
    {
        return !$this->closed;
    }

    public function write(string $string): int
    {
        $this->assertOpen();
        $before = strlen($this->contents);
        $this->contents = substr($this->contents, 0, $this->position)
            . $string
            . substr($this->contents, $this->position + strlen($string));
        $this->position += strlen($string);
        if (strlen($this->contents) < $before && $string === '') {
            return 0;
        }

        return strlen($string);
    }

    public function isReadable(): bool
    {
        return !$this->closed;
    }

    public function read(int $length): string
    {
        $this->assertOpen();
        if ($length < 0) {
            throw new \RuntimeException('length must be >= 0');
        }
        $chunk = substr($this->contents, $this->position, $length);
        $this->position += strlen($chunk);

        return $chunk;
    }

    public function getContents(): string
    {
        $this->assertOpen();
        $rest = substr($this->contents, $this->position);
        $this->position = strlen($this->contents);

        return $rest;
    }

    public function getMetadata(?string $key = null): mixed
    {
        $meta = ['eof' => $this->eof(), 'seekable' => $this->isSeekable()];
        if ($key === null) {
            return $meta;
        }

        return $meta[$key] ?? null;
    }

    private function assertOpen(): void
    {
        if ($this->closed) {
            throw new \RuntimeException('stream is closed');
        }
    }
}
