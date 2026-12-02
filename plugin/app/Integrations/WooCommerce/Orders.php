<?php

declare(strict_types=1);

namespace Versolect\Integrations\WooCommerce;

use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Frontend\LanguageSwitch;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * An order remembers the language of the customer, who gets every e-mail about
 * it in this language. E-mails to the shop stay in the language of the site.
 */
final class Orders
{
    public const LANGUAGE = '_versolect_order_language';

    /** @var list<string|null> Languages of the customers that are being notified. */
    private array $customers = [];
    /** @var array<int, true> E-mails that are written in the language of the customer. */
    private array $switched = [];

    public function __construct(
        private Router $router,
        private LanguageManager $languages,
        private LanguageSwitch $switch
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addAction('woocommerce_before_order_object_save', function (\WC_Order $order): void {
            $this->remember($order);
        });
        $wp->addFilter('woocommerce_email_actions', [$this, 'follow'], PHP_INT_MAX);
        $wp->addAction('woocommerce_before_resend_order_emails', function (mixed $order): void {
            $this->customers[] = $this->languageOf($order);
        });
        $wp->addAction('woocommerce_after_resend_order_email', function (): void {
            array_pop($this->customers);
        });
        $wp->addFilter('woocommerce_allow_switching_email_locale', [$this, 'enter'], 10, 2);
        $wp->addFilter('woocommerce_allow_restoring_email_locale', [$this, 'leave'], 10, 2);
        $wp->addAction('woocommerce_admin_order_data_after_order_details', [$this, 'show']);
    }

    public function remember(\WC_Order $order): void
    {
        $isOpen = $order->get_id() === 0 || $order->get_status() === 'checkout-draft'
            || (string) $order->get_meta(self::LANGUAGE) === '';

        if ($isOpen && $this->router->isFrontend()) {
            $order->update_meta_data(self::LANGUAGE, $this->router->current());
        }
    }

    /**
     * An e-mail switches the language before it knows its order. The event that
     * causes it has the order, so note it there.
     *
     * @param array<string> $actions
     * @return array<string>
     */
    public function follow(array $actions): array
    {
        foreach ($actions as $action) {
            add_action("{$action}_notification", function (mixed $order = null): void {
                $this->customers[] = $this->languageOf($order);
            }, PHP_INT_MIN);
            add_action("{$action}_notification", function (): void {
                array_pop($this->customers);
            }, PHP_INT_MAX);
        }

        return $actions;
    }

    /**
     * @return mixed False if WooCommerce must not switch to the language of the site.
     */
    public function enter(mixed $isAllowed, mixed $email = null): mixed
    {
        if (!$isAllowed || !is_object($email) || !$email->is_customer_email()) {
            return $isAllowed;
        }

        // Without an order, for example for a new account, it is the visitor.
        $language = ($this->customers === [] ? null : end($this->customers))
            ?? ($this->router->isFrontend() ? $this->router->current() : null);

        if ($language === null || !$this->switch->enter($language)) {
            return $isAllowed;
        }

        $this->switched[spl_object_id($email)] = true;

        return false;
    }

    public function leave(mixed $isAllowed, mixed $email = null): mixed
    {
        $id = is_object($email) ? spl_object_id($email) : 0;

        if (!isset($this->switched[$id])) {
            return $isAllowed;
        }

        unset($this->switched[$id]);
        $this->switch->leave();

        return false;
    }

    public function show(mixed $order): void
    {
        $language = $this->languages->findByCode((string) $this->languageOf($order));

        if ($language !== null) {
            printf(
                '<p class="form-field form-field-wide"><strong>%s</strong> %s</p>',
                esc_html__('Language of the customer:', 'versolect'),
                esc_html($language->nativeName)
            );
        }
    }

    private function languageOf(mixed $order): ?string
    {
        // Some events send an array with the id in it.
        $order = is_array($order) ? $order['order_id'] ?? null : $order;
        $order = is_numeric($order) ? wc_get_order((int) $order) : $order;
        $language = $order instanceof \WC_Order ? (string) $order->get_meta(self::LANGUAGE) : '';

        return $language === '' ? null : $language;
    }
}
