<?php

declare(strict_types=1);

namespace Versolect\Core\Events;

use DateTimeImmutable;

/**
 * Base class for concrete domain events. Provides name + timestamp plumbing
 * so events stay focused on their payload only.
 */
abstract class AbstractEvent implements EventInterface
{
    private DateTimeImmutable $occurredAt;

    public function __construct()
    {
        $this->occurredAt = new DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    abstract public function name(): string;

    final public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
