<?php

declare(strict_types=1);

namespace Versolect\Core\Events;

/**
 * Implemented by classes that register multiple listeners at once.
 */
interface SubscriberInterface
{
    /**
     * Map of event name => listeners.
     *
     * @return array<string, list<array{listener: callable, priority?: int}>>
     */
    public function subscribe(): array;
}
