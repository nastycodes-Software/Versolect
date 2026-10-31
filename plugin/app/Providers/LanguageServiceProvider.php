<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Language\Repositories\LanguageRepositoryInterface;
use Versolect\Domains\Language\Repositories\WpLanguageRepository;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Infrastructure\Cache\CacheInterface;
use Versolect\Infrastructure\Database\Database;
use Versolect\Core\Events\EventDispatcherInterface;

final class LanguageServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->singleton(LanguageRepositoryInterface::class, static function (Container $c) {
            return new WpLanguageRepository($c->get(Database::class));
        });

        $container->singleton(LanguageManager::class, static function (Container $c) {
            return new LanguageManager(
                $c->get(LanguageRepositoryInterface::class),
                $c->get(EventDispatcherInterface::class),
                $c->get(CacheInterface::class)
            );
        });
    }

    public function boot(Container $container): void
    {
    }
}
