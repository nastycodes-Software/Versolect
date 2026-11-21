<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Core\Container\Container;
use Versolect\Core\Events\EventDispatcher;
use Versolect\Core\Events\EventDispatcherInterface;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Infrastructure\Cache\CacheInterface;
use Versolect\Infrastructure\Cache\WpObjectCache;
use Versolect\Infrastructure\Database\Database;
use Versolect\Infrastructure\Schema\Migrations\CreateJobQueue;
use Versolect\Infrastructure\Schema\Migrations\CreateLanguagesTable;
use Versolect\Infrastructure\Schema\Migrations\CreateStringsTable;
use Versolect\Infrastructure\Schema\Migrations\CreateTranslationTables;
use Versolect\Infrastructure\Schema\Migrator;
use Versolect\Infrastructure\WordPress\WpContext;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Registers framework level bindings: container (self), event dispatcher,
 * WordPress context abstraction and the database/cache adapters.
 */
final class CoreServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->singleton(EventDispatcherInterface::class, static fn () => new EventDispatcher());

        $container->singleton(WordPressContextInterface::class, static fn () => new WpContext());

        $container->singleton(CacheInterface::class, static fn () => new WpObjectCache());

        $container->singleton(Database::class, static function () {
            global $wpdb;

            return new Database($wpdb);
        });

        $container->singleton(Migrator::class, static function (Container $c) {
            return new Migrator(
                $c->get(Database::class),
                [
                    $c->get(CreateLanguagesTable::class),
                    $c->get(CreateTranslationTables::class),
                    $c->get(CreateStringsTable::class),
                    $c->get(CreateJobQueue::class),
                ]
            );
        });
    }

    public function boot(Container $container): void
    {
        // Core has no WordPress hooks to register.
    }
}
