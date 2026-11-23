<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Content\Exchange\MediaSource;
use Versolect\Content\Exchange\MoreTexts;
use Versolect\Content\Exchange\ObjectSource;
use Versolect\Content\Exchange\StringSource;
use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Exchange\Services\ItemSources;

/**
 * Export and import of translation files.
 */
final class ExchangeServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->singleton(MoreTexts::class);
        $container->singleton(ItemSources::class, static fn (Container $c): ItemSources => new ItemSources([
            $c->get(ObjectSource::class),
            $c->get(MediaSource::class),
            $c->get(StringSource::class),
        ]));
    }

    public function boot(Container $container): void
    {
        // Nothing to do until somebody exports or imports.
    }
}
