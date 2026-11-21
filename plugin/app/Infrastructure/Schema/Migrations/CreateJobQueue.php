<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\Schema\Migrations;

use Versolect\Infrastructure\Database\Database;
use Versolect\Infrastructure\Schema\MigrationInterface;

/**
 * The queue for work in the background.
 */
final class CreateJobQueue implements MigrationInterface
{
    public function version(): string
    {
        return '0004_create_jobs';
    }

    public function up(Database $db): void
    {
        $db->execute("CREATE TABLE IF NOT EXISTS `{$db->table('versolect_jobs')}` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `type` VARCHAR(64) NOT NULL,
            `payload` LONGTEXT NOT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
            `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
            `user_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            `claim` CHAR(32) NULL DEFAULT NULL,
            `error` TEXT NULL,
            `run_at` DATETIME NOT NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `due` (`status`, `run_at`),
            KEY `claim` (`claim`)
        ) {$db->getCharsetCollate()};");
    }
}
