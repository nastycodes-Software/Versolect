<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\Schema\Migrations;

use Versolect\Infrastructure\Database\Database;
use Versolect\Infrastructure\Schema\MigrationInterface;

/**
 * Creates the `versolect_languages` table which is the source of truth for every
 * managed language in the platform.
 */
final class CreateLanguagesTable implements MigrationInterface
{
    public function version(): string
    {
        return '0001_create_languages';
    }

    public function up(Database $db): void
    {
        $table = $db->table('versolect_languages');
        $collate = $db->getCharsetCollate();

        $sql = "CREATE TABLE IF NOT EXISTS `{$table}` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `code` VARCHAR(20) NOT NULL,
            `locale` VARCHAR(20) NOT NULL,
            `english_name` VARCHAR(100) NOT NULL,
            `native_name` VARCHAR(100) NOT NULL,
            `is_default` TINYINT(1) NOT NULL DEFAULT 0,
            `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `is_rtl` TINYINT(1) NOT NULL DEFAULT 0,
            `flag` VARCHAR(255) NULL DEFAULT NULL,
            `icon` VARCHAR(100) NULL DEFAULT NULL,
            `fallback_code` VARCHAR(20) NULL DEFAULT NULL,
            `region` VARCHAR(10) NULL DEFAULT NULL,
            `sort_order` INT NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `code` (`code`),
            KEY `is_enabled` (`is_enabled`),
            KEY `is_default` (`is_default`),
            KEY `sort_order` (`sort_order`)
        ) {$collate};";

        $db->execute($sql);
    }
}
