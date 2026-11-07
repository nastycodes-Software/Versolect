<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\WordPress;

/**
 * The first part of the URLs WordPress builds for post types, taxonomies,
 * authors and searches.
 */
final class TypeBases
{
    /**
     * @param string $key "post:<post type>", "archive:<post type>", "term:<taxonomy>", "author" or "search".
     * @return array{base: string, isArchive: bool, isPage: bool}|null Null when the URLs have no such part.
     */
    public function find(string $key): ?array
    {
        global $wp_rewrite;

        if ($key === 'author' || $key === 'search') {
            $base = $key === 'author'
                ? $wp_rewrite->front . $wp_rewrite->author_base
                : $wp_rewrite->root . $wp_rewrite->search_base;

            return ['base' => trim($base, '/'), 'isArchive' => false, 'isPage' => false];
        }

        [$objectType, $name] = explode(':', $key, 2) + [1 => ''];
        $type = $objectType === 'term' ? get_taxonomy($name) : get_post_type_object($name);

        if (!is_object($type) || !$type->publicly_queryable || !is_array($type->rewrite)) {
            return null;
        }

        $isPage = $objectType === 'archive';
        $slug = $type->rewrite['slug'];

        if ($isPage) {
            // With "true" the archive has the slug of the type, and is translated with it.
            if (!$type instanceof \WP_Post_Type || !is_string($type->has_archive) || $type->has_archive === $slug) {
                return null;
            }

            $slug = $type->has_archive;
        }

        $front = ($type->rewrite['with_front'] ?? true) ? $wp_rewrite->front : $wp_rewrite->root;
        // Some plugins put placeholders into the slug: "shop/%product_cat%".
        $base = trim((string) strstr($front . $slug . '%', '%', true), '/');

        return $base === '' ? null : [
            'base' => $base,
            'isArchive' => $type instanceof \WP_Post_Type && in_array($type->has_archive, [true, $slug], true),
            'isPage' => $isPage,
        ];
    }
}
