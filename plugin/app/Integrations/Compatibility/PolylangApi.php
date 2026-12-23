<?php

declare(strict_types=1);

// The hooks of Polylang, which themes and plugins already use.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound

namespace Versolect\Integrations\Compatibility;

use Versolect\Content\StoredStrings;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Domains\Translation\Services\NewContentLanguage;
use Versolect\Frontend\LanguageLinks;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Answers the documented functions and filters of Polylang, so themes and
 * plugins made for it keep working. The functions are in app/compat.php.
 */
final class PolylangApi
{
    public function __construct(
        private LanguageManager $languages,
        private Router $router,
        private SettingsManager $settings,
        private ContentTranslationService $content,
        private NewContentLanguage $newContent,
        private StringManager $strings,
        private StoredStrings $stored,
        private LanguageLinks $links,
        private LanguageData $data
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        // Themes have added their filters by now.
        $wp->addAction('init', function (): void {
            foreach (['post' => 'pll_get_post_types', 'term' => 'pll_get_taxonomies'] as $type => $hook) {
                $names = array_filter((array) apply_filters($hook, [], false), 'is_string');
                $this->settings->require($type, array_values($names));
            }
        }, PHP_INT_MIN);

        $wp->addFilter('versolect_sync_meta', [$this, 'syncMeta'], 20, 5);
        $wp->addFilter('versolect_sync_meta_value', [$this, 'metaValue'], 20, 6);
        $wp->addFilter('versolect_hreflang', static fn (array $links): array
            => (array) apply_filters('pll_rel_hreflang_attributes', $links));
        $wp->addFilter('versolect_alternates', static function (array $urls): array {
            foreach ($urls as $code => $url) {
                $urls[$code] = apply_filters('pll_translation_url', $url, $code);
            }

            return array_filter($urls, static fn (mixed $url): bool => is_string($url) && $url !== '');
        });

        $wp->addAction('wp_after_insert_post', function (int $id, \WP_Post $post): void {
            if (has_action('pll_save_post') !== false && $this->content->isTranslatable('post', $id)) {
                do_action('pll_save_post', $id, $post, $this->translations('post', $id));
            }
        }, 20, 2);

        foreach (['created_term', 'edited_term'] as $hook) {
            $wp->addAction($hook, function (int $id, int $ttId, string $taxonomy): void {
                if (has_action('pll_save_term') !== false && $this->content->isTranslatable('term', $id)) {
                    do_action('pll_save_term', $id, $taxonomy, $this->translations('term', $id));
                }
            }, 20, 3);
        }
    }

    public function syncMeta(bool $isIncluded, string $key, string $type, bool $withText, int $id = 0): bool
    {
        $hook = $type === 'term' ? 'pll_copy_term_metas' : 'pll_copy_post_metas';

        if (has_filter($hook) === false) {
            return $isIncluded;
        }

        // The filter receives a list and adds or removes keys.
        return in_array($key, (array) apply_filters($hook, $isIncluded ? [$key] : [], !$withText, $id, 0, ''), true);
    }

    public function metaValue(
        mixed $value,
        string $key,
        string $language,
        int $sourceId,
        int $targetId,
        string $type = 'post'
    ): mixed {
        $hook = $type === 'term' ? 'pll_translate_term_meta' : 'pll_translate_post_meta';

        return apply_filters($hook, $value, $key, $language, $sourceId, $targetId);
    }

    public function language(string $field, ?string $code = null): mixed
    {
        if ($code === null) {
            return $this->router->isFrontend()
                ? $this->data->field($this->languages->findByCode($this->router->current()), $field)
                : false;
        }

        return $this->data->field($this->languages->findByCode($code), $field);
    }

    public function defaultLanguage(string $field): mixed
    {
        return $this->data->field($this->languages->default(), $field);
    }

    /**
     * @param array<string, mixed> $args
     * @return list<mixed>
     */
    public function list(array $args): array
    {
        $languages = empty($args['hide_empty']) ? $this->languages->all() : array_values(array_filter(
            $this->languages->all(),
            fn (Language $language): bool => $this->countPosts($language->code, []) > 0
        ));
        $field = (string) ($args['fields'] ?? 'slug');

        return array_map(
            fn (Language $language): mixed => $this->data->field($language, $field === '' ? OBJECT : $field),
            $languages
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return string|array<string, array<string, mixed>>
     */
    public function switcher(array $args): string|array
    {
        $args += [
            'dropdown' => 0, 'show_names' => 1, 'display_names_as' => 'name', 'show_flags' => 0, 'force_home' => 0,
            'hide_if_no_translation' => 0, 'hide_current' => 0, 'hide_if_empty' => 1, 'post_id' => null, 'raw' => 0,
        ];
        $own = $args['post_id'] === null ? null : $this->translations('post', (int) $args['post_id']);
        $items = [];

        foreach ($this->links->all() as $i => $link) {
            $language = $link['language'];
            $id = $own[$language->code] ?? 0;
            $exists = $own === null ? $link['isTranslated'] : $id > 0;
            $isCurrent = $link['isCurrent'] && $this->router->isFrontend();

            if (
                ($args['hide_current'] && $isCurrent)
                || ($args['hide_if_no_translation'] && !$exists)
                || ($args['hide_if_empty'] && !$isCurrent && !$exists && $this->countPosts($language->code, []) === 0)
            ) {
                continue;
            }

            $data = $this->data->of($language);
            $items[$language->code] = [
                'id' => $language->id,
                'order' => $language->order,
                'slug' => $language->code,
                'locale' => $data['w3c'],
                'is_rtl' => $data['is_rtl'],
                'name' => $args['display_names_as'] === 'slug' ? $language->code : $language->nativeName,
                'url' => match (true) {
                    (bool) $args['force_home'], $own !== null && $id === 0 => $data['home_url'],
                    $own !== null => (string) get_permalink($id),
                    default => $link['url'],
                },
                'flag' => $data['flag'],
                'current_lang' => $isCurrent,
                'no_translation' => !$exists,
                'classes' => array_values(array_filter([
                    'lang-item',
                    "lang-item-{$language->id}",
                    "lang-item-{$language->code}",
                    $isCurrent ? 'current-lang' : '',
                    $exists ? '' : 'no-translation',
                    $i === 0 ? 'lang-item-first' : '',
                ])),
                'link_classes' => [],
            ];
        }

        if ($args['raw']) {
            return $items;
        }

        $html = $args['dropdown'] ? $this->dropdown($items, $args) : $this->items($items, $args);

        return (string) apply_filters('pll_the_languages', $html, $args);
    }

    /**
     * @param array<string, array<string, mixed>> $items
     * @param array<string, mixed>                $args
     */
    private function items(array $items, array $args): string
    {
        $html = '';

        foreach ($items as $item) {
            $html .= sprintf(
                "\t<li class=\"%s\"><a lang=\"%3\$s\" hreflang=\"%3\$s\" href=\"%2\$s\"%4\$s>%5\$s</a></li>\n",
                esc_attr(implode(' ', $item['classes'])),
                esc_url($item['url']),
                esc_attr($item['locale']),
                $item['current_lang'] ? ' aria-current="true"' : '',
                ($args['show_flags'] ? $item['flag'] : '') . ($args['show_names'] ? esc_html($item['name']) : '')
            );
        }

        return $html;
    }

    /**
     * @param array<string, array<string, mixed>> $items
     * @param array<string, mixed>                $args
     */
    private function dropdown(array $items, array $args): string
    {
        $options = '';

        foreach ($items as $item) {
            $options .= sprintf(
                '<option value="%s" lang="%s"%s>%s</option>',
                esc_url($item['url']),
                esc_attr($item['locale']),
                selected($item['current_lang'], true, false),
                esc_html($item['name'])
            );
        }

        return $options === '' ? '' : sprintf(
            '<select name="%1$s" id="%1$s" class="pll-switcher-select" aria-label="%2$s"'
                . ' onchange="location.href=this.value">%3$s</select>',
            esc_attr('lang_choice_' . (is_scalar($args['dropdown']) ? (string) $args['dropdown'] : '1')),
            esc_attr__('Languages', 'versolect'),
            $options
        );
    }

    /**
     * @param array<string, mixed> $args
     */
    public function countPosts(string $code, array $args): int
    {
        $query = new \WP_Query([
            'post_type' => $args['post_type'] ?? 'post',
            'post_status' => $args['post_status'] ?? 'publish',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'lang' => $code,
        ] + $args);

        return $query->found_posts;
    }

    /**
     * @param 'post'|'term' $type
     * @return array<string, int> Language code => id.
     */
    public function translations(string $type, int $id): array
    {
        return array_map(
            static fn (array $member): int => $member['objectId'],
            $this->content->getTranslations($type, $id)
        );
    }

    /**
     * Id of a translation; false for content that has no language at all.
     *
     * @param 'post'|'term' $type
     */
    public function translation(string $type, int $id, string $code): int|false
    {
        $code = $code !== '' ? $code : ($this->router->isFrontend() ? $this->router->current() : '');

        if ($code === '' || $this->content->getLanguage($type, $id) === null) {
            return false;
        }

        return $this->translations($type, $id)[strtolower($code)] ?? 0;
    }

    /**
     * @param 'post'|'term' $type
     */
    public function setLanguage(string $type, int $id, string $code): bool
    {
        try {
            $this->content->setLanguage($type, $id, $code);

            return true;
        } catch (DomainException) {
            return false;
        }
    }

    /**
     * Replace the translations of a group by exactly these.
     *
     * @param 'post'|'term'      $type
     * @param array<string, int> $ids Language code => id.
     * @return array<string, int>
     */
    public function saveTranslations(string $type, array $ids): array
    {
        $ids = array_filter(array_map('intval', $ids));

        if ($ids === []) {
            return [];
        }

        try {
            $first = (int) reset($ids);
            $this->content->setLanguage($type, $first, (string) array_key_first($ids));

            foreach (array_diff($this->translations($type, $first), $ids) as $old) {
                $this->content->unlink($type, $old);
            }

            foreach ($ids as $code => $id) {
                if ($id !== $first && ($this->translations($type, $first)[$code] ?? 0) !== $id) {
                    if (count($this->translations($type, $id)) > 1) {
                        $this->content->unlink($type, $id);
                    }

                    $this->content->link($type, $first, $id, (string) $code);
                }
            }
        } catch (DomainException) {
            return [];
        }

        return $this->translations($type, $first);
    }

    /**
     * Create a post or a term in a language, and link it with others.
     *
     * @param 'post'|'term'      $type
     * @param array<string, int> $translations
     * @param callable(): mixed  $create Returns an id, an array with term_id or an error.
     */
    public function insert(string $type, string $code, array $translations, callable $create): mixed
    {
        $language = $this->languages->findByCode($code);

        if ($language === null) {
            return new \WP_Error('invalid_language', __('Not found.', 'versolect'));
        }

        $result = $this->newContent->within($language->code, $create);
        $id = is_array($result) ? (int) ($result['term_id'] ?? 0) : (is_int($result) ? $result : 0);

        if ($id > 0) {
            $this->setLanguage($type, $id, $language->code);

            if ($translations !== []) {
                $this->saveTranslations($type, [$language->code => $id] + $translations);
            }
        }

        return $result;
    }

    public function registerString(string $name, string $value, string $group, bool $isMultiline): void
    {
        $this->stored->add($group, $name, $value, $isMultiline);
    }

    public function translateString(string $value, ?string $code = null): string
    {
        return $this->strings->translateText($value, $code);
    }

    /**
     * @param 'post'|'term' $type
     */
    public function isTranslated(string $type, string $name): bool
    {
        $settings = $this->settings->get();

        return in_array($name, $type === 'term' ? $settings->enabledTaxonomies : $settings->enabledPostTypes, true);
    }
}
