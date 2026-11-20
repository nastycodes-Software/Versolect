<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\Schema\Migrations;

use Versolect\Infrastructure\Database\Database;
use Versolect\Infrastructure\Schema\MigrationInterface;

/**
 * Translations of texts outside of posts and terms, one row per language.
 */
final class CreateStringsTable implements MigrationInterface
{
    public function version(): string
    {
        return '0003_create_strings';
    }

    public function up(Database $db): void
    {
        $db->execute("CREATE TABLE IF NOT EXISTS `{$db->table('versolect_strings')}` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `language_code` VARCHAR(20) NOT NULL,
            `string_key` CHAR(32) NOT NULL,
            `context` VARCHAR(191) NOT NULL,
            `name` TEXT NOT NULL,
            `source` LONGTEXT NOT NULL,
            `value` LONGTEXT NOT NULL,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `string` (`language_code`, `string_key`)
        ) {$db->getCharsetCollate()};");

        // WordPress looks for a missing option in the database on every page.
        add_option('versolect_string_languages', [], '', true);
    }
}
