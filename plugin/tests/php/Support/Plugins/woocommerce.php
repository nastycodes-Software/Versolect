<?php

/**
 * Stand-in for the parts of WooCommerce that Versolect calls. Signatures and
 * queries follow WooCommerce 11.4.
 */

declare(strict_types=1);

class WC_Data_Store
{
    /** @var list<int> */
    public static array $refreshed = [];

    public static function load(string $type): self
    {
        return new self();
    }

    public function has_callable(string $method): bool
    {
        return $method === 'refresh_product_lookup_table';
    }

    /** @param array<mixed> $arguments */
    public function __call(string $method, array $arguments): mixed
    {
        self::$refreshed[] = $arguments[0];

        return null;
    }
}

class WC_Product
{
    public function __construct(private int $id)
    {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function is_purchasable(): bool
    {
        return get_post_meta($this->id, '_price', true) !== '';
    }
}

class WC_Order
{
    /** @var array<string, mixed> */
    public array $meta = [];

    public function __construct(private int $id = 0, private string $status = 'pending')
    {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_status(): string
    {
        return $this->status;
    }

    public function get_meta(string $key): mixed
    {
        return $this->meta[$key] ?? '';
    }

    public function update_meta_data(string $key, mixed $value): void
    {
        $this->meta[$key] = $value;
    }
}

class WC_Email
{
    public function __construct(private bool $isForCustomer)
    {
    }

    public function is_customer_email(): bool
    {
        return $this->isForCustomer;
    }

    /** Which locale the text of an e-mail would have. */
    public function locale(): string
    {
        $isSwitched = apply_filters('woocommerce_allow_switching_email_locale', true, $this);
        $locale = $isSwitched && $this->isForCustomer ? 'site' : determine_locale();
        apply_filters('woocommerce_allow_restoring_email_locale', true, $this);

        return $locale;
    }
}

function wc_get_product(int $id): WC_Product|false
{
    return in_array(get_post_type($id), ['product', 'product_variation'], true) ? new WC_Product($id) : false;
}

function wc_get_order(int $id): WC_Order|false
{
    return false;
}

function wc_delete_product_transients(int $id = 0): void
{
}

function wc_get_cart_item_data_hash(WC_Product $product): string
{
    return md5((string) $product->get_id());
}

/** @return list<int> */
function wc_get_product_ids_on_sale(): array
{
    $ids = get_transient('wc_products_onsale');

    if ($ids === false) {
        $ids = get_posts([
            'post_type' => 'product',
            'fields' => 'ids',
            'posts_per_page' => -1,
            'lang' => '',
            'meta_key' => '_sale_price',
            'suppress_filters' => false,
        ]);
        set_transient('wc_products_onsale', $ids, DAY_IN_SECONDS * 30);
    }

    return $ids;
}

/** @return array<string, string> */
function wc_get_attribute_taxonomy_names(): array
{
    return ['pa_color'];
}

/** @return list<object> */
function wc_get_attribute_taxonomies(): array
{
    return [(object) ['attribute_name' => 'color', 'attribute_label' => 'Color']];
}

/** As WC_Product_Data_Store_CPT::update_product_stock(). */
function vl_test_decrease_stock(int $id, int $by): void
{
    global $wpdb;

    $sql = $wpdb->prepare(
        "UPDATE {$wpdb->postmeta} SET meta_value = meta_value %+f WHERE post_id = %d AND meta_key='_stock'",
        -$by,
        $id
    );
    $wpdb->query(apply_filters('woocommerce_update_product_stock_query', $sql, $id, 0, 'decrease'));
    wp_cache_delete($id, 'post_meta');
    do_action('woocommerce_updated_product_stock', $id);
}
