<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Infrastructure\Database\Database;

/**
 * Where the current page exists in other languages.
 */
final class LanguageLinks
{
    /** @var array<string, string>|null */
    private ?array $alternates = null;

    public function __construct(
        private Router $router,
        private LanguageManager $languages,
        private ContentTranslationService $content,
        private ContentLanguage $language,
        private Database $db
    ) {
    }

    public function reset(): void
    {
        $this->alternates = null;
    }

    /**
     * URLs of the current page in every enabled language it really exists in,
     * its own included. Empty for pages without a counterpart, such as search
     * results or date archives.
     *
     * @return array<string, string> Language code => URL.
     */
    public function alternates(): array
    {
        /** @var array<string, string> $alternates */
        $alternates = $this->alternates
            ?? array_intersect_key((array) apply_filters('versolect_alternates', $this->resolve()), $this->enabled());

        return $this->alternates = $alternates;
    }

    /**
     * One entry per enabled language. Without a translation the link leads to
     * the same archive or to the home page of that language.
     *
     * @return list<array{language: Language, url: string, isCurrent: bool, isTranslated: bool}>
     */
    public function all(): array
    {
        if ($this->languages->default() === null) {
            return [];
        }

        $alternates = $this->alternates();
        $sameUrl = $this->router->isFrontend() && !is_paged() && (is_author() || is_date() || is_search());
        $links = [];

        foreach ($this->enabled() as $code => $language) {
            $links[] = [
                'language' => $language,
                'url' => $alternates[$code] ?? ($sameUrl
                    ? $this->router->localize($this->router->currentUrl(), $code)
                    : $this->router->home($code)),
                'isCurrent' => $code === $this->router->current(),
                'isTranslated' => isset($alternates[$code]) || $sameUrl,
            ];
        }

        return $links;
    }

    /**
     * @return array<string, string>
     */
    private function resolve(): array
    {
        if ($this->languages->default() === null || is_404()) {
            return [];
        }

        $object = get_queried_object();

        // The posts page and a static front page are ordinary pages here.
        if ($object instanceof \WP_Post) {
            return $this->urls('post', $object->ID, static fn (int $id): string|false => is_post_publicly_viewable($id)
                ? get_permalink($id)
                : false);
        }

        if ($object instanceof \WP_Term) {
            return $this->urls('term', $object->term_id, static function (int $id): string|false {
                $url = get_term_link($id);

                return is_string($url) ? $url : false;
            });
        }

        if (is_home()) {
            return $this->archive($this->router->home(), 'post');
        }

        if (is_post_type_archive()) {
            $type = (string) (((array) get_query_var('post_type'))[0] ?? '');

            return $this->archive((string) get_post_type_archive_link($type), $type);
        }

        return [];
    }

    /**
     * @param callable(int): (string|false) $url
     * @return array<string, string>
     */
    private function urls(string $objectType, int $id, callable $url): array
    {
        $ids = array_map(
            static fn (array $member): int => $member['objectId'],
            $this->content->getTranslations($objectType, $id)
        ) ?: [$this->language->of($objectType, $id) => $id];

        return array_filter(array_map($url, $ids));
    }

    /**
     * An archive exists in the languages that have published posts for it.
     *
     * @return array<string, string>
     */
    private function archive(string $url, string $postType): array
    {
        $key = "archive:{$postType}:" . wp_cache_get_last_changed('posts');
        $codes = wp_cache_get($key, 'versolect');

        if (!is_array($codes)) {
            $codes = array_column($this->db->select(
                "SELECT DISTINCT r.language_code AS code FROM {$this->db->table('versolect_translation_relations')} r
                 JOIN {$this->db->table('posts')} p ON p.ID = r.object_id
                 WHERE r.object_type = 'post' AND p.post_type = %s AND p.post_status = 'publish'",
                [$postType]
            ), 'code');
            wp_cache_set($key, $codes, 'versolect', DAY_IN_SECONDS);
        }

        $urls = [];

        foreach ($codes as $code) {
            $urls[(string) $code] = $this->router->localize($url, (string) $code);
        }

        return $urls;
    }

    /**
     * @return array<string, Language>
     */
    private function enabled(): array
    {
        $enabled = [];

        foreach ($this->languages->enabled() as $language) {
            $enabled[$language->code] = $language;
        }

        return $enabled;
    }
}
