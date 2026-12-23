<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Contracts\ContentAdapterInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Domains\Translation\Services\NewContentLanguage;
use Versolect\Infrastructure\WordPress\Request;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * New posts and terms in a chosen language: post-new.php?versolect_lang=de, and a
 * field in the form for new terms. In the classic editor, the boxes for terms
 * and the suggestions for tags only offer those in the language of the post.
 */
final class NewContentScreens
{
    public const PARAM = 'versolect_lang';
    private const FIELD = 'versolect_language';

    public function __construct(
        private SettingsManager $settings,
        private LanguageManager $languages,
        private NewContentLanguage $newContent,
        private ContentAdapterInterface $adapter,
        private ContentTranslationService $content
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addAction('load-post-new.php', [$this, 'start']);
        $wp->addAction('save_post', [$this, 'keep'], 10, 2);
        $wp->addAction('wp_ajax_add-tag', [$this, 'start'], 0);
        $wp->addAction('load-edit-tags.php', [$this, 'start']);
        $wp->addFilter('admin_url', [$this, 'link'], 10, 2);
        $wp->addFilter('get_terms_args', [$this, 'terms'], 10, 2);

        foreach ($this->settings->get()->enabledTaxonomies as $taxonomy) {
            $wp->addAction("{$taxonomy}_add_form_fields", [$this, 'field']);
        }
    }

    /**
     * Content that is created by this request gets the chosen language.
     */
    public function start(): void
    {
        $code = $this->chosen(Request::posted(self::FIELD) ?? Request::query(self::PARAM));

        if ($code !== null) {
            $this->newContent->push($code);
        }
    }

    /**
     * WordPress stores an empty post when the editor opens. Remember the
     * language in it until it is saved.
     */
    public function keep(int $id, \WP_Post $post): void
    {
        $code = $this->newContent->get();

        if ($code !== null && $post->post_status === 'auto-draft' && $this->content->isTranslatable('post', $id)) {
            $this->adapter->setLanguage('post', $id, $code);
        }
    }

    /**
     * "Add new" in a list of one language leads to the editor for that language.
     */
    public function link(string $url, string $path): string
    {
        $code = str_starts_with($path, 'post-new.php') && ($GLOBALS['pagenow'] ?? '') === 'edit.php'
            ? $this->chosen(Request::query(self::PARAM))
            : null;

        return $code === null ? $url : add_query_arg(self::PARAM, $code, $url);
    }

    public function field(): void
    {
        $languages = $this->languages->all();

        if (count($languages) < 2) {
            return;
        }

        $selected = $this->chosen(Request::query(self::PARAM)) ?? $this->languages->default()?->code;
        $options = '';

        foreach ($languages as $language) {
            $options .= sprintf(
                '<option value="%s"%s>%s</option>',
                esc_attr($language->code),
                selected($language->code, $selected, false),
                esc_html($language->nativeName)
            );
        }

        printf(
            '<div class="form-field"><label for="%1$s">%2$s</label><select name="%1$s" id="%1$s">%3$s</select></div>',
            esc_attr(self::FIELD),
            esc_html__('Language', 'versolect'),
            $options // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
        );
    }

    /**
     * @param array<string, mixed>    $args
     * @param array<int, string>|null $taxonomies
     * @return array<string, mixed>
     */
    public function terms(array $args, ?array $taxonomies): array
    {
        if (
            isset($args['lang'])
            || array_filter(array_intersect_key(
                $args,
                array_flip(['include', 'object_ids', 'name', 'slug', 'term_taxonomy_id'])
            )) !== []
            || array_intersect((array) $taxonomies, $this->settings->get()->enabledTaxonomies) === []
        ) {
            return $args;
        }

        $language = $this->edited();

        return $language === null ? $args : ['lang' => $language] + $args;
    }

    /**
     * The language of the post in the editor, or null if there is none.
     */
    private function edited(): ?string
    {
        $screen = $GLOBALS['pagenow'] ?? '';
        $post = get_post();
        $query = ['post_type' => Request::query('post_type'), self::PARAM => Request::query(self::PARAM)];

        if (doing_action('wp_ajax_ajax-tag-search') || doing_action('wp_ajax_get-tagcloud')) {
            // These requests do not name the post, only the page they come from does.
            $url = wp_parse_url((string) wp_get_raw_referer()) ?: [];
            $screen = basename($url['path'] ?? '');
            wp_parse_str($url['query'] ?? '', $query);
            $id = $query['post'] ?? null;
            $post = is_string($id) && (int) $id > 0 ? get_post((int) $id) : null;
        }

        if (!in_array($screen, ['post.php', 'post-new.php'], true)) {
            return null;
        }

        if ($post instanceof \WP_Post) {
            return $this->content->isTranslatable('post', $post->ID)
                ? $this->content->getLanguage('post', $post->ID) ?? $this->languages->default()?->code
                : null;
        }

        // A new post has no id in its address yet.
        return $screen === 'post-new.php'
            && in_array($query['post_type'] ?? 'post', $this->settings->get()->enabledPostTypes, true)
                ? $this->chosen($query[self::PARAM] ?? null) ?? $this->languages->default()?->code
                : null;
    }

    private function chosen(mixed $code): ?string
    {
        return is_string($code) ? $this->languages->findByCode(sanitize_key($code))?->code : null;
    }
}
