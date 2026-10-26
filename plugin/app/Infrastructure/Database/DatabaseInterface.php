<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\Database;

/**
 * Persistence abstraction over the WordPress database. Kept as an interface so
 * the concrete {@see Database} wrapper (bound to $wpdb) and lightweight fakes
 * can both satisfy consumers such as the job queue.
 */
interface DatabaseInterface
{
    public function table(string $name): string;

    public function getCharsetCollate(): string;

    /**
     * @param array<int, mixed> $args
     * @return list<array<string, mixed>>
     */
    public function select(string $query, array $args = []): array;

    /**
     * Like {@see select()} but intended for unfiltered reads (e.g. stats).
     *
     * @param array<int, mixed> $args
     * @return list<array<string, mixed>>
     */
    public function selectAll(string $query, array $args = []): array;

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $format
     */
    public function insert(string $table, array $data, array $format): int;

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     * @param list<string>         $format
     * @param list<string>         $whereFormat
     */
    public function update(string $table, array $data, array $where, array $format, array $whereFormat): int;

    public function prepare(string $query, mixed ...$args): ?string;

    public function query(string $query): bool;

    public function rowsAffected(): int;
}
