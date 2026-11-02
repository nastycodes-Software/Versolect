<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\Schema\Migrations;

use Versolect\Infrastructure\Database\Database;
use Versolect\Infrastructure\Schema\MigrationInterface;

/**
 * Groups of translations, and the objects in them. An object belongs to one
 * group, and a group holds each language once.
 */
final class CreateTranslationTables implements MigrationInterface
{
    public function version(): string
    {
        return '0002_create_translations';
    }

    public function up(Database $db): void
    {
        $groups = $db->table('versolect_translation_groups');
        $relations = $db->table('versolect_translation_relations');
        $collate = $db->getCharsetCollate();

        $db->execute("CREATE TABLE IF NOT EXISTS `{$groups}` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `uuid` CHAR(36) NOT NULL,
            `source_lang` VARCHAR(20) NOT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'draft',
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uuid` (`uuid`),
            KEY `source_lang` (`source_lang`),
            KEY `status` (`status`)
        ) {$collate};");

        $db->execute("CREATE TABLE IF NOT EXISTS `{$relations}` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `group_id` BIGINT UNSIGNED NOT NULL,
            `language_code` VARCHAR(20) NOT NULL,
            `object_type` VARCHAR(32) NOT NULL,
            `object_id` BIGINT UNSIGNED NOT NULL,
            `is_original` TINYINT(1) NOT NULL DEFAULT 0,
            `is_mirror` TINYINT(1) NOT NULL DEFAULT 0,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `object` (`object_type`, `object_id`),
            UNIQUE KEY `group_language` (`group_id`, `language_code`),
            KEY `language_code` (`language_code`)
        ) {$collate};");
    }
}
