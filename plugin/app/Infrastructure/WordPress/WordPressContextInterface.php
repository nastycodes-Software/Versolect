<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\WordPress;

/**
 * Abstraction over the WordPress environment.
 *
 * Domain and infrastructure code must depend on this interface rather than
 * calling WordPress global functions directly, which keeps the codebase
 * unit-testable with a fake and decoupled from WP internals.
 */
interface WordPressContextInterface
{
    public function getLocale(): string;

    public function getOption(string $key, mixed $default = null): mixed;

    public function updateOption(string $key, mixed $value, bool $autoload = false): bool;

    public function deleteOption(string $key): bool;

    public function getTransient(string $key, mixed $default = null): mixed;

    public function setTransient(string $key, mixed $value, int $expiration = 0): bool;

    public function deleteTransient(string $key): bool;

    public function currentUserId(): int;

    public function currentUserCan(string $capability, int|string ...$args): bool;

    public function isAdmin(): bool;

    public function homeUrl(string $path = ''): string;

    public function applyFilters(string $hook, mixed $value, mixed ...$args): mixed;

    public function doAction(string $hook, mixed ...$args): void;

    public function addFilter(string $hook, callable $callback, int $priority = 10, int $args = 1): bool;

    public function addAction(string $hook, callable $callback, int $priority = 10, int $args = 1): bool;
}
