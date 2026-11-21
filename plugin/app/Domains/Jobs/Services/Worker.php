<?php

declare(strict_types=1);

namespace Versolect\Domains\Jobs\Services;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Jobs\Contracts\JobHandlerInterface;
use Versolect\Domains\Jobs\Contracts\JobQueueInterface;
use Versolect\Domains\Jobs\Entities\Job;

/**
 * Does the jobs of the queue, each with the rights of the user who ordered it.
 */
final class Worker
{
    /** Seconds to wait before the second and the third attempt. */
    private const DELAYS = [1 => 60, 2 => 600];

    /** @var array<string, JobHandlerInterface> */
    private array $handlers = [];

    /**
     * @param iterable<JobHandlerInterface> $handlers
     */
    public function __construct(private JobQueueInterface $queue, iterable $handlers)
    {
        foreach ($handlers as $handler) {
            $this->handlers[$handler::type()] = $handler;
        }
    }

    /**
     * Work until the time is up or nothing is due.
     *
     * @return array{done: int, failed: int}
     */
    public function run(int $seconds, int $limit = PHP_INT_MAX): array
    {
        $end = microtime(true) + $seconds;
        $result = ['done' => 0, 'failed' => 0];

        while (
            array_sum($result) < $limit
            && microtime(true) < $end
            && ($job = $this->queue->claim()) !== null
        ) {
            $result[$this->process($job) ? 'done' : 'failed']++;
        }

        return $result;
    }

    private function process(Job $job): bool
    {
        // Attempts are counted before the work, so this one never came back.
        if ($job->attempts > count(self::DELAYS) + 1) {
            $this->queue->fail($job, 'The job was interrupted several times.', null);

            return false;
        }

        $previous = get_current_user_id();

        try {
            $handler = $this->handlers[$job->type]
                ?? DomainException::raise(/* translators: %s: type of a job */ __('Unknown job type "%s".', 'versolect'), $job->type);

            // The id 0 has no limits here, so a deleted user must not become it.
            if ($job->userId !== 0 && get_userdata($job->userId) === false) {
                DomainException::raise(__('The user who ordered this no longer exists.', 'versolect'));
            }

            wp_set_current_user($job->userId);
            $handler->handle($job->payload);
            $this->queue->finish($job);

            return true;
        } catch (DomainException $e) {
            $this->queue->fail($job, $e->getMessage(), null);
        } catch (\Throwable $e) {
            $this->queue->fail($job, $e->getMessage(), self::DELAYS[$job->attempts] ?? null);
        } finally {
            wp_set_current_user($previous);
        }

        return false;
    }
}
