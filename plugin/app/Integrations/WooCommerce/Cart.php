<?php

declare(strict_types=1);

namespace Versolect\Integrations\WooCommerce;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Shows the cart in the language of the page. Visitors can change the language
 * at any time without losing anything.
 */
final class Cart
{
    /** What WooCommerce itself keeps for each item. The rest is from other plugins. */
    private const OWN_KEYS = [
        'key', 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'data_hash', 'line_tax_data',
        'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_tax',
    ];

    public function __construct(
        private Router $router,
        private TranslationRepositoryInterface $repository,
        private Attributes $attributes,
        private Variations $variations
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        // Before plugins that change prices read the cart.
        $wp->addAction('woocommerce_cart_loaded_from_session', function (\WC_Cart $cart): void {
            $items = $cart->get_cart_contents();
            $translated = $this->translate($items, $cart->generate_cart_id(...));

            if (array_keys($translated) !== array_keys($items)) {
                $cart->set_cart_contents($translated);
            }
        }, 1);
    }

    /**
     * @param array<string, array<string, mixed>>                                    $items
     * @param callable(int, int, array<string, mixed>, array<string, mixed>): string $key Builds the key of an item.
     * @return array<string, array<string, mixed>>
     */
    public function translate(array $items, callable $key): array
    {
        if (!$this->router->isFrontend() || $items === []) {
            return $items;
        }

        $language = $this->router->current();
        $products = $this->repository->translationsOf(
            'post',
            array_map('intval', array_column($items, 'product_id')),
            $language
        );
        $result = [];

        foreach ($items as $id => $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $translation = $products[$productId] ?? $productId;
            $new = $translation === $productId ? null : $this->item($item, $translation, $language);

            if ($new !== null) {
                $id = $key(
                    $translation,
                    (int) $new['variation_id'],
                    (array) $new['variation'],
                    array_diff_key($new, array_flip(self::OWN_KEYS))
                );
                $item = ['key' => $id] + $new;
            }

            if (isset($result[$id])) {
                // The same product was added in two languages.
                $item['quantity'] = $result[$id]['quantity'] + $item['quantity'];
            }

            $result[$id] = $item;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>|null Null keeps the item in its language.
     */
    private function item(array $item, int $productId, string $language): ?array
    {
        $variationId = (int) ($item['variation_id'] ?? 0);
        $counterpart = $variationId === 0 ? 0 : $this->variations->counterpart($variationId, $productId);
        $product = $counterpart === null ? null : wc_get_product($counterpart ?: $productId);

        // Drafts cannot be bought, but what is in the cart can.
        if (!($product instanceof \WC_Product) || get_post_status($productId) !== 'publish' || !$product->is_purchasable()) {
            return null;
        }

        return [
            'product_id' => $productId,
            'variation_id' => (int) $counterpart,
            'variation' => $this->attributes->translateChoice(
                (array) ($item['variation'] ?? []),
                (int) $item['product_id'],
                $productId,
                $language
            ),
            'data' => $product,
            'data_hash' => wc_get_cart_item_data_hash($product),
        ] + $item;
    }
}
