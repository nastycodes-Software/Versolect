<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Shows the site in the locale of the current language. WordPress derives
 * <html lang>, dates and theme strings from it.
 */
final class Locale
{
    public function __construct(private Router $router, private LanguageManager $languages)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        // Before switch_to_locale(), which has to win.
        $wp->addFilter('locale', [$this, 'locale'], 5);
        $wp->addAction('after_setup_theme', [$this, 'direction'], 0);
    }

    public function locale(string $locale): string
    {
        return $this->router->isFrontend()
            ? $this->languages->findByCode($this->router->current())->locale ?? $locale
            : $locale;
    }

    /**
     * WordPress only knows the direction of languages with an installed
     * language pack.
     */
    public function direction(): void
    {
        global $wp_locale;

        if ($wp_locale instanceof \WP_Locale && $this->router->isFrontend()) {
            $rtl = $this->languages->findByCode($this->router->current())->isRtl ?? false;
            $wp_locale->text_direction = $rtl ? 'rtl' : 'ltr';
        }
    }
}
