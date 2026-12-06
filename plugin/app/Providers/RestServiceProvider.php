<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use Versolect\REST\Controllers\V1\AiController;
use Versolect\REST\Controllers\V1\ContentController;
use Versolect\REST\Controllers\V1\GeneralController;
use Versolect\REST\Controllers\V1\ExchangeController;
use Versolect\REST\Controllers\V1\HealthController;
use Versolect\REST\Controllers\V1\JobsController;
use Versolect\REST\Controllers\V1\LanguagesController;
use Versolect\REST\Controllers\V1\MediaController;
use Versolect\REST\Controllers\V1\SettingsController;
use Versolect\REST\Controllers\V1\SetupController;
use Versolect\REST\Controllers\V1\StringsController;
use Versolect\REST\Controllers\V1\WorkbenchController;
use Versolect\REST\RestServer;

/**
 * Wires REST controllers and registers them on rest_api_init. The server is
 * resolved from the container so controllers are autowired.
 */
final class RestServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $controllers = [
            SetupController::class,
            WorkbenchController::class,
            LanguagesController::class,
            SettingsController::class,
            GeneralController::class,
            ContentController::class,
            MediaController::class,
            StringsController::class,
            JobsController::class,
            ExchangeController::class,
            AiController::class,
            HealthController::class,
        ];

        foreach ($controllers as $class) {
            $container->singleton($class);
        }

        $container->singleton(RestServer::class, static function (Container $c) use ($controllers) {
            return new RestServer(array_map(static fn (string $class): Controller => $c->get($class), $controllers));
        });
    }

    public function boot(Container $container): void
    {
        /** @var WordPressContextInterface $wp */
        $wp = $container->get(WordPressContextInterface::class);
        $server = $container->get(RestServer::class);

        $wp->addAction('rest_api_init', static function () use ($server): void {
            $server->register();
        });
    }
}
