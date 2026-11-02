<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Domains\Translation\Repositories\WpTranslationRepository;
use Versolect\Domains\Translation\Services\TranslationManager;
use Versolect\Infrastructure\Database\Database;

final class TranslationServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->singleton(TranslationRepositoryInterface::class, static function (Container $c) {
            return new WpTranslationRepository($c->get(Database::class));
        });

        $container->singleton(TranslationManager::class, static function (Container $c) {
            return new TranslationManager($c->get(TranslationRepositoryInterface::class));
        });
    }

    public function boot(Container $container): void
    {
    }
}
