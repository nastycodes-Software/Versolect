<?php

declare(strict_types=1);

namespace Versolect\Domains\Jobs\Entities;

/**
 * Work that is done in the background.
 */
final class Job
{
    /**
     * @param array<string, mixed> $payload
     * @param int                  $attempts Including the current one.
     * @param int                  $userId   Who ordered it; 0 for cron and WP-CLI.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $type,
        public readonly array $payload,
        public readonly int $attempts = 1,
        public readonly int $userId = 0
    ) {
    }
}
