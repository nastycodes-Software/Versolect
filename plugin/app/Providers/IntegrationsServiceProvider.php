<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\Integrations\AdvancedCustomFields;
use Versolect\Integrations\Elementor;
use Versolect\Integrations\Integrations;
use Versolect\Integrations\RankMath;
use Versolect\Integrations\References;
use Versolect\Integrations\SeoSitemaps;
use Versolect\Integrations\WooCommerce;
use Versolect\Integrations\YoastSeo;

/**
 * Other plugins that Versolect works together with.
 */
final class IntegrationsServiceProvider implements ServiceProviderInterface
{
    private const SERVICES = [
        References::class,
        SeoSitemaps::class,
        WooCommerce\Attributes::class,
        WooCommerce\Variations::class,
        WooCommerce\Products::class,
        WooCommerce\Pages::class,
        WooCommerce\Catalog::class,
        WooCommerce\Cart::class,
        WooCommerce\Orders::class,
        WooCommerce\ShopTexts::class,
    ];

    public function register(Container $container): void
    {
        foreach (self::SERVICES as $class) {
            $container->singleton($class);
        }

        $container->singleton(Integrations::class, static fn (Container $c): Integrations => new Integrations([
            new WooCommerce($c, $c->get(SettingsManager::class)),
            $c->get(AdvancedCustomFields::class),
            $c->get(Elementor::class),
            $c->get(YoastSeo::class),
            $c->get(RankMath::class),
        ]));
    }

    public function boot(Container $container): void
    {
        $wp = $container->get(WordPressContextInterface::class);
        $container->get(Integrations::class)->register($wp);
    }
}
