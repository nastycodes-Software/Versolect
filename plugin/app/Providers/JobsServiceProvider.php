<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Jobs\Contracts\JobQueueInterface;
use Versolect\Domains\Jobs\Handlers\AiTranslateHandler;
use Versolect\Domains\Jobs\Handlers\ImportHandler;
use Versolect\Domains\Jobs\Handlers\ResyncHandler;
use Versolect\Domains\Jobs\Handlers\TranslateHandler;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Domains\Jobs\Services\Worker;
use Versolect\Domains\Jobs\Services\WpJobQueue;

/**
 * Work in the background: large bulk actions and imports.
 */
final class JobsServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->singleton(JobQueueInterface::class, WpJobQueue::class);
        $container->singleton(Scheduler::class);
        $container->singleton(Worker::class, static fn (Container $c): Worker => new Worker(
            $c->get(JobQueueInterface::class),
            [
                $c->get(TranslateHandler::class),
                $c->get(ResyncHandler::class),
                $c->get(ImportHandler::class),
                $c->get(AiTranslateHandler::class),
            ]
        ));
    }

    public function boot(Container $container): void
    {
        // The services are only built when there is work.
        add_action(Scheduler::HOOK, static function () use ($container): void {
            $container->get(Scheduler::class)->run($container->get(Worker::class));
        });
    }
}
