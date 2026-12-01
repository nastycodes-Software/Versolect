<?php

declare(strict_types=1);

namespace Versolect\Integrations;

use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Makes one other plugin work in several languages. Nothing else in Versolect
 * knows about that plugin.
 */
interface IntegrationInterface
{
    public function name(): string;

    /**
     * Version of the plugin, or null while it is not active.
     */
    public function version(): ?string;

    /**
     * Oldest version of the plugin that has everything this integration uses.
     */
    public function requires(): string;

    public function register(WordPressContextInterface $wp): void;
}
