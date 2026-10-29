<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Settings\Repositories\SettingsRepositoryInterface;
use Versolect\Domains\Settings\Repositories\WpSettingsRepository;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

final class SettingsServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->singleton(SettingsRepositoryInterface::class, static function (Container $c) {
            return new WpSettingsRepository($c->get(WordPressContextInterface::class));
        });

        $container->singleton(SettingsManager::class, static function (Container $c) {
            return new SettingsManager($c->get(SettingsRepositoryInterface::class));
        });
    }

    public function boot(Container $container): void
    {
    }
}
