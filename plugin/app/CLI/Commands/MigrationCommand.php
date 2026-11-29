<?php

declare(strict_types=1);

namespace Versolect\CLI\Commands;

use Versolect\Infrastructure\Schema\Migrator;

/**
 * WP-CLI commands for schema migrations.
 *
 *     wp versolect migrate run
 *     wp versolect migrate status
 */
final class MigrationCommand
{
    public function __construct(private Migrator $migrator)
    {
    }

    /**
     * Apply any pending migrations.
     *
     * @param list<string> $args
     * @param array<string, string|bool> $assoc
     */
    public function run(array $args, array $assoc): void
    {
        $ran = $this->migrator->migrate();

        if ($ran === []) {
            \WP_CLI::success('Schema already up to date.');

            return;
        }

        \WP_CLI::success(sprintf('Applied %d migration(s): %s', count($ran), implode(', ', $ran)));
    }

    /**
     * Show the current schema version.
     *
     * @param list<string> $args
     * @param array<string, string|bool> $assoc
     */
    public function status(array $args, array $assoc): void
    {
        \WP_CLI::line(sprintf('Current schema version: %s', $this->migrator->currentVersion()));
    }
}
