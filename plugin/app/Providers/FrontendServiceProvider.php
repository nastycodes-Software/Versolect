<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Core\Container\Container;
use Versolect\Core\Events\EventDispatcherInterface;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Frontend\ContentLanguage;
use Versolect\Frontend\PathResolver;
use Versolect\Infrastructure\WordPress\TypeBases;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Everything visitors see: URLs, queries, locale, SEO tags and the switcher.
 */
final class FrontendServiceProvider implements ServiceProviderInterface
{
    private const SERVICES = [
        PathResolver::class,
    ];

    public function register(Container $container): void
    {
        $container->singleton(Router::class, static fn (Container $c): Router => new Router(
            $c->get(LanguageManager::class),
            $c->get(SettingsManager::class),
            $c->get(WordPressContextInterface::class),
            $c->get(TypeBases::class),
            (string) get_option('home')
        ));

        foreach ([ContentLanguage::class, ...self::SERVICES] as $class) {
            $container->singleton($class);
        }
    }

    public function boot(Container $container): void
    {
        $wp = $container->get(WordPressContextInterface::class);
        // Reads the home URL before Permalinks starts to filter it.
        $router = $container->get(Router::class);

        foreach (self::SERVICES as $class) {
            $container->get($class)->register($wp);
        }

        $reset = static function () use ($router): void {
            $router->reset();
        };

        $container->get(EventDispatcherInterface::class)->listen('*', $reset);

        foreach (['add_option_versolect_settings', 'update_option_versolect_settings', 'update_option_permalink_structure'] as $hook) {
            $wp->addAction($hook, $reset);
        }
    }
}
