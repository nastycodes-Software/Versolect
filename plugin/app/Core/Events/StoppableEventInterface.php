<?php

declare(strict_types=1);

namespace Versolect\Core\Events;

/**
 * Marker interface allowing an event to halt further listener execution.
 */
interface StoppableEventInterface extends EventInterface
{
    public function isPropagationStopped(): bool;
}
