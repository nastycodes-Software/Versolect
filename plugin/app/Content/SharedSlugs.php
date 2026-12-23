<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Services\NewContentLanguage;
use Versolect\Infrastructure\Database\Database;
use Versolect\Infrastructure\WordPress\LanguageSql;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\Infrastructure\WordPress\WpContentAdapter;

/**
 * Lets content in different languages use the same slug: /team/ and /de/team/.
 * A slug only has to be unique within its language.
 */
final class SharedSlugs
{
    private const ALIAS = 'versolect_slug';
    private const CHUNK = 500;

    /**
     * While WordPress saves a term, its look-ups of names and slugs only see
     * this language.
     *
     * @var array{taxonomy: string, language: string}|null
     */
    private ?array $scope = null;
    private bool $isFixed = false;

    public function __construct(
        private SettingsManager $settings,
        private LanguageManager $languages,
        private LanguageSql $sql,
        private Database $db,
        private NewContentLanguage $newContent
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addFilter('wp_unique_post_slug', [$this, 'uniquePostSlug'], 10, 6);
        $wp->addFilter('pre_insert_term', [$this, 'beforeInsert'], PHP_INT_MAX, 2);
        $wp->addFilter('wp_update_term_parent', [$this, 'beforeUpdate'], PHP_INT_MAX, 3);
        $wp->addFilter('terms_clauses', [$this, 'lookups'], 20, 3);
        $wp->addFilter('wp_insert_term_duplicate_term_check', [$this, 'duplicate'], 10, 3);

        foreach (['created_term', 'edit_terms'] as $hook) {
            $wp->addAction($hook, [$this, 'afterSave'], PHP_INT_MIN);
        }
    }

    /**
     * Create terms of a taxonomy that get their language only afterwards.
     *
     * @template T
     * @param callable(): T $create
     * @return T
     */
    public function within(string $taxonomy, string $language, callable $create): mixed
    {
        $this->scope($taxonomy, $language);
        $this->isFixed = true;

        try {
            return $create();
        } finally {
            $this->isFixed = false;
            $this->scope = null;
        }
    }

    public function uniquePostSlug(
        string $slug,
        int $postId,
        string $status,
        string $postType,
        int $parent,
        string $original
    ): string {
        if (
            $slug === $original
            || $this->languages->default() === null
            || !in_array($postType, $this->settings->get()->enabledPostTypes, true)
            || $this->isReserved($original, $postType, $parent)
            || $this->isPostSlugTaken($original, $postId, $postType, $parent)
        ) {
            return $slug;
        }

        return $original;
    }

    public function beforeInsert(mixed $term, string $taxonomy): mixed
    {
        if (!$this->isFixed) {
            $this->scope($taxonomy, $this->newContent->get() ?? $this->languages->default()->code ?? '');
        }

        return $term;
    }

    public function beforeUpdate(mixed $parent, int $termId, string $taxonomy): mixed
    {
        $this->scope($taxonomy, $this->languageOf('term', $termId));

        return $parent;
    }

    public function afterSave(): void
    {
        if (!$this->isFixed) {
            $this->scope = null;
        }
    }

    /**
     * @param array<string, string> $clauses
     * @param array<int, string>    $taxonomies
     * @param array<string, mixed>  $args
     * @return array<string, string>
     */
    public function lookups(array $clauses, array $taxonomies, array $args): array
    {
        if (
            $this->scope === null
            || !$this->isSaving()
            || $taxonomies !== [$this->scope['taxonomy']]
            || (empty($args['slug']) && empty($args['name']) && ($args['parent'] ?? '') === '')
        ) {
            return $clauses;
        }

        $clauses['join'] .= $this->sql->join('term', 't.term_id', self::ALIAS);
        $clauses['where'] .= ' AND ' . $this->sql->matches($this->scope['language'], self::ALIAS);

        return $clauses;
    }

    /**
     * After inserting a term WordPress deletes it again when an older one has
     * the same slug and parent.
     */
    public function duplicate(mixed $duplicate, mixed $term, string $taxonomy): mixed
    {
        return is_object($duplicate)
            && $this->scope !== null
            && $this->scope['taxonomy'] === $taxonomy
            && $this->languageOf('term', (int) $duplicate->term_id) !== $this->scope['language']
                ? null
                : $duplicate;
    }

    /**
     * Give an object a free slug after its language has changed.
     */
    public function repair(string $objectType, int $id): void
    {
        if ($objectType === 'term') {
            $term = get_term($id);

            if ($term instanceof \WP_Term && $this->isTermSlugTaken($term)) {
                wp_update_term($id, $term->taxonomy, ['slug' => wp_unique_term_slug($term->slug, $term)]);
            }

            return;
        }

        $post = get_post($id);

        if (!($post instanceof \WP_Post) || $post->post_name === '') {
            return;
        }

        $slug = wp_unique_post_slug(
            $post->post_name,
            $id,
            $post->post_status,
            $post->post_type,
            $post->post_parent
        );

        if ($slug !== $post->post_name) {
            wp_update_post(['ID' => $id, 'post_name' => $slug]);
        }
    }

    /**
     * The same for many objects that now belong to the default language.
     *
     * @param list<int> $ids
     */
    public function repairAll(string $objectType, array $ids): void
    {
        [$table, $idColumn, $slugColumn] = $objectType === 'term'
            ? [$this->db->table('terms'), 'term_id', 'slug']
            : [$this->db->table('posts'), 'ID', 'post_name'];
        $join = $this->sql->join($objectType, "other.{$idColumn}");
        $matches = $this->sql->matches($this->languages->default()->code ?? '');

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $list = implode(',', array_map('intval', $chunk));
            // Finds candidates; repair() applies the exact rules.
            $rows = $this->db->select(
                "SELECT DISTINCT self.{$idColumn} AS id FROM {$table} self
                 JOIN {$table} other ON other.{$slugColumn} = self.{$slugColumn}
                    AND other.{$idColumn} <> self.{$idColumn}{$join}
                 WHERE self.{$idColumn} IN ({$list}) AND self.{$slugColumn} <> '' AND {$matches}"
            );

            foreach ($rows as $row) {
                $this->repair($objectType, (int) $row['id']);
            }
        }
    }

    /**
     * WordPress reports no end when it refuses to save a term. The scope must
     * not reach later look-ups then.
     */
    private function isSaving(): bool
    {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Nothing else tells.
        $callers = array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), 'function');

        if ($this->isFixed || array_intersect(['wp_insert_term', 'wp_update_term'], $callers) !== []) {
            return true;
        }

        $this->scope = null;

        return false;
    }

    private function scope(string $taxonomy, string $language): void
    {
        $isTranslated = in_array($taxonomy, $this->settings->get()->enabledTaxonomies, true);
        $this->scope = $isTranslated && $language !== '' ? compact('taxonomy', 'language') : null;
    }

    private function languageOf(string $objectType, int $id, ?string $default = null): string
    {
        $language = get_metadata($objectType, $id, WpContentAdapter::LANG_META, true);

        return is_string($language) && $language !== ''
            ? $language
            : ($default ?? $this->languages->default()->code ?? '');
    }

    /**
     * Slugs WordPress never allows, whatever their language is.
     */
    private function isReserved(string $slug, string $postType, int $parent): bool
    {
        global $wp_rewrite;

        // The filters of WordPress itself.
        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $isBad = is_post_type_hierarchical($postType)
            ? apply_filters('wp_unique_post_slug_is_bad_hierarchical_slug', false, $slug, $postType, $parent)
            : apply_filters('wp_unique_post_slug_is_bad_flat_slug', false, $slug, $postType);
        // phpcs:enable

        return $isBad
            || $slug === 'embed'
            || in_array($slug, (array) $wp_rewrite->feeds, true)
            || preg_match('~^(' . preg_quote($wp_rewrite->pagination_base, '~') . ')?\d+$~', $slug) === 1;
    }

    private function isPostSlugTaken(string $slug, int $postId, string $postType, int $parent): bool
    {
        $isHierarchical = is_post_type_hierarchical($postType);
        $matches = '(p.post_type = %s AND ' . $this->sql->matches($this->languageOf('post', $postId, $this->newContent->get())) . ')';

        return $this->db->selectRow(
            "SELECT p.ID FROM {$this->db->table('posts')} p {$this->sql->join('post', 'p.ID')}
             WHERE p.post_name = %s AND p.ID <> %d AND "
                // Attachments have no language of their own.
                . ($isHierarchical ? "p.post_parent = %d AND (p.post_type = 'attachment' OR {$matches})" : $matches)
                . ' LIMIT 1',
            [$slug, $postId, ...($isHierarchical ? [$parent] : []), $postType]
        ) !== null;
    }

    private function isTermSlugTaken(\WP_Term $term): bool
    {
        return $this->db->selectRow(
            "SELECT t.term_id FROM {$this->db->table('terms')} t
             JOIN {$this->db->table('term_taxonomy')} tt ON tt.term_id = t.term_id
             {$this->sql->join('term', 't.term_id')}
             WHERE t.slug = %s AND t.term_id <> %d AND tt.taxonomy = %s
                AND {$this->sql->matches($this->languageOf('term', $term->term_id))} LIMIT 1",
            [$term->slug, $term->term_id, $term->taxonomy]
        ) !== null;
    }
}
