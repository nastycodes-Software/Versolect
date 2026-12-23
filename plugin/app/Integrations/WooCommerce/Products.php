<?php

declare(strict_types=1);

namespace Versolect\Integrations\WooCommerce;

use Versolect\Content\Exchange\MoreTexts;
use Versolect\Content\Exchange\TextProviderInterface;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Keeps the data of a product identical in all languages and its texts
 * independent.
 */
final class Products implements TextProviderInterface
{
    private const SHARED = [
        '_sku', '_global_unique_id', '_mpn', '_regular_price', '_sale_price', '_price', '_sale_price_dates_from',
        '_sale_price_dates_to', '_tax_status', '_tax_class', '_manage_stock', '_backorders', '_low_stock_amount',
        '_sold_individually', '_weight', '_length', '_width', '_height', '_upsell_ids', '_crosssell_ids', '_children',
        '_virtual', '_downloadable', '_download_limit', '_download_expiry', '_downloadable_files', '_stock',
        '_stock_status', '_product_image_gallery', '_default_attributes', '_product_attributes', '_product_version',
        '_customs_commodity_code', '_customs_country_of_origin', '_cogs_total_value', '_product_url',
    ];
    private const TEXTS = ['_purchase_note', '_button_text', '_customs_description'];
    /** Every language counts its own reviews and sales. */
    private const OWN = ['total_sales', '_wc_average_rating', '_wc_rating_count', '_wc_review_count'];
    private const TAXONOMIES = ['product_type', 'product_visibility', 'product_shipping_class'];

    /** @var array<int, true> Products whose stock is being changed. */
    private array $stockChanged = [];

    public function __construct(
        private TranslationRepositoryInterface $repository,
        private ContentTranslationService $content,
        private Attributes $attributes,
        private Variations $variations,
        private MoreTexts $texts
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $this->texts->add('attributes', $this);
        $wp->addFilter('versolect_translatable_meta', static fn (array $keys, string $type): array
            => $type === 'post' ? [...$keys, ...self::TEXTS] : $keys, 10, 2);
        $wp->addFilter('versolect_sync_meta', [$this, 'isSynced'], 10, 5);
        $wp->addFilter('versolect_sync_meta_value', [$this, 'translateValue'], 10, 5);
        $wp->addFilter('versolect_sync_taxonomy', static fn (bool $isIncluded, string $taxonomy): bool
            => $isIncluded || in_array($taxonomy, self::TAXONOMIES, true) || str_starts_with($taxonomy, 'pa_'), 10, 2);
        // The stock changes when a customer orders, who may not edit products.
        $wp->addFilter('versolect_may_sync', static fn (bool $isAllowed, string $type, int $id): bool
            => $isAllowed || ($type === 'post' && get_post_type($id) === 'product'), 10, 3);

        $wp->addAction('versolect_before_sync', function (string $type, int $sourceId, int $targetId): void {
            if ($type === 'post' && get_post_type($sourceId) === 'product') {
                $this->attributes->createTerms($sourceId, [(string) $this->content->getLanguage('post', $targetId)]);
            }
        }, 10, 3);
        // Before LiveSync looks for the translations of the terms.
        $wp->addAction('set_object_terms', function (mixed $id, mixed $terms, mixed $ttIds, string $taxonomy): void {
            if (str_starts_with($taxonomy, 'pa_') && get_post_type((int) $id) === 'product') {
                $this->attributes->createTerms(
                    (int) $id,
                    array_keys($this->content->getTranslations('post', (int) $id)),
                    $taxonomy
                );
            }
        }, 5, 4);

        foreach (['woocommerce_new_product', 'woocommerce_update_product'] as $hook) {
            $wp->addAction($hook, fn (int $id) => $this->refresh($this->siblings($id)), 20);
        }

        $wp->addAction('versolect_synced', function (string $type, int $sourceId, int $targetId): void {
            if ($type === 'post' && get_post_type($targetId) === 'product') {
                $this->refresh([$targetId]);
            }
        }, 20, 3);

        $wp->addFilter('woocommerce_update_product_stock_query', [$this, 'changeStockTogether'], 10, 2);
        $wp->addFilter('woocommerce_query_for_reserved_stock', [$this, 'countReservedTogether'], 10, 2);
        $wp->addAction('woocommerce_updated_product_stock', [$this, 'stockHasChanged']);
        $wp->addAction('shutdown', [$this, 'stockHasChanged'], 5);

        foreach (
            [
                'wc_product_has_unique_sku' => '_sku',
                'wc_product_has_global_unique_id' => '_global_unique_id',
            ] as $hook => $key
        ) {
            $wp->addFilter($hook, fn (mixed $isTaken, mixed $id, mixed $value): bool
                => (bool) $isTaken && $this->isTakenByAnother((int) $id, $key, (string) $value), 10, 3);
        }
    }

    public function isSynced(bool $isIncluded, string $key, string $type, bool $withText, int $id = 0): bool
    {
        $rule = match (true) {
            in_array($key, self::SHARED, true) => true,
            in_array($key, self::TEXTS, true) => $withText,
            in_array($key, self::OWN, true) => false,
            default => null,
        };

        return $rule === null || $type !== 'post' || get_post_type($id) !== 'product' ? $isIncluded : $rule;
    }

    public function translateValue(mixed $value, string $key, string $language, int $sourceId, int $targetId): mixed
    {
        if (!in_array($key, ['_upsell_ids', '_crosssell_ids', '_children', '_default_attributes', '_product_attributes'], true)) {
            return $value;
        }

        if (!is_array($value) || get_post_type($sourceId) !== 'product') {
            return $value;
        }

        return match ($key) {
            '_product_attributes' => $this->attributes->merge($value, $targetId),
            '_default_attributes' => $this->attributes->translateChoice($value, $sourceId, $targetId, $language),
            // Drafts too: WooCommerce shows published products only.
            default => $this->translateIds($value, $language),
        };
    }

    /**
     * @param array<mixed> $ids
     * @return array<mixed>
     */
    public function translateIds(array $ids, string $language): array
    {
        $list = array_map('intval', array_filter($ids, 'is_numeric'));
        $translations = $this->repository->translationsOf('post', $list, $language);

        return array_map(static fn (mixed $id): mixed => is_numeric($id) ? $translations[(int) $id] ?? $id : $id, $ids);
    }

    /**
     * The other languages of a product or a variation.
     *
     * @return list<int>
     */
    public function siblings(int $id): array
    {
        if (get_post_type($id) === 'product_variation') {
            return $this->variations->siblings($id);
        }

        return array_values(array_diff(
            array_column($this->content->getTranslations('post', $id), 'objectId'),
            [$id]
        ));
    }

    /**
     * One statement for all languages, so orders at the same time cannot
     * overwrite each other.
     */
    public function changeStockTogether(string $sql, mixed $id): string
    {
        $id = (int) $id;
        $siblings = $this->siblings($id);
        $condition = "post_id = {$id} AND";

        if ($siblings === [] || !str_contains($sql, $condition)) {
            return $sql;
        }

        foreach ($siblings as $sibling) {
            // A product that had no stock so far has no row to change.
            add_post_meta($sibling, '_stock', (string) get_post_meta($id, '_stock', true), true);
            $this->stockChanged[$sibling] = true;
        }

        return str_replace($condition, 'post_id IN (' . implode(', ', [$id, ...$siblings]) . ') AND', $sql);
    }

    public function countReservedTogether(string $sql, mixed $id): string
    {
        $siblings = $this->siblings((int) $id);

        return $siblings === [] ? $sql : (string) preg_replace(
            '/(`product_id`)\s*=\s*' . (int) $id . '\b/',
            '$1 IN (' . implode(', ', [(int) $id, ...$siblings]) . ')',
            $sql
        );
    }

    public function stockHasChanged(): void
    {
        $changed = array_keys($this->stockChanged);
        $this->stockChanged = [];
        $this->refresh($changed);
    }

    /**
     * WooCommerce keeps prices and stock a second time for sorting, and caches
     * products.
     *
     * @param list<int> $ids
     */
    public function refresh(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $store = \WC_Data_Store::load('product');

        foreach ($ids as $id) {
            clean_post_cache($id);

            if ($store->has_callable('refresh_product_lookup_table')) {
                $store->__call('refresh_product_lookup_table', [$id]);
            }

            wc_delete_product_transients($id);
        }
    }

    public function read(string $objectType, int $id): array
    {
        return $objectType === 'post' && get_post_type($id) === 'product' ? $this->attributes->texts($id) : [];
    }

    public function write(string $objectType, int $sourceId, int $id, array $texts): void
    {
        $this->attributes->saveTexts($sourceId, $id, $texts);
        $this->variations->syncAll($sourceId, $id);
        $this->refresh([$id]);
    }

    public function replaces(string $objectType, int $id): array
    {
        return [];
    }

    /**
     * Translations share the number of a product.
     */
    private function isTakenByAnother(int $id, string $key, string $value): bool
    {
        global $wpdb;

        // Must see a product that was saved a moment ago.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $holders = array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
             WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_status <> 'trash'
               AND p.post_type IN ('product', 'product_variation')",
            $key,
            $value
        )));

        return array_diff($holders, [$id, ...$this->siblings($id)]) !== [];
    }
}
