<?php

declare(strict_types=1);

namespace Versolect\Domains\Jobs\Contracts;

use Versolect\Domains\Jobs\Entities\Job;

/**
 * Stores jobs until a worker has done them. Finished jobs are removed.
 */
interface JobQueueInterface
{
    /**
     * @param list<array<string, mixed>> $payloads One job for each.
     */
    public function push(string $type, array $payloads): void;

    /**
     * Take the next due job, so that no other worker gets it. A job whose
     * worker has died becomes due again after a while.
     */
    public function claim(): ?Job;

    public function finish(Job $job): void;

    /**
     * @param int|null $retryAfter Seconds until the next attempt, or null to give up.
     */
    public function fail(Job $job, string $error, ?int $retryAfter): void;

    /**
     * When the next job is due, as a timestamp.
     */
    public function next(): ?int;

    /**
     * @return array{pending: int, running: int, failed: int}
     */
    public function counts(): array;

    /**
     * @return list<array{id: int, type: string, payload: array<string, mixed>, error: string, attempts: int, failedAt: string}>
     */
    public function failed(int $limit = 50): array;

    /**
     * Try failed jobs again.
     *
     * @param int|null $id Only this one.
     * @return int Number of jobs.
     */
    public function retry(?int $id = null): int;

    /**
     * Remove failed jobs.
     *
     * @param int|null $id Only this one.
     * @return int Number of jobs.
     */
    public function discard(?int $id = null): int;
}
