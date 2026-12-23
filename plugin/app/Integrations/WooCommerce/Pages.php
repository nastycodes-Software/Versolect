<?php

declare(strict_types=1);

namespace Versolect\Integrations\WooCommerce;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Infrastructure\WordPress\Request;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Shop, cart, checkout and account in the language of the visitor.
 */
final class Pages
{
    private const PAGES = ['shop', 'cart', 'checkout', 'myaccount', 'terms'];

    private bool $isRaw = false;

    public function __construct(private Router $router, private ContentTranslationService $content)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        foreach (self::PAGES as $page) {
            $wp->addFilter("option_woocommerce_{$page}_page_id", [$this, 'translate']);
        }

        $wp->addFilter('versolect_url_bases', [$this, 'shopAddress']);
        $wp->addFilter('versolect_follow_referer', static fn (bool $follows): bool => $follows || self::isBackground());
        // Browsers keep the small cart. Each language needs its own copy.
        $wp->addFilter('woocommerce_cart_fragment_name', fn (string $name): string => $this->router->isFrontend()
            ? "{$name}_{$this->router->current()}"
            : $name);
    }

    public function translate(mixed $id): mixed
    {
        // Until then WooCommerce derives rewrite rules from it, and those are
        // the same for all languages.
        if ($this->isRaw || (int) $id <= 0 || did_action('wp_loaded') === 0 || !$this->router->isFrontend()) {
            return $id;
        }

        return $this->published((int) $id)[$this->router->current()] ?? $id;
    }

    /**
     * The shop is an archive, and WordPress knows only one address for it.
     *
     * @param array<string, array<string, string>> $bases
     * @return array<string, array<string, string>>
     */
    public function shopAddress(array $bases): array
    {
        $this->isRaw = true;
        $shop = (int) get_option('woocommerce_shop_page_id');
        $this->isRaw = false;
        $address = $shop > 0 ? (string) get_page_uri($shop) : '';

        if ($address !== '') {
            $bases[$address] = array_filter(array_map(
                static fn (int $id): string => (string) get_page_uri($id),
                array_diff($this->published($shop), [$shop])
            ));
        }

        return $bases;
    }

    /**
     * Requests of WooCommerce's scripts, which name no language.
     */
    private static function isBackground(): bool
    {
        $path = Request::query('rest_route') ?? Request::uri();

        return Request::query('wc-ajax') !== null || str_contains($path, '/wc/store/') || str_ends_with($path, '/wc/store');
    }

    /**
     * @return array<string, int> Language code => id of the page.
     */
    private function published(int $id): array
    {
        return array_filter(
            array_map(
                static fn (array $member): int => $member['objectId'],
                $this->content->getTranslations('post', $id)
            ),
            static fn (int $page): bool => get_post_status($page) === 'publish'
        );
    }
}
