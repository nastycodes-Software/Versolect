<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Routing\Strategies\HostStrategy;
use Versolect\Domains\Routing\Strategies\QueryStrategy;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Puts the language into every link WordPress creates. Links to content use
 * the language of the content, links to archives the language of the page.
 */
final class Permalinks
{
    private const ARCHIVES = [
        'post_type_archive_link', 'post_type_archive_feed_link', 'year_link', 'month_link', 'day_link',
        'author_link', 'author_feed_link', 'feed_link', 'search_link', 'search_feed_link',
    ];

    /** Core builds these by appending text to a permalink. */
    private const APPENDED = [
        'post_comments_feed_link', 'post_embed_url', 'get_comments_pagenum_link', 'category_feed_link',
        'tag_feed_link', 'taxonomy_feed_link',
    ];

    public function __construct(
        private Router $router,
        private ContentLanguage $language,
        private StaticPages $staticPages
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        foreach (['post_link', 'post_type_link', 'page_link', 'attachment_link'] as $hook) {
            $wp->addFilter($hook, [$this, 'post'], 20, 2);
        }

        $wp->addFilter('term_link', [$this, 'term'], 20, 2);

        foreach (self::ARCHIVES as $hook) {
            $wp->addFilter($hook, [$this, 'archive'], 20);
        }

        $wp->addFilter('home_url', [$this, 'home'], 20, 3);
        $wp->addFilter('redirect_canonical', [$this, 'canonicalRedirect'], 20);

        foreach (['option_home', 'option_siteurl', 'content_url', 'plugins_url'] as $hook) {
            $wp->addFilter($hook, [$this, 'sameHost'], 20);
        }

        foreach (self::APPENDED as $hook) {
            $wp->addFilter($hook, [$this, 'normalize'], 20);
        }

        $wp->addFilter('wp_link_pages_link', [$this, 'normalizeHtml'], 20);

        foreach (['core/site-title', 'core/home-link'] as $block) {
            $wp->addFilter("render_block_{$block}", [$this, 'homeLinks'], 20);
        }

        foreach (['get_search_form', 'render_block_core/search'] as $hook) {
            $wp->addFilter($hook, [$this, 'searchForm'], 20);
        }
    }

    public function post(string $url, \WP_Post|int $post): string
    {
        $id = $post instanceof \WP_Post ? $post->ID : $post;
        $language = $this->language->of('post', $id);

        return get_post_type($id) === 'page' && $this->staticPages->isFrontPage($id)
            ? $this->router->home($language)
            : $this->router->localize($url, $language);
    }

    public function term(string $url, \WP_Term $term): string
    {
        return $this->router->localize($url, $this->language->of('term', $term->term_id));
    }

    public function archive(string $url): string
    {
        return $this->router->isFrontend() ? $this->router->localize($url) : $url;
    }

    /**
     * Only links to the home page itself: other paths are files or endpoints.
     * WordPress resolves requests with home_url(), so wait until that is done.
     */
    public function home(string $url, mixed $path, ?string $scheme): string
    {
        if (
            !in_array($path, ['', '/', null], true)
            || in_array($scheme, ['rest', 'relative'], true)
            || did_action('template_redirect') === 0
            || !$this->router->isFrontend()
            // Callers append paths to a URL they asked for without slash.
            || ($path !== '/' && str_contains($this->router->home(), '?'))
        ) {
            return $url;
        }

        return $this->router->localize($url);
    }

    public function canonicalRedirect(string|false $url): string|false
    {
        return is_string($url) && $url !== '' ? $this->archive($url) : $url;
    }

    /**
     * Assets and endpoints come from the host of the page, which saves CORS
     * headers for fonts and script modules.
     */
    public function sameHost(string $url): string
    {
        if (
            !$this->router->strategy() instanceof HostStrategy
            || !$this->router->isFrontend()
            || str_contains($this->router->home(), '?')
        ) {
            return $url;
        }

        return $this->router->localize($url);
    }

    public function normalize(string $url): string
    {
        return $this->router->localize($url, $this->router->strategy()->detect($url) ?? $this->router->default());
    }

    public function normalizeHtml(string $html): string
    {
        return $this->mapLinks($html, [$this, 'normalize']);
    }

    public function homeLinks(string $html): string
    {
        return $this->router->isFrontend() && str_contains($this->router->home(), '?')
            ? $this->mapLinks($html, [$this->router, 'localize'])
            : $html;
    }

    /**
     * Browsers drop the query string of a GET form's action.
     */
    public function searchForm(string $html): string
    {
        if (!$this->router->isFrontend() || !str_contains($this->router->home(), '?')) {
            return $html;
        }

        $field = sprintf(
            '<input type="hidden" name="%s" value="%s">',
            QueryStrategy::PARAM,
            esc_attr($this->router->current())
        );

        return str_replace('</form>', $field . '</form>', $html);
    }

    /**
     * @param callable(string): string $map
     */
    private function mapLinks(string $html, callable $map): string
    {
        $tags = new \WP_HTML_Tag_Processor($html);

        while ($tags->next_tag('a')) {
            $href = $tags->get_attribute('href');

            if (is_string($href)) {
                $tags->set_attribute('href', $map($href));
            }
        }

        return $tags->get_updated_html();
    }
}
