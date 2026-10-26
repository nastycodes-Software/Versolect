<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\Cache;

/**
 * Cache abstraction backed by the WordPress object cache.
 */
interface CacheInterface
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value, int $ttl = 0): bool;

    public function delete(string $key): bool;

    public function remember(string $key, callable $computation, int $ttl = 0): mixed;

    /**
     * Remove every entry managed by this cache (e.g. on a schema change or
     * manual "cache flush" operation).
     */
    public function flush(): bool;
}
