<?php

declare(strict_types=1);

namespace Versolect\Integrations\WooCommerce;

use Versolect\Domains\Translation\Contracts\ContentAdapterInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Every language of a variable product has the same variations. They have no
 * page and no language of their own, so nobody translates them one by one: a
 * common key connects them.
 */
final class Variations
{
    /** Id of the variation that was first; it has no such field itself. */
    private const KEY = '_versolect_variation';
    private const DESCRIPTION = '_variation_description';
    private const OWN = '/^(_versolect_.*|_edit_.*|_wp_.*|total_sales|_wc_(average_rating|rating_count|review_count))$/D';

    private bool $isRunning = false;
    /** @var array<int, true> Products being deleted or trashed, together with their variations. */
    private array $leaving = [];

    public function __construct(
        private ContentTranslationService $content,
        private ContentAdapterInterface $adapter,
        private Attributes $attributes
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        foreach (['woocommerce_new_product_variation', 'woocommerce_update_product_variation'] as $hook) {
            $wp->addAction($hook, [$this, 'sync'], 20);
        }

        $wp->addAction('versolect_synced', function (string $type, int $sourceId, int $targetId): void {
            if ($type === 'post' && get_post_type($sourceId) === 'product') {
                $this->syncAll($sourceId, $targetId);
            }
        }, 10, 3);

        foreach (['before_delete_post' => 'wp_delete_post', 'wp_trash_post' => 'wp_trash_post'] as $hook => $delete) {
            $wp->addAction($hook, function (int $id) use ($delete): void {
                $this->remove($id, $delete);
            }, 1);
        }

        $wp->addFilter('woocommerce_duplicate_product_exclude_meta', static fn (array $keys): array
            => [...$keys, self::KEY]);
    }

    /**
     * The same variation in the other languages.
     *
     * @return list<int>
     */
    public function siblings(int $variationId): array
    {
        $parents = array_column($this->content->getTranslations('post', wp_get_post_parent_id($variationId) ?: 0), 'objectId');
        $key = self::keyOf($variationId);

        return array_values(array_diff(
            array_keys(array_filter($this->keys($parents), static fn (int $other): bool => $other === $key)),
            [$variationId]
        ));
    }

    /**
     * The variation of another product that stands for the same.
     */
    public function counterpart(int $variationId, int $productId): ?int
    {
        $id = array_search(self::keyOf($variationId), $this->keys([$productId]), true);

        return $id === false ? null : $id;
    }

    /**
     * A variation was saved: pass it on to all languages.
     */
    public function sync(int $variationId): void
    {
        $productId = (int) wp_get_post_parent_id($variationId);

        if ($this->isRunning || $productId === 0) {
            return;
        }

        foreach ($this->content->getTranslations('post', $productId) as $language => $member) {
            if ($member['objectId'] !== $productId) {
                $this->copy($variationId, $productId, $member['objectId'], (string) $language);
                wc_delete_product_transients($member['objectId']);
            }
        }
    }

    /**
     * Give a translation the variations of its original.
     */
    public function syncAll(int $sourceId, int $targetId): void
    {
        $language = $this->content->getLanguage('post', $targetId);
        $sources = $this->keys([$sourceId]);

        if ($language === null) {
            return;
        }

        foreach (array_keys($sources) as $variationId) {
            $this->copy($variationId, $sourceId, $targetId, $language);
        }

        $this->isRunning = true;

        try {
            foreach (array_diff($this->keys([$targetId]), $sources) as $id => $key) {
                wp_delete_post($id, true);
            }
        } finally {
            $this->isRunning = false;
        }
    }

    private function copy(int $variationId, int $sourceId, int $targetId, string $language): void
    {
        $source = get_post($variationId);

        if (!($source instanceof \WP_Post) || in_array($source->post_status, ['trash', 'auto-draft'], true)) {
            return;
        }

        $id = $this->counterpart($variationId, $targetId);
        $isNew = $id === null;
        $columns = ['post_status' => $source->post_status, 'menu_order' => $source->menu_order];
        $previous = $this->isRunning;
        $this->isRunning = true;

        try {
            if ($id === null) {
                $id = wp_insert_post(wp_slash($columns + [
                    'post_type' => 'product_variation',
                    'post_parent' => $targetId,
                    'post_title' => get_the_title($targetId),
                    'post_author' => (int) $source->post_author,
                    'comment_status' => 'closed',
                    'ping_status' => 'closed',
                    'meta_input' => [self::KEY => (string) self::keyOf($variationId)],
                ]));
            } elseif (array_diff_assoc($columns, (array) get_post($id, ARRAY_A)) !== []) {
                wp_update_post(['ID' => $id] + $columns);
            }

            if ($id > 0) {
                $this->copyMeta($variationId, $id, $sourceId, $targetId, $language, $isNew);
                clean_post_cache($id);
                $store = \WC_Data_Store::load('product-variation');

                if ($store->has_callable('refresh_product_lookup_table')) {
                    $store->__call('refresh_product_lookup_table', [$id]);
                }
            }
        } finally {
            $this->isRunning = $previous;
        }
    }

    private function copyMeta(
        int $from,
        int $to,
        int $sourceId,
        int $targetId,
        string $language,
        bool $isNew
    ): void {
        $keys = array_unique([...$this->adapter->getMetaKeys('post', $from), ...$this->adapter->getMetaKeys('post', $to)]);

        foreach ($keys as $key) {
            if (preg_match(self::OWN, $key) === 1 || ($key === self::DESCRIPTION && !$isNew)) {
                continue;
            }

            $values = $this->adapter->getMetaValues('post', $from, $key);

            if (str_starts_with($key, 'attribute_')) {
                $values = array_map(
                    fn (mixed $value): mixed => $this->attributes
                        ->translateChoice([$key => $value], $sourceId, $targetId, $language)[$key],
                    $values
                );
            }

            // Loose, because the database returns numbers as strings.
            if ($values != $this->adapter->getMetaValues('post', $to, $key)) {
                $this->adapter->setMetaValues('post', $to, $key, $values);
            }
        }
    }

    /**
     * Without its variation in one language the others would come back.
     */
    private function remove(int $id, callable $delete): void
    {
        $type = get_post_type($id);

        if ($type === 'product') {
            // WooCommerce removes the variations with it. Other languages keep theirs.
            $this->leaving[$id] = true;

            return;
        }

        if ($type !== 'product_variation' || $this->isRunning || isset($this->leaving[(int) wp_get_post_parent_id($id)])) {
            return;
        }

        $siblings = $this->siblings($id);
        $this->isRunning = true;

        try {
            foreach ($siblings as $sibling) {
                $delete($sibling);
            }
        } finally {
            $this->isRunning = false;
        }
    }

    /**
     * @param array<int> $productIds
     * @return array<int, int> Id of a variation => its key.
     */
    private function keys(array $productIds): array
    {
        global $wpdb;

        $ids = array_values(array_filter(array_map('intval', $productIds)));

        if ($ids === []) {
            return [];
        }

        $keys = [];
        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        // One query for all products. $placeholders contains "%d" only.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID AS id, m.meta_value AS name FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
             WHERE p.post_type = 'product_variation' AND p.post_status <> 'trash' AND p.post_parent IN ({$placeholders})
             ORDER BY p.menu_order, p.ID",
            self::KEY,
            ...$ids
        ));
        // phpcs:enable

        foreach ($rows as $row) {
            $keys[(int) $row->id] = (int) ($row->name ?? $row->id);
        }

        return $keys;
    }

    private static function keyOf(int $variationId): int
    {
        return (int) get_post_meta($variationId, self::KEY, true) ?: $variationId;
    }
}
