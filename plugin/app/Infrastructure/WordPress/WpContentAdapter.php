<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\WordPress;

use Versolect\Content\SharedSlugs;
use Versolect\Domains\Translation\Contracts\ContentAdapterInterface;

/**
 * WordPress implementation of the content adapter for posts (and CPTs) and
 * taxonomy terms. Object language is stored in the `_versolect_language` meta key.
 */
final class WpContentAdapter implements ContentAdapterInterface
{
    public const LANG_META = '_versolect_language';

    public function __construct(private SharedSlugs $slugs)
    {
    }

    public function supports(string $objectType): bool
    {
        return $objectType === 'post' || $objectType === 'term';
    }

    public function getSubtype(string $objectType, int $objectId): ?string
    {
        if ($objectId <= 0) {
            return null;
        }

        if ($objectType === 'term') {
            $term = get_term($objectId);

            return $term instanceof \WP_Term ? $term->taxonomy : null;
        }

        return $objectType === 'post' ? (get_post_type($objectId) ?: null) : null;
    }

    public function getObject(string $objectType, int $objectId): ?array
    {
        if ($objectType === 'term') {
            $term = get_term($objectId);

            if (!($term instanceof \WP_Term)) {
                return null;
            }

            return [
                'title' => $term->name,
                'content' => '',
                'excerpt' => '',
                'author' => 0,
                'type' => 'term',
                'status' => 'publish',
                'slug' => $term->slug,
                'parent' => (int) $term->parent,
                'taxonomy' => $term->taxonomy,
                'description' => $term->description,
            ];
        }

        $post = get_post($objectId, ARRAY_A);

        if (!is_array($post)) {
            return null;
        }

        return [
            'title' => $post['post_title'],
            'content' => $post['post_content'],
            'excerpt' => $post['post_excerpt'],
            'author' => (int) $post['post_author'],
            'type' => $post['post_type'],
            'status' => $post['post_status'],
            'slug' => $post['post_name'],
            'parent' => (int) $post['post_parent'],
            'taxonomy' => '',
            'description' => '',
            'password' => $post['post_password'],
            'date' => $post['post_date'],
            'dateGmt' => $post['post_date_gmt'],
            'order' => (int) $post['menu_order'],
            'commentStatus' => $post['comment_status'],
            'pingStatus' => $post['ping_status'],
        ];
    }

    public function createObject(string $objectType, array $data): int
    {
        if ($objectType === 'term') {
            $taxonomy = (string) ($data['taxonomy'] ?? '');

            return $this->slugs->within(
                $taxonomy,
                (string) ($data['language'] ?? ''),
                fn (): int => $this->createTerm($taxonomy, $data)
            );
        }

        // Core refuses posts without title, content and excerpt; an untitled
        // source is still a valid source.
        add_filter('wp_insert_post_empty_content', '__return_false');
        try {
            $id = wp_insert_post(wp_slash($this->postFields($data)), true);
        } finally {
            remove_filter('wp_insert_post_empty_content', '__return_false');
        }

        return is_wp_error($id) ? 0 : (int) $id;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createTerm(string $taxonomy, array $data): int
    {
        $base = (string) ($data['slug'] ?? '');
        $slug = $base;

        for ($i = 2; $slug !== '' && get_term_by('slug', $slug, $taxonomy) !== false; $i++) {
            $slug = $base . '-' . $i;
        }

        $result = wp_insert_term(wp_slash((string) ($data['title'] ?? '')), $taxonomy, [
            'description' => wp_slash((string) ($data['description'] ?? '')),
            'slug' => $slug,
            'parent' => (int) ($data['parent'] ?? 0),
        ]);

        return is_array($result) ? (int) $result['term_id'] : 0;
    }

    public function updateObject(string $objectType, int $objectId, array $data): bool
    {
        if ($objectType === 'term') {
            $term = get_term($objectId);

            if (!($term instanceof \WP_Term)) {
                return false;
            }

            $fields = isset($data['title']) ? ['name' => $data['title']] : [];
            $fields += array_intersect_key($data, array_flip(['slug', 'description', 'parent']));

            return !is_wp_error(wp_update_term($objectId, $term->taxonomy, wp_slash($fields)));
        }

        // WordPress would filter the stored text again, with the rights of the
        // current user or, in cron jobs, of nobody. Text that stays as it is
        // must not lose anything.
        $isFiltered = has_filter('content_save_pre', 'wp_filter_post_kses') !== false
            && array_intersect(['title', 'content', 'excerpt'], array_keys($data)) === [];

        if ($isFiltered) {
            kses_remove_filters();
        }

        try {
            // Without edit_date a draft would lose the date again.
            $fields = ['ID' => $objectId, 'edit_date' => isset($data['date'])] + $this->postFields($data);

            return !is_wp_error(wp_update_post(wp_slash($fields), true));
        } finally {
            if ($isFiltered) {
                kses_init_filters();
            }
        }
    }

    /**
     * Translate the neutral field names of the port into post columns.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function postFields(array $data): array
    {
        $columns = [
            'title' => 'post_title',
            'content' => 'post_content',
            'excerpt' => 'post_excerpt',
            'author' => 'post_author',
            'type' => 'post_type',
            'status' => 'post_status',
            'slug' => 'post_name',
            'parent' => 'post_parent',
            'password' => 'post_password',
            'date' => 'post_date',
            'dateGmt' => 'post_date_gmt',
            'order' => 'menu_order',
            'commentStatus' => 'comment_status',
            'pingStatus' => 'ping_status',
        ];
        $fields = [];

        foreach ($columns as $key => $column) {
            if (array_key_exists($key, $data)) {
                $fields[$column] = $data[$key];
            }
        }

        return $fields;
    }

    public function getMetaKeys(string $objectType, int $objectId): array
    {
        $meta = get_metadata($objectType, $objectId);

        return array_map('strval', array_keys(is_array($meta) ? $meta : []));
    }

    public function getMetaValues(string $objectType, int $objectId, string $key): array
    {
        $values = get_metadata($objectType, $objectId, $key);

        return is_array($values) ? array_values($values) : [];
    }

    public function setMetaValues(string $objectType, int $objectId, string $key, array $values): void
    {
        if (count($values) === 1 && count($this->getMetaValues($objectType, $objectId, $key)) <= 1) {
            update_metadata($objectType, $objectId, wp_slash($key), wp_slash($values[0]));

            return;
        }

        delete_metadata($objectType, $objectId, wp_slash($key));

        foreach ($values as $value) {
            add_metadata($objectType, $objectId, wp_slash($key), wp_slash($value));
        }
    }

    public function getLanguage(string $objectType, int $objectId): ?string
    {
        $value = get_metadata($objectType, $objectId, self::LANG_META, true);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function setLanguage(string $objectType, int $objectId, string $languageCode): void
    {
        $changed = $this->getLanguage($objectType, $objectId) !== strtolower($languageCode);
        update_metadata($objectType, $objectId, self::LANG_META, strtolower($languageCode));

        if ($changed) {
            $this->slugs->repair($objectType, $objectId);
        }
    }

    public function clearLanguage(string $languageCode): void
    {
        global $wpdb;

        foreach (['post' => $wpdb->postmeta, 'term' => $wpdb->termmeta] as $type => $table) {
            // All of them, whatever their type or status is. WordPress has no function for that.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $ids = array_map('intval', $wpdb->get_col($wpdb->prepare(
                'SELECT %i FROM %i WHERE meta_key = %s AND meta_value = %s',
                "{$type}_id",
                $table,
                self::LANG_META,
                $languageCode
            )));
            delete_metadata($type, 0, self::LANG_META, $languageCode, true);
            $this->slugs->repairAll($type, $ids);
        }
    }

    public function getTaxonomies(string $objectType, int $objectId): array
    {
        $postType = $objectType === 'post' ? get_post_type($objectId) : false;

        return $postType === false ? [] : get_object_taxonomies($postType);
    }

    public function getTermIds(string $objectType, int $objectId, string $taxonomy): array
    {
        if ($objectType === 'term') {
            return [];
        }

        $terms = wp_get_object_terms($objectId, $taxonomy, ['fields' => 'ids']);

        return is_array($terms) ? array_map('intval', $terms) : [];
    }

    public function setTermIds(string $objectType, int $objectId, string $taxonomy, array $termIds): void
    {
        if ($objectType === 'term') {
            return;
        }

        wp_set_object_terms($objectId, array_map('intval', $termIds), $taxonomy);
    }

    public function isSticky(int $postId): bool
    {
        return is_sticky($postId);
    }

    public function setSticky(int $postId, bool $isSticky): void
    {
        $isSticky ? stick_post($postId) : unstick_post($postId);
    }
}
