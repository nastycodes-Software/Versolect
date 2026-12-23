<?php

declare(strict_types=1);

namespace Versolect\Integrations\WooCommerce;

use Versolect\Content\OptionStrings;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Domains\Strings\Services\StringRegistry;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Texts from the settings of the shop: e-mails, payment and shipping methods,
 * names of taxes and attributes.
 */
final class ShopTexts
{
    private const CONTEXT = 'WooCommerce';
    private const OPTIONS = [
        'woocommerce_demo_store_notice', 'woocommerce_email_footer_text', 'woocommerce_price_display_suffix',
        'woocommerce_checkout_privacy_policy_text', 'woocommerce_registration_privacy_policy_text',
        'woocommerce_checkout_terms_and_conditions_checkbox_text',
    ];
    /** Fields in the settings of an e-mail, payment or shipping method. */
    private const FIELDS = [
        'title', 'description', 'instructions', 'subject', 'heading', 'additional_content', 'subject_full',
        'heading_full', 'subject_partial', 'heading_partial', 'subject_paid', 'heading_paid', 'order_button_text',
    ];

    public function __construct(
        private OptionStrings $options,
        private StringManager $strings,
        private StringRegistry $registry
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        foreach (self::OPTIONS as $option) {
            $this->options->add($option, [''], self::CONTEXT);
        }

        // All of them are loaded with the page anyway, so this needs no query.
        foreach (array_keys(wp_load_alloptions()) as $option) {
            if (preg_match('/^woocommerce_.+_settings$/D', (string) $option) === 1) {
                $this->options->add((string) $option, self::FIELDS, self::CONTEXT);
            }
        }

        // E-mails read their settings before anybody knows who gets them.
        $wp->addFilter('woocommerce_email_get_option', function (mixed $value, mixed $email, mixed $same, mixed $key): mixed {
            return is_string($value) && is_object($email) && in_array($key, self::FIELDS, true)
                ? $this->strings->translate($value, self::CONTEXT, $email->get_option_key() . ".{$key}")
                : $value;
        }, 10, 4);
        $wp->addFilter('woocommerce_rate_label', fn (mixed $label, mixed $id): mixed => is_string($label)
            ? $this->strings->translate($label, self::CONTEXT, "tax.{$id}")
            : $label, 10, 2);
        $wp->addFilter('woocommerce_attribute_label', fn (mixed $label, mixed $name): mixed
            => is_string($label) && is_string($name) && str_starts_with($name, 'pa_')
                ? $this->strings->translate($label, self::CONTEXT, 'attribute.' . substr($name, 3))
                : $label, 10, 2);
        $wp->addAction('versolect_register_strings', [$this, 'collect']);
    }

    public function collect(): void
    {
        global $wpdb;

        foreach (wc_get_attribute_taxonomies() as $attribute) {
            $this->add("attribute.{$attribute->attribute_name}", (string) $attribute->attribute_label);
        }

        // WooCommerce has no function that returns the rates of all countries.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rates = $wpdb->get_results(
            "SELECT tax_rate_id AS id, tax_rate_name AS name FROM {$wpdb->prefix}woocommerce_tax_rates"
        );

        foreach ($rates as $rate) {
            $this->add("tax.{$rate->id}", (string) $rate->name);
        }
    }

    private function add(string $name, string $value): void
    {
        $this->registry->add(new TranslatableString(self::CONTEXT, $name, $value));
    }
}
