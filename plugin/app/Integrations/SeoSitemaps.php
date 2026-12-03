<?php

declare(strict_types=1);

namespace Versolect\Integrations;

use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Routing\Strategies\HostStrategy;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Frontend\LanguageLinks;
use Versolect\Infrastructure\WordPress\LanguageSql;

/**
 * What the SEO plugins have in common: their sitemaps follow the same rules as
 * those of WordPress, see {@see \Versolect\Frontend\Sitemaps}, and Open Graph
 * tags name the other languages of a page.
 */
final class SeoSitemaps
{
    public function __construct(
        private Router $router,
        private LanguageManager $languages,
        private LanguageLinks $links,
        private LanguageSql $sql,
        private SettingsManager $settings
    ) {
    }

    /**
     * Both plugins read posts with SQL of their own and terms with get_terms().
     */
    public function scopeTerms(): void
    {
        add_filter('get_terms_args', function (array $args): array {
            if ((string) get_query_var('sitemap') !== '' && $this->router->isFrontend()) {
                $args['lang'] ??= $this->hasOwnHosts() ? $this->router->current() : '';
            }

            return $args;
        });
    }

    /**
     * @param string $posts Name or alias of the table with the posts.
     */
    public function join(mixed $join, string $posts): string
    {
        return ' ' . (is_string($join) ? $join : '')
            . ($this->hasOwnHosts() ? $this->sql->join('post', "{$posts}.ID") : '') . ' ';
    }

    /**
     * @param string $posts Name or alias of the table with the posts.
     */
    public function where(mixed $where, string $posts): string
    {
        return ' ' . (is_string($where) ? $where : '')
            . ($this->hasOwnHosts() ? ' AND ' . $this->sql->matchesOrUntranslated(
                $this->router->current(),
                "{$posts}.post_type",
                $this->settings->get()->enabledPostTypes
            ) : '') . ' ';
    }

    /**
     * Address of something that is no post or term, such as the home page, in
     * the language of the page.
     */
    public function localize(string $url): string
    {
        return $url !== '' && $this->router->isFrontend() ? $this->router->localize($url) : $url;
    }

    public function homePage(): string
    {
        return $this->router->home();
    }

    /**
     * Home pages of the other languages, if they are no pages of their own.
     *
     * @return list<string>
     */
    public function homePages(): array
    {
        if ($this->hasOwnHosts() || get_option('show_on_front') !== 'posts' || $this->languages->default() === null) {
            return [];
        }

        return array_values(array_map(
            fn (Language $language): string => $this->router->home($language->code),
            array_filter($this->languages->enabled(), static fn (Language $language): bool => !$language->isDefault)
        ));
    }

    /**
     * Locales of the translations of this page, as Facebook writes them.
     *
     * @return list<string>
     */
    public function alternateLocales(): array
    {
        $locales = [];

        foreach (array_keys($this->router->isFrontend() ? $this->links->alternates() : []) as $code) {
            $language = $code === $this->router->current() ? null : $this->languages->findByCode((string) $code);

            // They need a country: "de_DE", never "ja".
            if ($language !== null && preg_match('/^[a-z]{2,3}_[A-Z]{2}/', $language->locale, $match) === 1) {
                $locales[] = $match[0];
            }
        }

        return $locales;
    }

    public function printAlternateLocales(): void
    {
        foreach ($this->alternateLocales() as $locale) {
            printf('<meta property="og:locale:alternate" content="%s">' . "\n", esc_attr($locale));
        }
    }

    /**
     * Each language has its own host and therefore its own sitemap.
     */
    public function hasOwnHosts(): bool
    {
        return $this->router->isFrontend() && $this->router->strategy() instanceof HostStrategy;
    }
}
