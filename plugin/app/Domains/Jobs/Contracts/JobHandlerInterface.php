<?php

declare(strict_types=1);

namespace Versolect\Domains\Jobs\Contracts;

/**
 * Does one kind of background work. It runs with the rights of the user who
 * ordered it. A DomainException ends the job for good, everything else is
 * tried again later.
 */
interface JobHandlerInterface
{
    public static function type(): string;

    /**
     * @param array<string, mixed> $payload
     */
    public function handle(array $payload): void;
}
