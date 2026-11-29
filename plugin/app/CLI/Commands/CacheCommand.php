<?php

declare(strict_types=1);

namespace Versolect\CLI\Commands;

use Versolect\Infrastructure\Cache\CacheInterface;

/**
 * WP-CLI commands for cache maintenance.
 *
 *     wp versolect cache flush
 */
final class CacheCommand
{
    public function __construct(private CacheInterface $cache)
    {
    }

    /**
     * Flush the data cached by Versolect.
     */
    public function flush(): void
    {
        $this->cache->flush();
        \WP_CLI::success('Cache flushed.');
    }
}
