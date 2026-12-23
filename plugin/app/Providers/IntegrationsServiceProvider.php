<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Content\StoredStrings;
use Versolect\Core\Container\Container;
use Versolect\Core\Plugin;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Frontend\LanguageSwitch;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\Integrations\AdvancedCustomFields;
use Versolect\Integrations\Compatibility\PolylangApi;
use Versolect\Integrations\Compatibility\WpmlApi;
use Versolect\Integrations\Compatibility\WpmlConfig;
use Versolect\Integrations\Elementor;
use Versolect\Integrations\Integrations;
use Versolect\Integrations\RankMath;
use Versolect\Integrations\References;
use Versolect\Integrations\SeoSitemaps;
use Versolect\Integrations\WooCommerce;
use Versolect\Integrations\YoastSeo;

/**
 * Other plugins, and code that was written for other translation plugins.
 */
final class IntegrationsServiceProvider implements ServiceProviderInterface
{
    private const SERVICES = [
        LanguageSwitch::class,
        StoredStrings::class,
        References::class,
        SeoSitemaps::class,
        WpmlConfig::class,
        PolylangApi::class,
        WpmlApi::class,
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
        // The files first: strings are identified by the name given last.
        $container->get(WpmlConfig::class)->register($wp);
        $container->get(Integrations::class)->register($wp);

        if (self::hasOtherTranslationPlugin()) {
            return;
        }

        require_once Plugin::path() . '/app/compat.php';
        $container->get(StoredStrings::class)->register($wp);
        $container->get(PolylangApi::class)->register($wp);
        $container->get(WpmlApi::class)->register($wp);

        // Everything that decides about the language of a request is ready now.
        $wp->addAction('plugins_loaded', static function () use ($container): void {
            $router = $container->get(Router::class);
            $language = $router->isFrontend()
                ? $container->get(LanguageManager::class)->findByCode($router->current())
                : null;

            foreach (
                [
                    'ICL_LANGUAGE_CODE' => $language->code ?? 'all',
                    'ICL_LANGUAGE_NAME' => $language->nativeName ?? '',
                    'ICL_LANGUAGE_NAME_EN' => $language->englishName ?? '',
                ] as $name => $value
            ) {
                if (!defined($name)) {
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- The names of WPML.
                    define($name, $value);
                }
            }

            if ($language !== null) {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A hook of Polylang.
                do_action('pll_language_defined', $language->code, pll_current_language(\OBJECT));
            }
        }, 6);
    }

    /**
     * Their own functions and hooks must win.
     */
    private static function hasOtherTranslationPlugin(): bool
    {
        return defined('POLYLANG_VERSION') || defined('ICL_SITEPRESS_VERSION') || class_exists('SitePress', false);
    }
}
