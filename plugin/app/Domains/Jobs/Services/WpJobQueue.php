<?php

declare(strict_types=1);

namespace Versolect\Domains\Jobs\Services;

use Versolect\Domains\Jobs\Contracts\JobQueueInterface;
use Versolect\Domains\Jobs\Entities\Job;
use Versolect\Infrastructure\Database\Database;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Keeps jobs in a table. `run_at` is when a job is due; for a running one it
 * is when its worker counts as dead.
 */
final class WpJobQueue implements JobQueueInterface
{
    /** Seconds a worker may take for one job. */
    public const LEASE = 900;
    private const TABLE = 'versolect_jobs';

    public function __construct(private Database $db, private WordPressContextInterface $wp)
    {
    }

    public function push(string $type, array $payloads): void
    {
        $now = self::time();

        foreach (array_chunk($payloads, 100) as $chunk) {
            $values = array_map(fn (array $payload): string => (string) $this->db->prepare(
                "(%s, %s, 'pending', %d, %s, %s)",
                $type,
                (string) wp_json_encode($payload),
                $this->wp->currentUserId(),
                $now,
                $now
            ), $chunk);

            $this->db->execute(
                "INSERT INTO {$this->table()} (type, payload, status, user_id, run_at, created_at) VALUES "
                . implode(', ', $values)
            );
        }
    }

    public function claim(): ?Job
    {
        $claim = wp_generate_password(32, false);

        // One statement, so two workers never get the same job.
        $this->db->execute((string) $this->db->prepare(
            "UPDATE {$this->table()} SET status = 'running', claim = %s, attempts = attempts + 1, run_at = %s
             WHERE status IN ('pending', 'running') AND run_at <= %s ORDER BY id LIMIT 1",
            $claim,
            self::time(self::LEASE),
            self::time()
        ));

        $row = $this->db->rowsAffected() === 0
            ? null
            : $this->db->selectRow("SELECT * FROM {$this->table()} WHERE claim = %s", [$claim]);

        return $row === null ? null : new Job(
            (int) $row['id'],
            (string) $row['type'],
            self::payload($row),
            (int) $row['attempts'],
            (int) $row['user_id']
        );
    }

    public function finish(Job $job): void
    {
        $this->db->delete(self::TABLE, ['id' => $job->id], ['%d']);
    }

    public function fail(Job $job, string $error, ?int $retryAfter): void
    {
        $this->db->update(
            self::TABLE,
            [
                'status' => $retryAfter === null ? 'failed' : 'pending',
                'claim' => null,
                'error' => $error,
                'run_at' => self::time((int) $retryAfter),
            ],
            ['id' => $job->id],
            ['%s', '%s', '%s', '%s'],
            ['%d']
        );
    }

    public function next(): ?int
    {
        $rows = $this->db->select(
            "SELECT MIN(run_at) AS next FROM {$this->table()} WHERE status IN ('pending', 'running')"
        );
        $next = $rows[0]['next'] ?? null;

        return $next === null ? null : (int) strtotime($next . ' UTC');
    }

    public function counts(): array
    {
        $rows = $this->db->select("SELECT status, COUNT(*) AS total FROM {$this->table()} GROUP BY status");
        $counts = array_map('intval', array_column($rows, 'total', 'status'));

        return [
            'pending' => $counts['pending'] ?? 0,
            'running' => $counts['running'] ?? 0,
            'failed' => $counts['failed'] ?? 0,
        ];
    }

    public function failed(int $limit = 50): array
    {
        $rows = $this->db->select(
            "SELECT * FROM {$this->table()} WHERE status = 'failed' ORDER BY id DESC LIMIT %d",
            [$limit]
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'type' => (string) $row['type'],
            'payload' => self::payload($row),
            'error' => (string) $row['error'],
            'attempts' => (int) $row['attempts'],
            'failedAt' => str_replace(' ', 'T', (string) $row['run_at']) . 'Z',
        ], $rows);
    }

    public function retry(?int $id = null): int
    {
        $this->db->execute((string) $this->db->prepare(
            "UPDATE {$this->table()} SET status = 'pending', attempts = 0, error = NULL, run_at = %s
             WHERE status = 'failed'" . self::only($id),
            self::time()
        ));

        return $this->db->rowsAffected();
    }

    public function discard(?int $id = null): int
    {
        $this->db->execute("DELETE FROM {$this->table()} WHERE status = 'failed'" . self::only($id));

        return $this->db->rowsAffected();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function payload(array $row): array
    {
        $payload = json_decode((string) $row['payload'], true);

        return is_array($payload) ? $payload : [];
    }

    private static function only(?int $id): string
    {
        return $id === null ? '' : " AND id = {$id}";
    }

    private static function time(int $offset = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $offset);
    }

    private function table(): string
    {
        return $this->db->table(self::TABLE);
    }
}
