<?php

declare(strict_types=1);

namespace Versolect\CLI;

use Versolect\CLI\Commands\AiCommand;
use Versolect\CLI\Commands\CacheCommand;
use Versolect\CLI\Commands\ContentCommand;
use Versolect\CLI\Commands\ExportCommand;
use Versolect\CLI\Commands\HealthCommand;
use Versolect\CLI\Commands\ImportCommand;
use Versolect\CLI\Commands\JobCommand;
use Versolect\CLI\Commands\LanguageCommand;
use Versolect\CLI\Commands\MigrationCommand;
use Versolect\CLI\Commands\SettingCommand;
use Versolect\CLI\Commands\StringCommand;
use Versolect\Core\Container\Container;

/**
 * Registers WP-CLI commands when the WP-CLI runtime is present.
 */
final class CliRegistrar
{
    public function __construct(private Container $container)
    {
    }

    public function register(): void
    {
        if (!class_exists('WP_CLI')) {
            return;
        }

        \WP_CLI::add_command('versolect language', $this->container->get(LanguageCommand::class));
        \WP_CLI::add_command('versolect content', $this->container->get(ContentCommand::class));
        \WP_CLI::add_command('versolect setting', $this->container->get(SettingCommand::class));
        \WP_CLI::add_command('versolect migrate', $this->container->get(MigrationCommand::class));
        \WP_CLI::add_command('versolect string', $this->container->get(StringCommand::class));
        \WP_CLI::add_command('versolect export', $this->container->get(ExportCommand::class));
        \WP_CLI::add_command('versolect import', $this->container->get(ImportCommand::class));
        \WP_CLI::add_command('versolect job', $this->container->get(JobCommand::class));
        \WP_CLI::add_command('versolect ai', $this->container->get(AiCommand::class));
        \WP_CLI::add_command('versolect health', $this->container->get(HealthCommand::class));
        \WP_CLI::add_command('versolect cache', $this->container->get(CacheCommand::class));
    }
}
