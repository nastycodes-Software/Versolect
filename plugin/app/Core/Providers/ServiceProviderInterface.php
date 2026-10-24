<?php

declare(strict_types=1);

namespace Versolect\Core\Providers;

use Versolect\Core\Container\Container;

/**
 * A service provider registers bindings and boots domain services.
 *
 * Providers are registered during bootstrap and booted once the container
 * and core services are ready.
 */
interface ServiceProviderInterface
{
    /**
     * Register bindings, factories and singletons on the container.
     */
    public function register(Container $container): void;

    /**
     * Boot the provider. Called after every provider has registered.
     */
    public function boot(Container $container): void;
}
