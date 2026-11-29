<?php

declare(strict_types=1);

namespace Versolect\CLI\Commands;

use Versolect\Domains\Jobs\Contracts\JobQueueInterface;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Domains\Jobs\Services\Worker;

/**
 * Shows and does the work in the background.
 */
final class JobCommand
{
    public function __construct(
        private JobQueueInterface $queue,
        private Worker $worker,
        private Scheduler $scheduler
    ) {
    }

    /**
     * Show how many jobs there are, and which ones failed.
     *
     * [--format=<format>]
     * : Output format of the failed jobs.
     * ---
     * default: table
     * options:
     *   - table
     *   - csv
     *   - json
     *   - yaml
     * ---
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function list(array $args, array $assoc): void
    {
        $format = $assoc['format'] ?? 'table';
        $failed = $this->queue->failed();

        if ($format === 'table') {
            foreach ($this->queue->counts() as $status => $count) {
                \WP_CLI::line("{$status}: {$count}");
            }
        }

        if ($failed !== [] || $format !== 'table') {
            \WP_CLI\Utils\format_items($format, array_map(
                static fn (array $job): array => ['payload' => wp_json_encode($job['payload'])] + $job,
                $failed
            ), ['id', 'type', 'payload', 'error', 'failedAt']);
        }
    }

    /**
     * Do all due jobs now. Use it in a system cron job when WP-Cron is off.
     *
     * ## OPTIONS
     *
     * [--seconds=<seconds>]
     * : Start no more jobs after this time.
     * ---
     * default: 300
     * ---
     *
     * [--limit=<number>]
     * : Do at most this many jobs.
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function run(array $args, array $assoc): void
    {
        ['done' => $done, 'failed' => $failed] = $this->worker->run(
            max(1, (int) ($assoc['seconds'] ?? 300)),
            isset($assoc['limit']) ? max(1, (int) $assoc['limit']) : PHP_INT_MAX
        );
        $this->scheduler->resume();
        $message = sprintf('%d done, %d failed, %d left.', $done, $failed, $this->queue->counts()['pending']);

        if ($failed > 0) {
            \WP_CLI::error($message);
        }

        \WP_CLI::success($message);
    }

    /**
     * Try failed jobs again.
     *
     * ## OPTIONS
     *
     * [<id>]
     * : Only this job.
     *
     * @param list<string> $args
     */
    public function retry(array $args): void
    {
        $count = $this->queue->retry(isset($args[0]) ? (int) $args[0] : null);
        $this->scheduler->resume();
        \WP_CLI::success(sprintf('%d job(s) queued again.', $count));
    }

    /**
     * Remove failed jobs.
     *
     * ## OPTIONS
     *
     * [<id>]
     * : Only this job.
     *
     * @param list<string> $args
     */
    public function delete(array $args): void
    {
        \WP_CLI::success(sprintf('%d job(s) removed.', $this->queue->discard(isset($args[0]) ? (int) $args[0] : null)));
    }
}
