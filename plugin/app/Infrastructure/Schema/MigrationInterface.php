<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\Schema;

/**
 * One step of the database schema. It runs once per site; the order is that
 * of the list in CoreServiceProvider.
 */
interface MigrationInterface
{
    /**
     * Human readable migration name, also used as the version key.
     */
    public function version(): string;

    /**
     * Apply the migration.
     */
    public function up(\Versolect\Infrastructure\Database\Database $db): void;
}
