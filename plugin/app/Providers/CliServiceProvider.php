<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\CLI\CliRegistrar;
use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;

final class CliServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->singleton(CliRegistrar::class, static fn (Container $c) => new CliRegistrar($c));
    }

    public function boot(Container $container): void
    {
        if (defined('WP_CLI') && WP_CLI) {
            $container->get(CliRegistrar::class)->register();
        }
    }
}
