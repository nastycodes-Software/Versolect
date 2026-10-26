<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\Cache;

use Versolect\Core\Support\Str;

/**
 * Object cache adapter using the WordPress wp_cache_* API with a namespaced
 * key prefix so multiple installs can coexist safely.
 */
final class WpObjectCache implements CacheInterface
{
    public function __construct(private string $group = 'versolect')
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = wp_cache_get($this->key($key), $this->group);

        return $value === false ? $default : $value;
    }

    public function set(string $key, mixed $value, int $ttl = 0): bool
    {
        return (bool) wp_cache_set($this->key($key), $value, $this->group, $ttl);
    }

    public function delete(string $key): bool
    {
        return (bool) wp_cache_delete($this->key($key), $this->group);
    }

    public function remember(string $key, callable $computation, int $ttl = 0): mixed
    {
        $cached = $this->get($key);

        if ($cached !== null) {
            return $cached;
        }

        $value = $computation();
        $this->set($key, $value, $ttl);

        return $value;
    }

    public function flush(): bool
    {
        if (function_exists('wp_cache_flush_group')) {
            return (bool) wp_cache_flush_group($this->group);
        }

        if (function_exists('wp_cache_flush')) {
            return (bool) wp_cache_flush();
        }

        return true;
    }

    private function key(string $key): string
    {
        return Str::slug($key, '_');
    }
}
