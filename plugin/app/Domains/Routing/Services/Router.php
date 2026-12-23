<?php

declare(strict_types=1);

namespace Versolect\Domains\Routing\Services;

use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Contracts\UrlStrategyInterface;
use Versolect\Domains\Routing\Strategies\HostStrategy;
use Versolect\Domains\Routing\Strategies\PrefixStrategy;
use Versolect\Domains\Routing\Strategies\QueryStrategy;
use Versolect\Domains\Routing\UrlBases;
use Versolect\Domains\Routing\UrlConfig;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\Request;
use Versolect\Infrastructure\WordPress\TypeBases;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * The language of the current request, and URLs in any language.
 */
final class Router
{
    private ?UrlConfig $config = null;
    private ?UrlStrategyInterface $strategy = null;
    /** @var UrlBases|false|null False: there are none. */
    private UrlBases|false|null $bases = null;
    private ?bool $frontend = null;
    private string|false|null $requested = false;
    /** @var list<string|null> Languages that code has switched to; null stands for all. */
    private array $switched = [];

    /**
     * @param string $home The unfiltered home URL.
     */
    public function __construct(
        private LanguageManager $languages,
        private SettingsManager $settings,
        private WordPressContextInterface $wp,
        private TypeBases $types,
        private string $home
    ) {
    }

    /**
     * Forget everything derived from the request, languages and settings.
     */
    public function reset(): void
    {
        $this->config = null;
        $this->strategy = null;
        $this->bases = null;
        $this->frontend = null;
        $this->requested = false;
    }

    public function strategy(): UrlStrategyInterface
    {
        return $this->strategy ??= $this->createStrategy();
    }

    /**
     * Whether this request shows the site to a visitor in one language. Admin
     * screens, cron, WP-CLI and REST requests without a language see everything.
     */
    public function isFrontend(): bool
    {
        if ($this->switched !== []) {
            return end($this->switched) !== null;
        }

        return $this->frontend ??= $this->languages->default() !== null
            && (bool) $this->wp->applyFilters('versolect_is_frontend', $this->detectFrontend());
    }

    /**
     * The language the request names, or null.
     */
    public function requested(): ?string
    {
        if ($this->switched !== []) {
            return end($this->switched);
        }

        if ($this->requested === false) {
            $url = $this->currentUrl();
            $this->requested = $this->strategy()->detect($url)
                ?? ($this->isRest() ? (new QueryStrategy($this->config()))->detect($url) : null);
        }

        return $this->requested;
    }

    /**
     * Treat what follows as a page in this language, or as a request without
     * any. Every call needs a leave(); see LanguageSwitch.
     */
    public function enter(?string $code): void
    {
        $this->switched[] = $code;
    }

    public function leave(): void
    {
        array_pop($this->switched);
    }

    public function current(): string
    {
        return $this->requested() ?? $this->config()->default;
    }

    public function default(): string
    {
        return $this->config()->default;
    }

    public function localize(string $url, ?string $code = null): string
    {
        if ($this->languages->default() === null) {
            return $url;
        }

        $code ??= $this->current();

        return $this->strategy()->localize(
            $this->mapPath($url, fn (string $path, UrlBases $bases): string => $bases->translate(
                $bases->restore($path, $this->languageOf($url)),
                $code
            )),
            $code
        );
    }

    /**
     * The language of the content a URL of this site leads to.
     */
    public function languageOf(string $url): string
    {
        return $this->strategy()->detect($url) ?? $this->config()->default;
    }

    /**
     * A URL as WordPress itself would write it, without any language.
     */
    public function internal(string $url): string
    {
        $strategy = $this->strategy();
        $url = $this->mapPath($url, fn (string $path, UrlBases $bases): string => $bases->restore(
            $path,
            $this->languageOf($url)
        ));

        return match (true) {
            $this->languages->default() === null => $url,
            $strategy instanceof PrefixStrategy => $strategy->strip($url),
            default => $strategy->localize($url, $this->config()->default),
        };
    }

    /**
     * Home page of a language.
     */
    public function home(?string $code = null): string
    {
        return $this->localize(rtrim($this->home, '/') . '/', $code);
    }

    /**
     * URL of the page that is shown. For requests of its scripts it is the page
     * that sent them.
     */
    public function currentUrl(): string
    {
        return $this->referer() ?? $this->requestUrl();
    }

    /**
     * URL of the current request. A Host header that is not one of the site's
     * own hosts is ignored, so it can never reach links or redirects.
     */
    public function requestUrl(): string
    {
        $config = $this->config();
        $host = strtolower(Request::header('HTTP_HOST'));
        $uri = Request::uri();

        return $config->scheme . '://'
            . (in_array($host, $this->strategy()->hosts(), true) ? $host : $config->host)
            . (str_starts_with($uri, '/') ? '' : '/') . $uri;
    }

    public function isOwnUrl(string $url): bool
    {
        return UrlConfig::split($url, $this->strategy()->hosts()) !== null;
    }

    /**
     * Change the part of a URL behind the home page and the language.
     *
     * @param callable(string, UrlBases): string $map
     */
    private function mapPath(string $url, callable $map): string
    {
        $bases = $this->bases();
        $parts = $bases === null ? null : UrlConfig::split($url, $this->strategy()->hosts());

        if ($bases === null || $parts === null) {
            return $url;
        }

        $language = $this->strategy() instanceof PrefixStrategy
            ? '(?:/(?:' . implode('|', array_map('preg_quote', $this->config()->codes)) . ')(?=[/?#]|$))?'
            : '';
        $home = '~^' . preg_quote($this->config()->path, '~') . $language . '(?=[/?#]|$)~i';

        return preg_match($home, $parts['rest'], $match) === 1
            ? $parts['scheme'] . $parts['host'] . $match[0] . $map(substr($parts['rest'], strlen($match[0])), $bases)
            : $url;
    }

    /**
     * Translated URL bases, or null when there are none.
     */
    private function bases(): ?UrlBases
    {
        $settings = $this->settings->get();

        if ($this->bases !== null) {
            return $this->bases ?: null;
        }

        $isReady = did_action('wp_loaded') > 0;
        $more = $isReady ? (array) $this->wp->applyFilters('versolect_url_bases', []) : [];

        if ($settings->slugs === [] && $more === []) {
            // Without any the paths need no work at all.
            $this->bases = $isReady ? false : null;

            return null;
        }

        $bases = new UrlBases();

        foreach ($more as $base => $translations) {
            unset($translations[$this->config()->default]);
            $bases->add((string) $base, true, $translations, true);
        }

        foreach ($settings->slugs as $key => $translations) {
            [$objectType, $name] = explode(':', $key, 2) + [1 => ''];
            $isTranslated = $name === '' || in_array(
                $name,
                $objectType === 'term' ? $settings->enabledTaxonomies : $settings->enabledPostTypes,
                true
            );
            $type = $isTranslated ? $this->types->find($key) : null;

            // The address of a page, such as the shop, follows the page.
            if ($type !== null && !($type['isPage'] && isset($more[$type['base']]))) {
                // The default language keeps the slug the type was registered with.
                unset($translations[$this->config()->default]);
                $bases->add($type['base'], $type['isArchive'], $translations, $type['isPage']);
            }
        }

        // Post types and taxonomies are complete once "init" is over.
        if ($isReady) {
            $this->bases = $bases;
        }

        return $bases;
    }

    private function config(): UrlConfig
    {
        return $this->config ??= new UrlConfig(
            $this->home,
            array_map(static fn (Language $l): string => $l->code, $this->languages->all()),
            $this->languages->default()->code ?? '',
            $this->settings->get()->hideDefaultPrefix
        );
    }

    private function createStrategy(): UrlStrategyInterface
    {
        $settings = $this->settings->get();
        $structure = (string) $this->wp->getOption('permalink_structure', '');
        $mode = $settings->urlMode;

        // A path prefix needs URL rewriting on the server.
        if ($mode === 'prefix' && ($structure === '' || str_starts_with($structure, '/index.php'))) {
            $mode = 'query';
        }

        return match ($mode) {
            'subdomain' => HostStrategy::subdomains($this->config()),
            'domain' => HostStrategy::domains($this->config(), $settings->domainMap),
            'query' => new QueryStrategy($this->config()),
            default => new PrefixStrategy($this->config()),
        };
    }

    private function detectFrontend(): bool
    {
        if (wp_doing_cron() || wp_installing() || (defined('WP_CLI') && WP_CLI)) {
            return false;
        }

        if ($this->referer() !== null) {
            return true;
        }

        if (wp_doing_ajax()) {
            return false;
        }

        if ($this->wp->isAdmin() || ($GLOBALS['pagenow'] ?? '') !== 'index.php') {
            return false;
        }

        return !$this->isRest() || $this->requested() !== null;
    }

    private function isRest(): bool
    {
        if (Request::query('rest_route') !== null) {
            return true;
        }

        $url = $this->currentUrl();
        $strategy = $this->strategy();
        $path = (string) wp_parse_url($strategy instanceof PrefixStrategy ? $strategy->strip($url) : $url, PHP_URL_PATH);

        return str_starts_with($path . '/', $this->config()->path . '/' . rest_get_url_prefix() . '/');
    }

    /**
     * AJAX requests belong to the front-end page that sent them. Plugins can
     * name further requests for which this is true.
     */
    private function referer(): ?string
    {
        $referer = $this->wp->applyFilters('versolect_follow_referer', wp_doing_ajax())
            ? (string) wp_get_raw_referer()
            : '';

        return $referer !== '' && $this->isOwnUrl($referer) && !str_contains($referer, '/wp-admin/')
            ? $referer
            : null;
    }
}
