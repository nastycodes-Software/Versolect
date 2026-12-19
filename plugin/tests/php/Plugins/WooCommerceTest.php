<?php

declare(strict_types=1);

namespace Versolect\Tests\Plugins;

use Versolect\Core\Plugin;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\Integrations\WooCommerce\Cart;
use Versolect\Integrations\WooCommerce\Catalog;
use Versolect\Integrations\WooCommerce\Orders;
use Versolect\Integrations\WooCommerce\Products;
use Versolect\Integrations\WooCommerce\Variations;
use Versolect\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\RequiresFunction;

/**
 * A shop with the real WooCommerce, used through its own functions.
 */
#[RequiresFunction('WC')]
final class WooCommerceTest extends IntegrationTestCase
{
    private static bool $isRegistered = false;

    public static function setUpBeforeClass(): void
    {
        // The site decides at its start whether products have languages.
        self::$isRegistered = in_array('product', self::service(SettingsManager::class)->get()->enabledPostTypes, true);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings(['enabledPostTypes' => ['post', 'page', 'product']]);

        if (!self::$isRegistered) {
            foreach ([Products::class, Variations::class, Catalog::class, Cart::class] as $class) {
                self::service($class)->register(self::service(WordPressContextInterface::class));
            }

            self::service(SettingsManager::class)->require('term', ['product_cat', 'product_tag', 'product_brand']);
            self::$isRegistered = true;
        }

        update_option('woocommerce_manage_stock', 'yes');
        wc_load_cart();
        WC()->cart->empty_cart();
    }

    public function test_products_share_price_sku_and_stock(): void
    {
        [$en, $de] = $this->product(['regular_price' => '20', 'sku' => 'VL-CAP', 'manage_stock' => true, 'stock_quantity' => 5]);
        $german = wc_get_product($de);
        $this->assertSame(['20', 'VL-CAP', 5], [$german->get_price(), $german->get_sku(), $german->get_stock_quantity()]);

        // Saving the translation must not fail because its SKU exists.
        $german->set_name('Mütze');
        $german->save();
        $this->assertSame('VL-CAP', wc_get_product($de)->get_sku());

        $original = wc_get_product($en);
        $original->set_regular_price('30');
        $original->set_sale_price('25');
        $original->save();
        $this->assertSame(['25', '30', 'Mütze'], [
            wc_get_product($de)->get_price(), wc_get_product($de)->get_regular_price(), wc_get_product($de)->get_name(),
        ]);
        $this->assertSame(['25.0000', '1'], $this->lookup($de, 'min_price', 'onsale'));
    }

    public function test_an_order_reduces_the_stock_in_all_languages(): void
    {
        [$en, $de] = $this->product(['regular_price' => '20', 'manage_stock' => true, 'stock_quantity' => 5]);
        $order = wc_create_order();
        $order->add_product(wc_get_product($de), 2);
        $order->save();
        wc_reduce_stock_levels($order->get_id());
        $this->assertSame([3, 3], [wc_get_product($en)->get_stock_quantity(), wc_get_product($de)->get_stock_quantity()]);
        $this->assertEquals([3], $this->lookup($en, 'stock_quantity'));

        wc_increase_stock_levels($order->get_id());
        $this->assertSame([5, 5], [wc_get_product($en)->get_stock_quantity(), wc_get_product($de)->get_stock_quantity()]);
    }

    public function test_the_last_piece_is_sold_out_in_all_languages(): void
    {
        [$en, $de] = $this->product(['regular_price' => '20', 'manage_stock' => true, 'stock_quantity' => 1]);
        wc_update_product_stock($en, 1, 'decrease');
        $this->assertFalse(wc_get_product($en)->is_in_stock());
        $this->assertFalse(wc_get_product($de)->is_in_stock());
        $this->assertSame(['outofstock'], $this->lookup($de, 'stock_status'));
    }

    public function test_variations(): void
    {
        $product = new \WC_Product_Variable();
        $product->set_name('Shirt');
        $size = new \WC_Product_Attribute();
        $size->set_name('Size');
        $size->set_options(['Small', 'Large']);
        $size->set_visible(true);
        $size->set_variation(true);
        $product->set_attributes([$size]);
        $en = $product->save();
        $this->content->setLanguage('post', $en, 'en');

        foreach (['Small' => '10', 'Large' => '12'] as $option => $price) {
            $variation = new \WC_Product_Variation();
            $variation->set_parent_id($en);
            $variation->set_attributes(['size' => $option]);
            $variation->set_regular_price($price);
            $variation->set_manage_stock(true);
            $variation->set_stock_quantity(4);
            $ids[$option] = $variation->save();
        }

        \WC_Product_Variable::sync($en);
        $de = $this->publish($this->content->createTranslation('post', $en, 'de'));
        $german = wc_get_product($de);
        $this->assertInstanceOf(\WC_Product_Variable::class, $german);
        $this->assertCount(2, $german->get_children());
        $this->assertEquals([10, 12], [$german->get_variation_price('min'), $german->get_variation_price('max')]);

        $large = self::service(Variations::class)->counterpart($ids['Large'], $de);
        $this->assertSame('12', wc_get_product($large)->get_price());
        wc_update_product_stock($large, 1, 'decrease');
        $this->assertSame(3, wc_get_product($ids['Large'])->get_stock_quantity());

        $variation = wc_get_product($ids['Large']);
        $variation->set_regular_price('15');
        $variation->save();
        $this->assertSame('15', wc_get_product($large)->get_price());
        $this->assertEquals(15, wc_get_product($de)->get_variation_price('max'));
    }

    public function test_the_cart_follows_the_visitor(): void
    {
        [$en, $de] = $this->product(['regular_price' => '20']);
        $this->visit('/');
        $this->assertIsString(WC()->cart->add_to_cart($en, 2));
        $this->reloadCart();
        $this->assertSame([$en], array_column(array_values(WC()->cart->get_cart()), 'product_id'));

        $this->visit('/de/');
        $this->reloadCart();
        $items = array_values(WC()->cart->get_cart());
        $this->assertSame([[$de], [2]], [array_column($items, 'product_id'), array_column($items, 'quantity')]);
        $this->assertSame($de, $items[0]['data']->get_id());
        WC()->cart->calculate_totals();
        $this->assertEquals(40, WC()->cart->get_subtotal());

        // The same product again, now in German, is the same line.
        WC()->cart->add_to_cart($de, 1);
        $this->assertSame([3], array_column(array_values(WC()->cart->get_cart()), 'quantity'));
    }

    public function test_an_order_has_the_language_of_the_visitor_and_so_have_its_emails(): void
    {
        [, $de] = $this->product(['regular_price' => '20']);
        $this->visit('/de/');
        WC()->cart->add_to_cart($de);
        WC()->cart->calculate_totals();
        $id = WC()->checkout()->create_order([
            'billing_email' => 'customer@example.com', 'billing_first_name' => 'A', 'billing_last_name' => 'B', 'payment_method' => 'cod',
        ]);
        $this->assertIsInt($id);
        $order = wc_get_order($id);
        $this->assertSame('de', $order->get_meta(Orders::LANGUAGE));

        // Later, in the admin.
        remove_filter('versolect_is_frontend', '__return_true');
        self::service(Router::class)->reset();
        $seen = [];
        add_filter('pre_wp_mail', $catch = static function (mixed $value, array $mail) use (&$seen): bool {
            $seen[$mail['to']] = [determine_locale(), versolect_current_language()];

            return true;
        }, 10, 2);
        WC()->mailer();
        $order->update_status('processing');
        $order->update_status('completed');
        remove_filter('pre_wp_mail', $catch);
        $this->assertSame(['de_DE', 'de'], $seen['customer@example.com'] ?? null);
        $admin = $seen[get_option('admin_email')] ?? null;
        $this->assertNotSame('de', $admin[1] ?? null);
    }

    public function test_lists_show_products_of_the_language(): void
    {
        [$en, $de] = $this->product(['regular_price' => '20', 'sale_price' => '15']);
        $this->visit('/de/');
        $ids = wc_get_products(['limit' => -1, 'return' => 'ids']);
        $this->assertContains($de, $ids);
        $this->assertNotContains($en, $ids);
        delete_transient('wc_products_onsale');
        $this->assertContains($de, wc_get_product_ids_on_sale());
        $html = do_shortcode('[products ids="' . $en . '"]');
        $this->assertStringNotContainsString('post-' . $en . ' ', $html);
    }

    public function test_a_coupon_for_a_product_is_valid_in_all_languages(): void
    {
        [$en, $de] = $this->product(['regular_price' => '20']);
        $coupon = new \WC_Coupon();
        $coupon->set_code('vl-test');
        $coupon->set_amount(5);
        $coupon->set_product_ids([$en]);
        $coupon->save();
        $this->visit('/de/');
        WC()->cart->add_to_cart($de);
        $this->assertTrue(WC()->cart->apply_coupon('vl-test'), (string) wp_json_encode(wc_get_notices()));
        WC()->cart->calculate_totals();
        $this->assertEquals(5, WC()->cart->get_discount_total());
    }

    public function test_pages_of_the_shop(): void
    {
        $shop = wc_get_page_id('cart');
        $this->content->setLanguage('post', $shop, 'en');
        $korb = $this->publish($this->content->createTranslation('post', $shop, 'de'));
        $this->visit('/de/');
        $this->assertSame($korb, wc_get_page_id('cart'));
        $this->assertStringContainsString('/de/', wc_get_cart_url());
        $this->visit('/');
        $this->assertSame($shop, wc_get_page_id('cart'));
    }

    /**
     * @param array<string, mixed> $data
     * @return array{int, int}
     */
    private function product(array $data): array
    {
        $product = new \WC_Product_Simple();
        $product->set_name('Cap');
        $product->set_props($data);
        $en = $product->save();
        $this->content->setLanguage('post', $en, 'en');

        return [$en, $this->publish($this->content->createTranslation('post', $en, 'de'))];
    }

    private function publish(int $id): int
    {
        wp_update_post(['ID' => $id, 'post_status' => 'publish']);

        return $id;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function service(string $class): object
    {
        return Plugin::app()->container()->get($class);
    }

    /** As with the next request. */
    private function reloadCart(): void
    {
        WC()->cart->set_session();
        WC()->cart->get_cart_from_session();
    }

    /** @return list<string|null> */
    private function lookup(int $id, string ...$columns): array
    {
        global $wpdb;

        return array_values((array) $wpdb->get_row($wpdb->prepare(
            'SELECT ' . implode(', ', $columns) . " FROM {$wpdb->prefix}wc_product_meta_lookup WHERE product_id = %d",
            $id
        ), ARRAY_A));
    }
}
