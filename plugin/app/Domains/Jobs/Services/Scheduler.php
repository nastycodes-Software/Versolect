<?php

declare(strict_types=1);

namespace Versolect\Domains\Jobs\Services;

use Versolect\Domains\Jobs\Contracts\JobQueueInterface;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Runs the queue with WP-Cron. An event exists only while there are jobs.
 */
final class Scheduler
{
    public const HOOK = 'versolect_run_jobs';
    private const SECONDS = 20;

    public function __construct(private JobQueueInterface $queue, private WordPressContextInterface $wp)
    {
    }

    /**
     * Queue jobs and make sure that somebody does them.
     *
     * @param list<array<string, mixed>> $payloads One job for each.
     */
    public function push(string $type, array $payloads): void
    {
        if ($payloads !== []) {
            $this->queue->push($type, $payloads);
            $this->schedule(time());
        }
    }

    public function run(Worker $worker): void
    {
        // In case PHP is stopped while a job runs.
        $this->schedule(time() + WpJobQueue::LEASE);
        $worker->run((int) $this->wp->applyFilters('versolect_job_seconds', self::SECONDS));
        $this->resume();
    }

    /**
     * Plan the next run for when a job is due.
     */
    public function resume(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
        $next = $this->queue->next();

        if ($next !== null) {
            $this->schedule(max(time(), $next));
        }
    }

    private function schedule(int $time): void
    {
        $planned = wp_next_scheduled(self::HOOK);

        if ($planned === false || $planned > $time) {
            wp_clear_scheduled_hook(self::HOOK);
            wp_schedule_single_event($time, self::HOOK);
        }
    }
}
