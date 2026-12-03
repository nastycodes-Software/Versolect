<?php

declare(strict_types=1);

namespace Versolect\Integrations;

use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Rank Math. Its wpml-config.xml covers posts and options; this adds terms,
 * sitemaps and addresses.
 */
final class RankMath implements IntegrationInterface
{
    private const TEXTS = [
        'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_breadcrumb_title',
        'rank_math_facebook_title', 'rank_math_facebook_description', 'rank_math_twitter_title',
        'rank_math_twitter_description',
    ];
    /** Results of an analysis, and addresses that are right for one page only. */
    private const OWN = [
        'rank_math_canonical_url', 'rank_math_seo_score', 'rank_math_contentai_score', 'rank_math_og_content_image',
        'rank_math_internal_links_processed', 'rank_math_analytic_object_id',
    ];

    public function __construct(private References $references, private SeoSitemaps $sitemaps)
    {
    }

    public function name(): string
    {
        return 'Rank Math SEO';
    }

    public function version(): ?string
    {
        // Rank Math defines its constants after Versolect has started.
        return class_exists('RankMath', false) ? (string) (get_class_vars('RankMath')['version'] ?? '1.0') : null;
    }

    public function requires(): string
    {
        return '1.0.200';
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addFilter('versolect_translatable_meta', static fn (array $keys): array => [...$keys, ...self::TEXTS]);
        $wp->addFilter('versolect_sync_meta', static fn (
            bool $isIncluded,
            string $key,
            string $type,
            bool $withText
        ): bool => match (true) {
            in_array($key, self::OWN, true) => false,
            in_array($key, self::TEXTS, true), str_starts_with($key, 'rank_math_schema_') => $withText,
            default => $isIncluded,
        }, 10, 4);
        $wp->addFilter('versolect_sync_meta_value', fn (mixed $value, string $key, string $language): mixed
            => str_starts_with($key, 'rank_math_primary_')
                ? $this->references->ids('term', $value, $language)
                : $value, 10, 3);
        $wp->addFilter('rank_math/frontend/canonical', [$this, 'canonical'], 5);
        $wp->addAction('rank_math/head', [$this->sitemaps, 'printAlternateLocales'], 100);
        $this->registerSitemaps($wp);
    }

    /**
     * Rank Math adds a slash to the address of the home page, which can end
     * with "?lang=de".
     */
    public function canonical(mixed $url): mixed
    {
        return is_front_page() && $url === user_trailingslashit(home_url())
            ? $this->sitemaps->homePage()
            : $url;
    }

    private function registerSitemaps(WordPressContextInterface $wp): void
    {
        $this->sitemaps->scopeTerms();

        foreach (['get_posts', 'post_count'] as $query) {
            $wp->addFilter("rank_math/sitemap/{$query}/join", fn (mixed $join): string
                => $this->sitemaps->join($join, 'p'));
            $wp->addFilter("rank_math/sitemap/{$query}/where", fn (mixed $where): string
                => $this->sitemaps->where($where, 'p'));
        }

        // One file for all hosts would be wrong for all but one.
        $wp->addFilter('rank_math/sitemap/enable_caching', fn (mixed $isEnabled): bool
            => (bool) $isEnabled && !$this->sitemaps->hasOwnHosts());
        $wp->addFilter('rank_math/sitemap/page_content', fn (mixed $xml): string
            => (is_string($xml) ? $xml : '') . implode('', array_map(
                static fn (string $url): string => sprintf("\t<url>\n\t\t<loc>%s</loc>\n\t</url>\n", esc_url($url)),
                $this->sitemaps->homePages()
            )));
    }
}
