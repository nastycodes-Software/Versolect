<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\Integrations\IntegrationInterface;

/**
 * Tests with hooks that must be gone afterwards, for plugins that are not
 * active on the site. Small stand-ins take their place; see Support/Plugins.
 */
abstract class PluginTestCase extends IntegrationTestCase
{
    /** @var array<string, \WP_Hook> */
    private array $hooks = [];

    protected function setUp(): void
    {
        foreach ($GLOBALS['wp_filter'] as $name => $hook) {
            $this->hooks[$name] = clone $hook;
        }

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $GLOBALS['wp_filter'] = $this->hooks;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    protected function get(string $class): object
    {
        return Plugin::app()->container()->get($class);
    }

    protected function start(IntegrationInterface $integration): void
    {
        $integration->register($this->get(WordPressContextInterface::class));
    }

    protected function saveString(string $context, string $name, string $german): void
    {
        $this->get(StringManager::class)->save(TranslatableString::key($context, $name), 'de', $german);
    }

    protected function standIn(string $name): void
    {
        $file = dirname(__DIR__) . "/Support/Plugins/{$name}.php";
        $isDefined = match ($name) {
            'acf' => function_exists('acf_get_field'),
            'elementor' => class_exists(\Elementor\Plugin::class, false),
            'woocommerce' => class_exists('WC_Product'),
            'yoast' => function_exists('YoastSEO'),
        };

        if ($isDefined && !in_array($file, get_included_files(), true)) {
            self::markTestSkipped('The real plugin is active; see tests/php/Plugins.');
        }

        require_once $file;
    }
}
