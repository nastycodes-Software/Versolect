<?php

declare(strict_types=1);

namespace Versolect\Integrations;

use Versolect\Content\Exchange\MoreTexts;
use Versolect\Content\Exchange\TextProviderInterface;
use Versolect\Content\OptionStrings;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Yoast SEO. Its wpml-config.xml names the most important fields; this adds
 * what is missing there, above all the fields of terms, which it keeps in one
 * option.
 */
final class YoastSeo implements IntegrationInterface, TextProviderInterface
{
    private const PREFIX = '_yoast_wpseo_';
    private const TEXTS = [
        'title', 'metadesc', 'bctitle', 'focuskw', 'opengraph-title', 'opengraph-description', 'twitter-title',
        'twitter-description',
    ];
    /** Results of an analysis, and addresses that are right for one page only. */
    private const OWN = [
        'canonical', 'redirect', 'linkdex', 'content_score', 'inclusive_language_score',
        'estimated-reading-time-minutes', 'wordproof_timestamp',
    ];
    private const TERM_OPTION = 'wpseo_taxonomy_meta';
    private const TERM_TEXTS = [
        'wpseo_title', 'wpseo_desc', 'wpseo_bctitle', 'wpseo_focuskw', 'wpseo_opengraph-title',
        'wpseo_opengraph-description', 'wpseo_twitter-title', 'wpseo_twitter-description',
    ];
    private const TERM_OWN = [
        'wpseo_canonical', 'wpseo_linkdex', 'wpseo_content_score', 'wpseo_inclusive_language_score',
    ];

    public function __construct(
        private References $references,
        private MoreTexts $texts,
        private OptionStrings $options,
        private SeoSitemaps $sitemaps
    ) {
    }

    public function name(): string
    {
        return 'Yoast SEO';
    }

    public function version(): ?string
    {
        return defined('WPSEO_VERSION') ? (string) constant('WPSEO_VERSION') : null;
    }

    public function requires(): string
    {
        return '20.0';
    }

    public function register(WordPressContextInterface $wp): void
    {
        $this->texts->add('yoast', $this);
        $this->options->add('wpseo_titles', [
            'title-*', 'metadesc-*', 'bctitle-*', 'social-title-*', 'social-description-*', 'breadcrumbs-*',
            'company_name', 'website_name', 'rssbefore', 'rssafter',
        ], 'Yoast SEO');
        $wp->addFilter('versolect_translatable_meta', static fn (array $keys, string $type): array => $type === 'post'
            ? [...$keys, ...array_map(static fn (string $key): string => self::PREFIX . $key, self::TEXTS)]
            : $keys, 10, 2);
        $wp->addFilter('versolect_sync_meta', static fn (bool $isIncluded, string $key): bool
            => $isIncluded && !in_array($key, array_map(
                static fn (string $own): string => self::PREFIX . $own,
                self::OWN
            ), true), 10, 2);
        $wp->addFilter('versolect_sync_meta_value', fn (mixed $value, string $key, string $language): mixed
            => str_starts_with($key, self::PREFIX . 'primary_')
                ? $this->references->ids('term', $value, $language)
                : $value, 10, 3);
        $wp->addAction('versolect_synced', [$this, 'copyTermFields'], 10, 4);

        foreach (['wpseo_canonical', 'wpseo_opengraph_url'] as $hook) {
            $wp->addFilter($hook, [$this, 'address'], 5, 2);
        }

        $wp->addAction('update_option_versolect_settings', [$this, 'resetAddresses']);
        $this->registerSitemaps($wp);
        $wp->addAction('wpseo_head', [$this->sitemaps, 'printAlternateLocales'], 100);
    }

    private function registerSitemaps(WordPressContextInterface $wp): void
    {
        global $wpdb;

        $this->sitemaps->scopeTerms();

        foreach (['wpseo_posts_join', 'wpseo_typecount_join'] as $hook) {
            $wp->addFilter($hook, fn (mixed $join): string => $this->sitemaps->join($join, $wpdb->posts));
        }

        foreach (['wpseo_posts_where', 'wpseo_typecount_where'] as $hook) {
            $wp->addFilter($hook, fn (mixed $where): string => $this->sitemaps->where($where, $wpdb->posts));
        }

        $wp->addFilter('wpseo_sitemap_post_type_first_links', fn (array $links, string $type): array => [
            ...$links,
            ...($type === 'page' ? array_map(
                static fn (string $url): array => ['loc' => $url],
                $this->sitemaps->homePages()
            ) : []),
        ], 10, 2);
    }

    /**
     * Yoast stores the address of every page when it is saved. That of the home
     * page and of archives depends on the language, and that of a post changes
     * together with its language.
     */
    public function address(mixed $url, mixed $presentation = null): mixed
    {
        $page = is_object($presentation) ? $presentation->model ?? null : null;

        if (!is_string($url) || !is_object($page) || $url !== ($page->permalink ?? null)) {
            // Somebody has entered it, or it has page numbers.
            return $url;
        }

        $current = match ($page->object_type) {
            'post' => get_permalink((int) $page->object_id),
            'term' => get_term_link((int) $page->object_id),
            'home-page' => $this->sitemaps->homePage(),
            default => $this->sitemaps->localize($url),
        };

        return is_string($current) ? $current : $url;
    }

    /**
     * Every address can be different after the settings have changed.
     */
    public function resetAddresses(): void
    {
        $helper = function_exists('YoastSEO') ? YoastSEO()->helpers->indexable ?? null : null;

        $helper?->reset_permalink_indexables();
    }

    public function read(string $objectType, int $id): array
    {
        $texts = [];
        $values = $objectType === 'term' ? $this->termFields($id) : [];

        foreach (self::TERM_TEXTS as $key) {
            if (is_string($values[$key] ?? null) && $values[$key] !== '') {
                $texts[$key] = ['text' => $values[$key], 'note' => 'Yoast SEO: ' . substr($key, 6)];
            }
        }

        return $texts;
    }

    public function write(string $objectType, int $sourceId, int $id, array $texts): void
    {
        $this->saveTermFields($id, $texts);
    }

    public function replaces(string $objectType, int $id): array
    {
        return [];
    }

    public function copyTermFields(string $type, int $sourceId, int $targetId, bool $isNew): void
    {
        $values = $type === 'term' && $isNew ? $this->termFields($sourceId) : [];
        $this->saveTermFields($targetId, array_diff_key($values, array_flip(self::TERM_OWN)));
    }

    /**
     * @return array<string, mixed>
     */
    private function termFields(int $id): array
    {
        $term = get_term($id);
        $all = get_option(self::TERM_OPTION);

        return $term instanceof \WP_Term && is_array($all[$term->taxonomy][$id] ?? null)
            ? $all[$term->taxonomy][$id]
            : [];
    }

    /**
     * @param array<string, mixed> $values
     */
    private function saveTermFields(int $id, array $values): void
    {
        $term = get_term($id);

        if ($values !== [] && $term instanceof \WP_Term && class_exists(\WPSEO_Taxonomy_Meta::class)) {
            // Fields that are left out would be lost.
            \WPSEO_Taxonomy_Meta::set_values($id, $term->taxonomy, $values + $this->termFields($id));
        }
    }
}
