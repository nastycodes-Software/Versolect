<?php

declare(strict_types=1);

namespace Versolect\Core\Events;

/**
 * Synchronous event dispatcher with priority aware listener ordering.
 *
 * Listeners are plain callables receiving the emitted EventInterface.
 * The dispatcher intentionally runs synchronously to keep reasoning about
 * side effects simple; async work is delegated to the scheduler/queue.
 */
final class EventDispatcher implements EventDispatcherInterface
{
    /**
     * @var array<string, array<int, array{priority:int, listener:callable}>>
     */
    private array $listeners = [];

    public function listen(string $event, callable $listener, int $priority = 10): void
    {
        $this->listeners[$event][] = [
            'priority' => $priority,
            'listener' => $listener,
        ];
    }

    public function subscribe(SubscriberInterface $subscriber): void
    {
        foreach ($subscriber->subscribe() as $event => $handlers) {
            foreach ($handlers as $handler) {
                $this->listen($event, $handler['listener'], $handler['priority'] ?? 10);
            }
        }
    }

    public function dispatch(EventInterface $event): void
    {
        $name = $event->name();

        $registry = $this->listeners[$name] ?? [];
        usort($registry, static fn ($a, $b) => $b['priority'] <=> $a['priority']);

        foreach ($registry as $entry) {
            ($entry['listener'])($event);

            if ($event instanceof StoppableEventInterface && $event->isPropagationStopped()) {
                break;
            }
        }

        // Allow wildcard listeners ("*") to observe every event.
        if (isset($this->listeners['*'])) {
            foreach ($this->listeners['*'] as $entry) {
                ($entry['listener'])($event);
            }
        }
    }

    /**
     * @return array<string, int>
     */
    public function listenersFor(string $event): array
    {
        $count = $this->listeners[$event] ?? [];

        return [$event => count($count)];
    }
}
