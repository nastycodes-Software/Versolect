<?php

declare(strict_types=1);

namespace Versolect\Core;

use Versolect\Providers\CoreServiceProvider;
use Versolect\Infrastructure\Schema\Migrator;
use Versolect\Providers\CliServiceProvider;
use Versolect\Providers\LanguageServiceProvider;
use Versolect\Providers\RestServiceProvider;
use Versolect\Providers\SettingsServiceProvider;
use Versolect\Providers\TranslationServiceProvider;
use Versolect\Providers\MediaServiceProvider;
use Versolect\Providers\AdminUiServiceProvider;
use Versolect\Providers\ContentServiceProvider;
use Versolect\Providers\FrontendServiceProvider;
use Versolect\Providers\AdminBarServiceProvider;
use Versolect\Providers\StringsServiceProvider;
use Versolect\Providers\IntegrationsServiceProvider;
use Versolect\Providers\JobsServiceProvider;
use Versolect\Providers\ExchangeServiceProvider;
use Versolect\Providers\HealthServiceProvider;
use Versolect\Providers\MachineTranslationServiceProvider;

/**
 * Plugin bootstrap / composition root.
 *
 * Builds the application container, registers every provider and boots the
 * platform once WordPress is ready.
 */
final class Plugin
{
    private static ?Application $app = null;

    public static function file(): string
    {
        return dirname(__DIR__, 2) . '/plugin.php';
    }

    public static function path(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function url(): string
    {
        return plugins_url('', self::file());
    }

    public static function version(): string
    {
        return '0.1.0';
    }

    public static function textDomain(): string
    {
        return 'versolect';
    }

    public static function app(): Application
    {
        if (self::$app === null) {
            self::$app = self::create();
        }

        return self::$app;
    }

    public static function create(): Application
    {
        $app = new Application();

        $app->registerProviders([
            CoreServiceProvider::class,
            LanguageServiceProvider::class,
            SettingsServiceProvider::class,
            RestServiceProvider::class,
            CliServiceProvider::class,
            TranslationServiceProvider::class,
            // Before the services that ask them.
            IntegrationsServiceProvider::class,
            MediaServiceProvider::class,
            AdminUiServiceProvider::class,
            ContentServiceProvider::class,
            FrontendServiceProvider::class,
            AdminBarServiceProvider::class,
            StringsServiceProvider::class,
            JobsServiceProvider::class,
            ExchangeServiceProvider::class,
            MachineTranslationServiceProvider::class,
            HealthServiceProvider::class,
        ]);

        return $app;
    }

    public static function boot(): void
    {
        self::app()->boot();
        add_action('init', static function (): void {
            // Up to WordPress 6.7, nothing else finds the translations that come with the plugin.
            // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
            load_plugin_textdomain(self::textDomain(), false, dirname(plugin_basename(self::file())) . '/languages');
        }, 0);

        // Activation hooks do not run on updates, so catch up here.
        $migrator = self::app()->container()->get(Migrator::class);

        if ($migrator->isPending()) {
            try {
                $migrator->migrate();
            } catch (\Throwable $e) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Whoever repairs it looks there.
                error_log('[Versolect] Migration failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * @return list<string> Versions that were applied.
     */
    public static function migrate(): array
    {
        self::app()->boot();

        return self::app()->container()->get(Migrator::class)->migrate();
    }
}
