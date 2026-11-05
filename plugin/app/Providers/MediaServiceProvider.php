<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Content\MediaFields;
use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Media\Contracts\MediaManagerInterface;
use Versolect\Domains\Media\Services\MediaManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

final class MediaServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->singleton(MediaManagerInterface::class, static fn () => new MediaManager());
        $container->singleton(MediaFields::class);
    }

    public function boot(Container $container): void
    {
        $container->get(MediaFields::class)->register($container->get(WordPressContextInterface::class));
    }
}
