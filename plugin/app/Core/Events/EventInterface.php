<?php

declare(strict_types=1);

namespace Versolect\Core\Events;

/**
 * Contract for every event dispatched through the platform.
 *
 * Events are plain immutable objects carrying the payload and a timestamp.
 */
interface EventInterface
{
    /**
     * Unique, dot-namespaced event name, e.g. "language.created".
     */
    public function name(): string;

    /**
     * ISO-8601 timestamp of when the event was created.
     */
    public function occurredAt(): \DateTimeImmutable;
}
