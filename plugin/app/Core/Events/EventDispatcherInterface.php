<?php

declare(strict_types=1);

namespace Versolect\Core\Events;

interface EventDispatcherInterface
{
    public function listen(string $event, callable $listener, int $priority = 10): void;

    public function subscribe(SubscriberInterface $subscriber): void;

    public function dispatch(EventInterface $event): void;
}
