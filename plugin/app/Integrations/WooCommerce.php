<?php

declare(strict_types=1);

namespace Versolect\Integrations;

use Versolect\Core\Container\Container;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\Integrations\WooCommerce\Cart;
use Versolect\Integrations\WooCommerce\Catalog;
use Versolect\Integrations\WooCommerce\Orders;
use Versolect\Integrations\WooCommerce\Pages;
use Versolect\Integrations\WooCommerce\Products;
use Versolect\Integrations\WooCommerce\ShopTexts;
use Versolect\Integrations\WooCommerce\Variations;

/**
 * WooCommerce. A product has one entry per language; price, stock and
 * everything else that is not text is the same in all of them.
 */
final class WooCommerce implements IntegrationInterface
{
    public function __construct(private Container $container, private SettingsManager $settings)
    {
    }

    public function name(): string
    {
        return 'WooCommerce';
    }

    public function version(): ?string
    {
        // The constant follows a little later than the class.
        return class_exists('WooCommerce', false)
            ? (string) (get_class_vars('WooCommerce')['version'] ?? '1.0')
            : null;
    }

    public function requires(): string
    {
        return '10.8';
    }

    public function register(WordPressContextInterface $wp): void
    {
        foreach ([Pages::class, ShopTexts::class, Orders::class] as $class) {
            $this->container->get($class)->register($wp);
        }

        if (!in_array('product', $this->settings->get()->enabledPostTypes, true)) {
            return;
        }

        foreach ([Products::class, Variations::class, Catalog::class, Cart::class] as $class) {
            $this->container->get($class)->register($wp);
        }

        // A product in German needs its categories and attributes in German.
        $wp->addAction('init', function (): void {
            $this->settings->require('term', [
                'product_cat',
                'product_tag',
                'product_brand',
                ...array_values(wc_get_attribute_taxonomy_names()),
            ]);
        }, 1);
    }
}
