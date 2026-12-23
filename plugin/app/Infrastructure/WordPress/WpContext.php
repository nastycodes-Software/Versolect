<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\WordPress;

/**
 * Default WordPress context delegating to the global WordPress API.
 */
final class WpContext implements WordPressContextInterface
{
    public function getLocale(): string
    {
        return (string) (function_exists('get_locale') ? get_locale() : 'en_US');
    }

    public function getOption(string $key, mixed $default = null): mixed
    {
        return get_option($key, $default);
    }

    public function updateOption(string $key, mixed $value, bool $autoload = false): bool
    {
        return (bool) update_option($key, $value, $autoload);
    }

    public function deleteOption(string $key): bool
    {
        return (bool) delete_option($key);
    }

    public function getTransient(string $key, mixed $default = null): mixed
    {
        $value = get_transient($key);

        return $value === false ? $default : $value;
    }

    public function setTransient(string $key, mixed $value, int $expiration = 0): bool
    {
        return (bool) set_transient($key, $value, $expiration);
    }

    public function deleteTransient(string $key): bool
    {
        return (bool) delete_transient($key);
    }

    public function currentUserId(): int
    {
        return (int) get_current_user_id();
    }

    public function currentUserCan(string $capability, int|string ...$args): bool
    {
        return current_user_can($capability, ...$args);
    }

    public function isAdmin(): bool
    {
        return is_admin();
    }

    public function homeUrl(string $path = ''): string
    {
        return (string) home_url($path);
    }

    public function applyFilters(string $hook, mixed $value, mixed ...$args): mixed
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The callers name it.
        return apply_filters($hook, $value, ...array_values($args));
    }

    public function doAction(string $hook, mixed ...$args): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The callers name it.
        do_action($hook, ...array_values($args));
    }

    public function addFilter(string $hook, callable $callback, int $priority = 10, int $args = 1): bool
    {
        return (bool) add_filter($hook, $callback, $priority, $args);
    }

    public function addAction(string $hook, callable $callback, int $priority = 10, int $args = 1): bool
    {
        return (bool) add_action($hook, $callback, $priority, $args);
    }
}
