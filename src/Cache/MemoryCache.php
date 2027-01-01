<?php

declare(strict_types=1);

namespace GateDock\Cache;

use DateInterval;
use Psr\SimpleCache\CacheInterface;

/**
 * In-process PSR-16 cache. Suitable for a single PHP worker.
 */
final class MemoryCache implements CacheInterface
{
    /** @var array<string, array{value: mixed, expires: int|null}> */
    private array $items = [];

    public function get(string $key, mixed $default = null): mixed
    {
        if (!$this->has($key)) {
            return $default;
        }

        return $this->items[$key]['value'];
    }

    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        $this->items[$key] = [
            'value' => $value,
            'expires' => $this->expiry($ttl),
        ];

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->items[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->items = [];

        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->get((string) $key, $default);
        }

        return $out;
    }

    /**
     * @param iterable<string, mixed> $values
     */
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set((string) $key, $value, $ttl);
        }

        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete((string) $key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        if (!isset($this->items[$key])) {
            return false;
        }
        $expires = $this->items[$key]['expires'];
        if ($expires !== null && $expires <= time()) {
            unset($this->items[$key]);

            return false;
        }

        return true;
    }

    private function expiry(DateInterval|int|null $ttl): ?int
    {
        if ($ttl === null) {
            return null;
        }
        if ($ttl instanceof DateInterval) {
            $seconds = (new \DateTimeImmutable('@0'))->add($ttl)->getTimestamp();
        } else {
            $seconds = $ttl;
        }
        if ($seconds <= 0) {
            return time() - 1;
        }

        return time() + $seconds;
    }
}
