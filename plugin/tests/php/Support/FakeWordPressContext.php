<?php

declare(strict_types=1);

namespace Versolect\Tests\Support;

use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Trivial in-memory fake of the WordPress context for unit tests.
 */
final class FakeWordPressContext implements WordPressContextInterface
{
    /** @var array<string, mixed> */
    private array $options = [];
    /** @var array<string, mixed> */
    private array $transients = [];

    public function getLocale(): string
    {
        return 'en_US';
    }

    public function getOption(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }

    public function updateOption(string $key, mixed $value, bool $autoload = false): bool
    {
        $this->options[$key] = $value;

        return true;
    }

    public function deleteOption(string $key): bool
    {
        unset($this->options[$key]);

        return true;
    }

    public function getTransient(string $key, mixed $default = null): mixed
    {
        return $this->transients[$key] ?? $default;
    }

    public function setTransient(string $key, mixed $value, int $expiration = 0): bool
    {
        $this->transients[$key] = $value;

        return true;
    }

    public function deleteTransient(string $key): bool
    {
        unset($this->transients[$key]);

        return true;
    }

    public function currentUserId(): int
    {
        return 1;
    }

    public function currentUserCan(string $capability, int|string ...$args): bool
    {
        return true;
    }

    public function isAdmin(): bool
    {
        return false;
    }

    public function homeUrl(string $path = ''): string
    {
        return 'https://site.test' . ($path === '' ? '' : '/' . ltrim($path, '/'));
    }

    public function applyFilters(string $hook, mixed $value, mixed ...$args): mixed
    {
        return $value;
    }

    public function doAction(string $hook, mixed ...$args): void
    {
    }

    public function addFilter(string $hook, callable $callback, int $priority = 10, int $args = 1): bool
    {
        return true;
    }

    public function addAction(string $hook, callable $callback, int $priority = 10, int $args = 1): bool
    {
        return true;
    }
}
