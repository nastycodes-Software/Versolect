<?php

declare(strict_types=1);

namespace Versolect\Tests\Unit;

use Versolect\Core\Container\Container;
use Versolect\Core\Events\AbstractEvent;
use Versolect\Core\Events\EventDispatcher;
use PHPUnit\Framework\TestCase;

final class CoreTest extends TestCase
{
    public function test_container_autowires_and_shares_singletons(): void
    {
        $container = new Container();
        $container->singleton(\ArrayObject::class, static fn () => new \ArrayObject(['a']));

        $this->assertSame($container->get(\ArrayObject::class), $container->get(\ArrayObject::class));
        $this->assertInstanceOf(EventDispatcher::class, $container->get(EventDispatcher::class));
    }

    public function test_listeners_run_highest_priority_first_and_wildcards_always_run(): void
    {
        $calls = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->listen('*', static function () use (&$calls): void {
            $calls[] = 'any';
        });
        $event = new class extends AbstractEvent {
            public function name(): string
            {
                return 'demo';
            }
        };

        $dispatcher->dispatch($event);
        $this->assertSame(['any'], $calls);

        $calls = [];
        $dispatcher->listen('demo', static function () use (&$calls): void {
            $calls[] = 'second';
        }, 5);
        $dispatcher->listen('demo', static function () use (&$calls): void {
            $calls[] = 'first';
        }, 20);
        $dispatcher->dispatch($event);

        $this->assertSame(['first', 'second', 'any'], $calls);
    }
}
