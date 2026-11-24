<?php

declare(strict_types=1);

namespace Versolect\REST;

/**
 * Discovers and registers every controller on rest_api_init.
 */
final class RestServer
{
    /**
     * @var list<Controller>
     */
    private array $controllers = [];

    /**
     * @param iterable<Controller> $controllers
     */
    public function __construct(iterable $controllers)
    {
        foreach ($controllers as $controller) {
            $this->controllers[] = $controller;
        }
    }

    public function register(): void
    {
        foreach ($this->controllers as $controller) {
            $controller->register();
        }
    }
}
