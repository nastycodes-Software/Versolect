<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\BrowserLanguage;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\Request;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Gives every page one address per language and, if enabled, takes first-time
 * visitors of the home page to their language.
 */
final class Redirects
{
    public function __construct(
        private Router $router,
        private LanguageManager $languages,
        private SettingsManager $settings,
        private ContentLanguage $language,
        private LanguageLinks $links
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addAction('template_redirect', [$this, 'handle'], 1);
    }

    public function handle(): void
    {
        if (!$this->router->isFrontend()) {
            return;
        }

        if ($this->isHidden()) {
            global $wp_query;

            $wp_query->set_404();
            status_header(404);
            nocache_headers();

            return;
        }

        if ($this->mayDetectBrowser()) {
            // Tell caches that this answer depends on the visitor.
            header('Vary: Accept-Language, Sec-Fetch-Site, Referer', false);
        }

        $redirect = $this->target();

        if ($redirect !== null) {
            nocache_headers();
            // Every language can have its own domain.
            add_filter('allowed_redirect_hosts', fn (array $hosts): array => [
                ...$hosts,
                ...array_map(
                    static fn (string $host): string => (string) preg_replace('/:\d+$/', '', $host),
                    $this->router->strategy()->hosts()
                ),
            ]);
            wp_safe_redirect($redirect['url'], $redirect['status'], 'Versolect');
            exit;
        }
    }

    /**
     * @return array{url: string, status: int}|null
     */
    public function target(): ?array
    {
        if (!$this->isRedirectable()) {
            return null;
        }

        $url = $this->router->currentUrl();
        $preferred = $this->preferredLanguage();

        if ($preferred !== null) {
            return ['url' => $this->router->home($preferred), 'status' => 302];
        }

        $target = $this->router->localize($url, $this->contentLanguage() ?? $this->router->current());

        if ($target === $url) {
            return null;
        }

        // What the home page shows can change; everything else is permanent.
        return ['url' => $target, 'status' => is_front_page() ? 302 : 301];
    }

    /**
     * Pages in a disabled language are visible to editors only.
     */
    private function isHidden(): bool
    {
        $language = $this->languages->findByCode($this->router->current());

        return $language !== null && !$language->isEnabled && !current_user_can('edit_posts');
    }

    private function isRedirectable(): bool
    {
        return in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
            && !is_404()
            && !is_preview()
            && !is_customize_preview()
            && !is_robots()
            && !is_favicon()
            && !is_trackback()
            && (string) get_query_var('sitemap') === ''
            && (string) get_query_var('sitemap-stylesheet') === '';
    }

    private function contentLanguage(): ?string
    {
        $object = get_queried_object();

        return match (true) {
            $object instanceof \WP_Post => $this->language->of('post', $object->ID),
            $object instanceof \WP_Term => $this->language->of('term', $object->term_id),
            default => null,
        };
    }

    private function mayDetectBrowser(): bool
    {
        return $this->settings->get()->detectBrowserLanguage
            && $this->router->requested() === null
            && is_front_page()
            && !is_paged();
    }

    private function preferredLanguage(): ?string
    {
        if (!$this->mayDetectBrowser() || $this->comesFromThisSite()) {
            return null;
        }

        $alternates = $this->links->alternates();
        $preferred = BrowserLanguage::match(
            Request::header('HTTP_ACCEPT_LANGUAGE'),
            array_keys($alternates)
        );

        return $preferred !== $this->router->current() ? $preferred : null;
    }

    /**
     * Visitors who followed a link here, e.g. in the switcher, chose this
     * language. No cookie is needed to remember that.
     */
    private function comesFromThisSite(): bool
    {
        return in_array(Request::header('HTTP_SEC_FETCH_SITE'), ['same-origin', 'same-site'], true)
            || $this->router->isOwnUrl(Request::header('HTTP_REFERER'));
    }
}
