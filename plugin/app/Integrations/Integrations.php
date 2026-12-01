<?php

declare(strict_types=1);

namespace Versolect\Integrations;

use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Starts the integrations whose plugin is active.
 */
final class Integrations
{
    /**
     * @param list<IntegrationInterface> $integrations
     */
    public function __construct(private array $integrations)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        foreach ($this->integrations as $integration) {
            if (self::isSupported($integration)) {
                $integration->register($wp);
            }
        }
    }

    /**
     * @return list<array{name: string, version: ?string, requires: string, isActive: bool}>
     */
    public function all(): array
    {
        return array_map(static fn (IntegrationInterface $integration): array => [
            'name' => $integration->name(),
            'version' => $integration->version(),
            'requires' => $integration->requires(),
            'isActive' => self::isSupported($integration),
        ], $this->integrations);
    }

    private static function isSupported(IntegrationInterface $integration): bool
    {
        $version = $integration->version();

        return $version !== null && version_compare($version, $integration->requires(), '>=');
    }
}
