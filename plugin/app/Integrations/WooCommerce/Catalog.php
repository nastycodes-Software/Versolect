<?php

declare(strict_types=1);

namespace Versolect\Integrations\WooCommerce;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Frontend\ContentLanguage;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Lists of products, and coupons for products.
 */
final class Catalog
{
    /** WooCommerce caches these lists of ids for the whole shop. */
    private const LISTS = [
        'wc_products_onsale' => 'wc_get_product_ids_on_sale',
        'wc_featured_products' => 'wc_get_featured_product_ids',
    ];

    private bool $isRaw = false;

    public function __construct(
        private Router $router,
        private TranslationRepositoryInterface $repository,
        private ContentTranslationService $content,
        private ContentLanguage $language,
        private Products $products
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        foreach (self::LISTS as $name => $build) {
            $wp->addFilter("pre_transient_{$name}", fn (mixed $value): mixed => $this->scopeList($value, $name, $build));
        }

        // It also is part of the name under which the result is cached.
        $wp->addFilter('woocommerce_shortcode_products_query', fn (array $query): array => $this->router->isFrontend()
            ? $query + ['lang' => $this->router->current()]
            : $query);

        foreach (['upsell_ids', 'cross_sell_ids'] as $field) {
            $wp->addFilter("woocommerce_product_get_{$field}", fn (mixed $ids): mixed
                => is_array($ids) && $ids !== [] && $this->router->isFrontend()
                    ? $this->products->translateIds($ids, $this->router->current())
                    : $ids);
        }

        // A coupon for a product is meant for all of its languages.
        foreach (['product_ids', 'excluded_product_ids'] as $field) {
            $wp->addFilter("woocommerce_coupon_get_{$field}", fn (mixed $ids): mixed => is_array($ids)
                ? $this->withTranslations('post', $ids)
                : $ids);
        }

        foreach (['product_categories', 'excluded_product_categories'] as $field) {
            $wp->addFilter("woocommerce_coupon_get_{$field}", fn (mixed $ids): mixed => is_array($ids)
                ? $this->withTranslations('term', $ids)
                : $ids);
        }

        // Brands of a coupon are read without a filter of WooCommerce.
        $wp->addFilter('get_post_metadata', [$this, 'brandsOfCoupon'], 10, 4);
    }

    public function brandsOfCoupon(mixed $value, mixed $id, mixed $key, mixed $isSingle): mixed
    {
        if (!in_array($key, ['product_brands', 'exclude_product_brands'], true) || $value !== null || $this->isRaw) {
            return $value;
        }

        $this->isRaw = true;

        try {
            $brands = get_post_meta((int) $id, $key, true);
        } finally {
            $this->isRaw = false;
        }

        return is_array($brands) && $brands !== [] && get_post_type((int) $id) === 'shop_coupon'
            // WordPress takes the first entry if one value was asked for.
            ? [$this->withTranslations('term', $brands)]
            : null;
    }

    /**
     * @param callable-string $build
     */
    private function scopeList(mixed $value, string $name, string $build): mixed
    {
        if ($this->isRaw || $value !== false || !$this->router->isFrontend()) {
            return $value;
        }

        $this->isRaw = true;

        try {
            $ids = function_exists($build) ? $build() : [];
        } finally {
            $this->isRaw = false;
        }

        $ids = array_map('intval', is_array($ids) ? $ids : []);
        _prime_post_caches($ids, false, true);

        return array_values(array_filter(
            $ids,
            fn (int $id): bool => $this->language->of('post', $id) === $this->router->current()
        ));
    }

    /**
     * @param 'post'|'term'     $type
     * @param array<int|string> $ids
     * @return list<int>
     */
    private function withTranslations(string $type, array $ids): array
    {
        $ids = array_map('intval', $ids);

        if ($ids !== []) {
            $this->repository->prime($type, $ids);
        }

        $all = [$ids];

        foreach ($ids as $id) {
            $all[] = $type === 'post' && get_post_type($id) === 'product_variation'
                ? $this->products->siblings($id)
                : array_column($this->content->getTranslations($type, $id), 'objectId');
        }

        return array_values(array_unique(array_merge(...$all)));
    }
}
