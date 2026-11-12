<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Routing\Strategies\HostStrategy;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Lets the sitemaps of WordPress cover every language. When each language has
 * its own host, each host lists its own content.
 */
final class Sitemaps
{
    public function __construct(private Router $router, private LanguageManager $languages)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addFilter('wp_sitemaps_posts_query_args', [$this, 'scope']);
        $wp->addFilter('wp_sitemaps_taxonomies_query_args', [$this, 'scope']);
        $wp->addAction('wp_sitemaps_init', function (\WP_Sitemaps $sitemaps): void {
            if (get_option('show_on_front') === 'posts' && !$this->router->strategy() instanceof HostStrategy) {
                $sitemaps->registry->add_provider('languages', new HomePagesSitemap($this->router, $this->languages));
            }
        });
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function scope(array $args): array
    {
        $args['lang'] = $this->router->strategy() instanceof HostStrategy ? $this->router->current() : '';

        return $args;
    }
}
