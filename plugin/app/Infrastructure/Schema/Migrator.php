<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\Schema;

use Versolect\Infrastructure\Database\Database;

/**
 * Runs pending migrations and tracks applied versions in an options row.
 *
 * The migrator is the single source of truth for the platform's persistent
 * schema. On plugin activation it creates/updates every table defined by the
 * registered migrations.
 */
final class Migrator
{
    private const OPTION_KEY = 'versolect_schema_version';

    /**
     * @param iterable<MigrationInterface> $migrations
     */
    public function __construct(
        private Database $db,
        private iterable $migrations
    ) {
    }

    /**
     * @return list<string> Versions that were applied.
     */
    public function migrate(): array
    {
        $applied = $this->appliedVersions();
        $ran = [];

        foreach ($this->migrations as $migration) {
            if (in_array($migration->version(), $applied, true)) {
                continue;
            }

            $migration->up($this->db);
            $applied[] = $migration->version();
            $ran[] = $migration->version();
            // Store each step, so a failure later on does not repeat it.
            update_option(self::OPTION_KEY, $applied);
        }

        return $ran;
    }

    public function isPending(): bool
    {
        $applied = $this->appliedVersions();

        foreach ($this->migrations as $migration) {
            if (!in_array($migration->version(), $applied, true)) {
                return true;
            }
        }

        return false;
    }

    public function currentVersion(): string
    {
        $versions = $this->appliedVersions();

        return (string) (end($versions) ?: 'none');
    }

    /**
     * @return list<string>
     */
    private function appliedVersions(): array
    {
        $stored = get_option(self::OPTION_KEY);

        return is_array($stored) ? $stored : [];
    }
}
