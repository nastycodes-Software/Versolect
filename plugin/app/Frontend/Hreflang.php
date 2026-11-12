<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Prints <link rel="alternate" hreflang> for translations that exist. The
 * canonical URL comes from WordPress, which uses the localized permalink.
 */
final class Hreflang
{
    public function __construct(private Router $router, private LanguageLinks $links)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addAction('wp_head', [$this, 'render'], 1);
    }

    public function render(): void
    {
        // Page 2 of an archive has no counterpart in another language.
        if (!$this->router->isFrontend() || is_paged() || (int) get_query_var('page') > 1) {
            return;
        }

        foreach ($this->links() as $hreflang => $url) {
            printf(
                '<link rel="alternate" hreflang="%s" href="%s">' . "\n",
                esc_attr($hreflang),
                esc_url($url)
            );
        }
    }

    /**
     * @return array<string, string> hreflang value => URL.
     */
    public function links(): array
    {
        $links = $this->links->alternates();
        $default = $links[$this->router->default()] ?? null;

        if (count($links) < 2) {
            $links = [];
        } elseif ($default !== null) {
            $links['x-default'] = $default;
        }

        /** @var array<string, string> $links */
        $links = apply_filters('versolect_hreflang', $links);

        return $links;
    }
}
