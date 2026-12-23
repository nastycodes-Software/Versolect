<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\Database;

use wpdb;

// The one place that talks to $wpdb with statements of others. They come with
// placeholders, and their values in $args.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

/**
 * Thin, typed wrapper around the WordPress $wpdb global.
 *
 * All SQL is passed through $wpdb's escaping helpers and prepared statements
 * to avoid SQL injection. Domain repositories depend on this abstraction so
 * they can be unit tested with a fake.
 */
final class Database implements DatabaseInterface
{
    public function __construct(private wpdb $wpdb)
    {
    }

    public function prefix(): string
    {
        return $this->wpdb->prefix;
    }

    public function table(string $name): string
    {
        return $this->wpdb->prefix . $name;
    }

    /**
     * @param array<int, mixed> $args
     * @return list<array<string, mixed>>
     */
    public function select(string $query, array $args = []): array
    {
        $prepared = $args !== []
            ? $this->wpdb->prepare($query, ...$args)
            : $query;

        if ($prepared === null) {
            return [];
        }

        /** @var list<array<string, mixed>>|null $rows */
        $rows = $this->wpdb->get_results($prepared, ARRAY_A);

        return is_array($rows) ? $rows : [];
    }

    /**
     * @param array<int, mixed> $args
     * @return list<array<string, mixed>>
     */
    public function selectAll(string $query, array $args = []): array
    {
        $prepared = $args !== []
            ? $this->wpdb->prepare($query, ...$args)
            : $query;

        if ($prepared === null) {
            return [];
        }

        /** @var list<array<string, mixed>>|null $rows */
        $rows = $this->wpdb->get_results($prepared, ARRAY_A);

        return is_array($rows) ? $rows : [];
    }

    /**
     * @param array<int, mixed> $args
     * @return array<string, mixed>|null
     */
    public function selectRow(string $query, array $args = []): ?array
    {
        $prepared = $this->wpdb->prepare($query, ...$args);

        if ($prepared === null) {
            return null;
        }

        /** @var array<string, mixed>|null $row */
        $row = $this->wpdb->get_row($prepared, ARRAY_A);

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $format
     */
    public function insert(string $table, array $data, array $format): int
    {
        $this->wpdb->insert($this->table($table), $data, $format);

        return (int) $this->wpdb->insert_id;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     * @param list<string>         $format
     * @param list<string>         $whereFormat
     */
    public function update(string $table, array $data, array $where, array $format, array $whereFormat): int
    {
        return (int) $this->wpdb->update($this->table($table), $data, $where, $format, $whereFormat);
    }

    /**
     * @param array<string, mixed> $where
     * @param list<string>         $whereFormat
     */
    public function delete(string $table, array $where, array $whereFormat): int
    {
        return (int) $this->wpdb->delete($this->table($table), $where, $whereFormat);
    }

    public function query(string $query): bool
    {
        $result = $this->wpdb->query($query);

        return $result !== false;
    }

    /**
     * Run a statement that must succeed, e.g. a schema change.
     */
    public function execute(string $query): void
    {
        if (!$this->query($query)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- For the log.
            throw new \RuntimeException('Database error: ' . $this->wpdb->last_error);
        }
    }

    public function getCharsetCollate(): string
    {
        return $this->wpdb->get_charset_collate();
    }

    /**
     * Delegate to $wpdb->prepare so callers can build safe raw statements
     * (e.g. for DELETE … WHERE col <= %s which the helper methods cannot).
     */
    public function prepare(string $query, mixed ...$args): ?string
    {
        /** @var string|null $prepared */
        $prepared = $this->wpdb->prepare($query, ...$args);

        return is_string($prepared) ? $prepared : null;
    }

    public function rowsAffected(): int
    {
        return (int) $this->wpdb->rows_affected;
    }
}
