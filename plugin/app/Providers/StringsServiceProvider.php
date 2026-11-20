<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Content\DateFormats;
use Versolect\Content\OptionStrings;
use Versolect\Content\WidgetStrings;
use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Strings\Repositories\StringRepositoryInterface;
use Versolect\Domains\Strings\Repositories\WpStringRepository;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Domains\Strings\Services\StringRegistry;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Translation of the site title, widgets, options and registered strings.
 */
final class StringsServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->singleton(StringRepositoryInterface::class, WpStringRepository::class);

        $classes = [
            StringRegistry::class,
            StringManager::class,
            OptionStrings::class,
            WidgetStrings::class,
            DateFormats::class,
        ];

        foreach ($classes as $class) {
            $container->singleton($class);
        }
    }

    public function boot(Container $container): void
    {
        $wp = $container->get(WordPressContextInterface::class);
        $container->get(OptionStrings::class)->register($wp);
        $container->get(WidgetStrings::class)->register($wp);
    }
}
