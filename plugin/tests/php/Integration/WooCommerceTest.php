<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Content\Exchange\MoreTexts;
use Versolect\Core\Plugin;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Integrations\WooCommerce;
use Versolect\Integrations\WooCommerce\Cart;
use Versolect\Integrations\WooCommerce\Orders;
use Versolect\Integrations\WooCommerce\Variations;

/**
 * A shop, with stand-ins for WooCommerce. The queries and hooks are the same.
 */
final class WooCommerceTest extends PluginTestCase
{
    private const TYPES = ['product', 'product_variation', 'shop_coupon'];
    private const TAXONOMIES = ['product_cat', 'product_tag', 'product_type', 'pa_color'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->standIn('woocommerce');
        register_post_type('product', ['public' => true, 'supports' => ['title', 'editor', 'custom-fields']]);
        register_post_type('product_variation', ['public' => false]);
        register_post_type('shop_coupon', ['public' => false]);

        foreach (self::TAXONOMIES as $taxonomy) {
            register_taxonomy($taxonomy, 'product', ['public' => $taxonomy !== 'product_type']);
        }

        $this->settings(['enabledPostTypes' => ['post', 'page', 'product'], 'enabledTaxonomies' => ['category', ...self::TAXONOMIES]]);
        $this->start(new WooCommerce(Plugin::app()->container(), $this->get(SettingsManager::class)));
    }

    protected function tearDown(): void
    {
        array_map('unregister_taxonomy', self::TAXONOMIES);
        array_map('unregister_post_type', self::TYPES);
        parent::tearDown();
    }

    public function test_data_is_shared_and_texts_are_not(): void
    {
        $other = $this->translated(['en' => 'vl-cap', 'de' => 'vl-muetze'], ['post_type' => 'product']);
        [$en, $de] = $this->product([
            '_price' => '20', '_sku' => 'CAP-1', '_stock' => '5', 'total_sales' => '7', '_purchase_note' => 'Thanks',
            '_upsell_ids' => [$other['en']],
        ]);
        $this->assertSame(['20', 'CAP-1', '5', '', 'Thanks'], array_map(
            static fn (string $key): string => (string) get_post_meta($de, $key, true),
            ['_price', '_sku', '_stock', 'total_sales', '_purchase_note']
        ));
        $this->assertSame([$other['de']], get_post_meta($de, '_upsell_ids', true));

        update_post_meta($de, '_purchase_note', 'Danke');
        update_post_meta($en, '_price', '25');
        wp_update_post(['ID' => $en, 'post_title' => 'Shirt 2']);
        $this->assertSame('25', get_post_meta($de, '_price', true));
        $this->assertSame('Danke', get_post_meta($de, '_purchase_note', true));

        $this->assertFalse(apply_filters('wc_product_has_unique_sku', true, $de, 'CAP-1'));
        $this->assertTrue(apply_filters('wc_product_has_unique_sku', true, $other['en'], 'CAP-1'));
    }

    public function test_stock_changes_in_all_languages_at_once(): void
    {
        [$en, $de] = $this->product(['_stock' => '5']);
        [$other] = $this->product(['_stock' => '5']);
        // Not with delete_post_meta(), which would remove it from all languages.
        $GLOBALS['wpdb']->delete($GLOBALS['wpdb']->postmeta, ['post_id' => $de, 'meta_key' => '_stock']);
        wp_cache_delete($de, 'post_meta');
        \WC_Data_Store::$refreshed = [];
        // A visitor who may not edit anything.
        wp_set_current_user(0);
        vl_test_decrease_stock($en, 2);

        $this->assertEquals([3, 3, 5], array_map(
            static fn (int $id): float => (float) get_post_meta($id, '_stock', true),
            [$en, $de, $other]
        ));
        $this->assertSame([$de], \WC_Data_Store::$refreshed);
        $this->assertSame(
            "stock_table.`product_id` IN ({$en}, {$de}) AND stock_table.`order_id` != 1",
            apply_filters(
                'woocommerce_query_for_reserved_stock',
                "stock_table.`product_id` = {$en} AND stock_table.`order_id` != 1",
                $en
            )
        );
    }

    public function test_attributes_and_variations(): void
    {
        $red = (int) wp_insert_term('Red', 'pa_color', ['slug' => 'vl-red'])['term_id'];
        $this->content->setLanguage('term', $red, 'en');
        $rot = $this->content->createTranslation('term', $red, 'de');
        wp_update_term($rot, 'pa_color', ['slug' => 'vl-rot', 'name' => 'Rot']);
        $en = $this->post(['post_type' => 'product', 'post_title' => 'Shirt']);
        $this->content->setLanguage('post', $en, 'en');
        wp_set_object_terms($en, [$red], 'pa_color');
        update_post_meta($en, '_product_attributes', [
            'pa_color' => ['name' => 'pa_color', 'value' => '', 'is_taxonomy' => 1],
            'size' => ['name' => 'Size', 'value' => 'Small | Large', 'is_taxonomy' => 0],
        ]);
        $small = $this->variation($en, 'Small', 1);
        $large = $this->variation($en, 'Large', 2);
        $de = $this->content->createTranslation('post', $en, 'de');

        $texts = $this->get(MoreTexts::class);
        $texts->write('post', $en, $de, [
            'attributes.size.name' => 'Größe', 'attributes.size.0' => 'Klein', 'attributes.size.1' => 'Groß',
        ]);
        $attributes = get_post_meta($de, '_product_attributes', true);
        $this->assertSame(['Größe', 'Klein | Groß'], [$attributes['size']['name'], $attributes['size']['value']]);

        $variations = $this->get(Variations::class);
        $klein = $variations->counterpart($small, $de);
        $gross = $variations->counterpart($large, $de);
        $this->assertCount(2, $this->variationsOf($de));
        $this->assertSame(['Klein', 'vl-rot', '10'], $this->values((int) $klein));
        $this->assertSame(['Groß', 'vl-rot', '10'], $this->values((int) $gross));
        $this->assertSame([$small], $variations->siblings((int) $klein));

        // Changes, deletion and stock follow; the description does not.
        update_post_meta((int) $klein, '_variation_description', 'Passt');
        update_post_meta($small, '_price', '12');
        do_action('woocommerce_update_product_variation', $small);
        $this->assertSame(['Klein', 'vl-rot', '12'], $this->values((int) $klein));
        $this->assertSame('Passt', get_post_meta((int) $klein, '_variation_description', true));
        update_post_meta($small, '_stock', '4');
        vl_test_decrease_stock($small, 1);
        $this->assertEquals(3, (float) get_post_meta((int) $klein, '_stock', true));

        wp_delete_post((int) $gross, true);
        $this->assertNull(get_post($large));
        $new = $this->variation($en, 'Large', 3);
        do_action('woocommerce_new_product_variation', $new);
        $this->assertNotNull($variations->counterpart($new, $de));

        // Without the translation the original keeps its variations.
        wp_delete_post($de, true);
        $this->assertCount(2, $this->variationsOf($en));
    }

    public function test_attributes_get_missing_translations(): void
    {
        $blue = (int) wp_insert_term('Vl Blue', 'pa_color')['term_id'];
        $this->content->setLanguage('term', $blue, 'en');
        [$en, $de] = $this->product([]);
        $this->actAs('administrator');
        wp_set_object_terms($en, [$blue], 'pa_color');
        $terms = wp_get_object_terms($de, 'pa_color', ['fields' => 'ids']);
        $this->assertCount(1, $terms);
        $this->assertSame('de', versolect_language_of('term', $terms[0]));
    }

    public function test_pages_of_the_shop(): void
    {
        $shop = $this->translated(['en' => 'vl-shop', 'de' => 'vl-laden'], ['post_type' => 'page']);
        $cart = $this->translated(['en' => 'vl-cart', 'de' => 'vl-korb'], ['post_type' => 'page']);
        update_option('woocommerce_shop_page_id', $shop['en']);
        update_option('woocommerce_cart_page_id', $cart['en']);
        $this->assertSame($cart['en'], (int) get_option('woocommerce_cart_page_id'));
        $this->visit('/de/');
        $this->assertSame($cart['de'], (int) get_option('woocommerce_cart_page_id'));
        $this->visit('/fr/');
        $this->assertSame($cart['en'], (int) get_option('woocommerce_cart_page_id'));
        $this->assertSame('vl_fragments_fr', apply_filters('woocommerce_cart_fragment_name', 'vl_fragments'));

        $router = $this->get(Router::class);
        $this->assertSame($this->home() . '/de/vl-laden/', $router->localize($this->home() . '/vl-shop/', 'de'));
        $this->assertSame($this->home() . '/de/vl-laden/page/2/', $router->localize($this->home() . '/vl-shop/page/2/', 'de'));
        // Pages below the shop have an address of their own.
        $this->assertSame($this->home() . '/de/vl-shop/size/', $router->localize($this->home() . '/vl-shop/size/', 'de'));
    }

    public function test_cart_follows_the_language(): void
    {
        [$en, $de] = $this->product(['_price' => '20']);
        [$draft, $entwurf] = $this->product(['_price' => '9']);
        wp_update_post(['ID' => $entwurf, 'post_status' => 'draft']);
        $item = static fn (int $id, int $quantity, array $more = []): array => $more + [
            'key' => "k{$id}", 'product_id' => $id, 'variation_id' => 0, 'variation' => [], 'quantity' => $quantity,
            'data' => new \WC_Product($id), 'data_hash' => 'x',
        ];
        $items = ["k{$en}" => $item($en, 2, ['gift' => 'yes']), "k{$draft}" => $item($draft, 1), "k{$de}" => $item($de, 3, ['gift' => 'yes'])];
        $key = static fn (int $id, int $variation, array $chosen, array $data): string => "k{$id}";
        $cart = $this->get(Cart::class);
        $this->assertSame($items, $cart->translate($items, $key));

        $this->visit('/de/');
        $german = $cart->translate($items, $key);
        $this->assertSame(["k{$de}", "k{$draft}"], array_keys($german));
        $this->assertSame(5, $german["k{$de}"]['quantity']);
        $this->assertSame('yes', $german["k{$de}"]['gift']);
        $this->assertSame($de, $german["k{$de}"]['data']->get_id());
    }

    public function test_orders_and_their_emails(): void
    {
        $orders = $this->get(Orders::class);
        $this->visit('/de/');
        $order = new \WC_Order();
        do_action('woocommerce_before_order_object_save', $order);
        $this->assertSame('de', $order->get_meta(Orders::LANGUAGE));

        // Later somebody ships it in the admin.
        remove_filter('versolect_is_frontend', '__return_true');
        $this->get(Router::class)->reset();
        $customer = new \WC_Email(true);
        $admin = new \WC_Email(false);
        $order2 = new \WC_Order(5, 'processing');
        $order2->meta[Orders::LANGUAGE] = 'fr';
        $orders->follow(['vl_test_shipped']);
        $seen = [];
        add_action('vl_test_shipped_notification', static function () use (&$seen, $customer, $admin): void {
            $seen = [$customer->locale(), versolect_current_language(), $admin->locale()];
        });
        $before = determine_locale();
        do_action('vl_test_shipped_notification', $order2);
        $this->assertSame(['fr_FR', null, $before], $seen);
        $this->assertSame($before, determine_locale());
        // Without an order in the admin WooCommerce decides.
        $this->assertSame('site', $customer->locale());
    }

    public function test_lists_and_coupons(): void
    {
        [$en, $de] = $this->product(['_sale_price' => '5']);
        delete_transient('wc_products_onsale');
        $this->assertContains($en, wc_get_product_ids_on_sale());
        $this->visit('/de/');
        $this->assertContains($de, wc_get_product_ids_on_sale());
        $this->assertNotContains($en, wc_get_product_ids_on_sale());
        $this->assertSame('de', apply_filters('woocommerce_shortcode_products_query', [])['lang']);

        $this->assertEqualsCanonicalizing([$en, $de], apply_filters('woocommerce_coupon_get_product_ids', [$en]));
        $this->assertSame([], apply_filters('woocommerce_coupon_get_product_ids', []));
        $category = (int) wp_insert_term('Vl Hats', 'product_cat')['term_id'];
        $this->content->setLanguage('term', $category, 'en');
        $german = $this->content->createTranslation('term', $category, 'de');
        $coupon = $this->post(['post_type' => 'shop_coupon']);
        update_post_meta($coupon, 'product_brands', [$category]);
        $this->assertEqualsCanonicalizing([$category, $german], get_post_meta($coupon, 'product_brands', true));
        $this->assertSame('', get_post_meta($coupon, 'exclude_product_brands', true));
    }

    public function test_texts_of_the_shop(): void
    {
        global $wpdb;

        // Temporary tables do not end the transaction.
        $wpdb->query("CREATE TEMPORARY TABLE {$wpdb->prefix}woocommerce_tax_rates (tax_rate_id INT, tax_rate_name TEXT)");
        $wpdb->query("INSERT INTO {$wpdb->prefix}woocommerce_tax_rates VALUES (3, 'VAT')");
        $this->saveString('WooCommerce', 'attribute.color', 'Farbe');
        $this->saveString('WooCommerce', 'tax.3', 'MwSt.');
        $this->visit('/de/');
        $this->assertSame('Farbe', apply_filters('woocommerce_attribute_label', 'Color', 'pa_color'));
        $this->assertSame('Color', apply_filters('woocommerce_attribute_label', 'Color', 'color'));
        $this->assertSame('MwSt.', apply_filters('woocommerce_rate_label', 'VAT', 3));
        $wpdb->query("DROP TEMPORARY TABLE {$wpdb->prefix}woocommerce_tax_rates");
    }

    /**
     * @param array<string, mixed> $meta
     * @return array{int, int} The product in English and in German.
     */
    private function product(array $meta): array
    {
        $en = $this->post(['post_type' => 'product', 'post_title' => 'Shirt']);

        foreach ($meta as $key => $value) {
            update_post_meta($en, $key, $value);
        }

        $this->content->setLanguage('post', $en, 'en');
        $de = $this->content->createTranslation('post', $en, 'de');
        wp_update_post(['ID' => $de, 'post_status' => 'publish']);

        return [$en, $de];
    }

    private function variation(int $parent, string $size, int $order): int
    {
        return $this->post([
            'post_type' => 'product_variation', 'post_parent' => $parent, 'menu_order' => $order,
            'meta_input' => ['attribute_size' => $size, 'attribute_pa_color' => 'vl-red', '_price' => '10'],
        ]);
    }

    /** @return list<string> */
    private function values(int $variation): array
    {
        return array_map(
            static fn (string $key): string => (string) get_post_meta($variation, $key, true),
            ['attribute_size', 'attribute_pa_color', '_price']
        );
    }

    /** @return list<int> */
    private function variationsOf(int $product): array
    {
        return get_posts(['post_type' => 'product_variation', 'post_parent' => $product, 'fields' => 'ids', 'posts_per_page' => -1]);
    }
}
