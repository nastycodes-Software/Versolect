<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\MachineTranslation\Contracts\LanguageModelInterface;
use Versolect\Domains\MachineTranslation\Repositories\GuidanceRepositoryInterface;
use Versolect\Domains\MachineTranslation\Repositories\WpGuidanceRepository;
use Versolect\Infrastructure\WordPress\WpAiClient;

/**
 * Optional translation with a language model that is connected to WordPress.
 */
final class MachineTranslationServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->singleton(LanguageModelInterface::class, WpAiClient::class);
        $container->singleton(GuidanceRepositoryInterface::class, WpGuidanceRepository::class);
    }

    public function boot(Container $container): void
    {
        // Nothing to do until somebody asks for a translation.
    }
}
