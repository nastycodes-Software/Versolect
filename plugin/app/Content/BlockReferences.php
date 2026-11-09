<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;

/**
 * Points blocks to translations: patterns, menus and their links, and the
 * categories of a post list.
 */
final class BlockReferences
{
    public function __construct(private TranslationRepositoryInterface $repository)
    {
    }

    /**
     * @param array<int, array<string, mixed>> $blocks Result of parse_blocks().
     * @return array<int, array<string, mixed>>
     */
    public function translate(array $blocks, string $language): array
    {
        // Collect first: one query for all blocks instead of one for each.
        $ids = ['post' => [], 'term' => []];
        $this->walk($blocks, static function (string $type, int $id) use (&$ids): int {
            $ids[$type][] = $id;

            return $id;
        });
        $translations = $this->find($ids, $language);

        return $translations['post'] === [] && $translations['term'] === []
            ? $blocks
            : $this->walk(
                $blocks,
                static fn (string $type, int $id): int => $translations[$type][$id] ?? $id
            );
    }

    /**
     * Published translations only: visitors must not end up at a draft.
     *
     * @param array{post: array<int>, term: array<int>} $ids
     * @return array{post: array<int, int>, term: array<int, int>}
     */
    public function find(array $ids, string $language): array
    {
        $posts = array_filter(
            $this->repository->translationsOf('post', $ids['post'], $language),
            static fn (int $target, int $source): bool => $target !== $source,
            ARRAY_FILTER_USE_BOTH
        );
        _prime_post_caches(array_values($posts), false, true);

        return [
            'post' => array_filter($posts, static fn (int $id): bool => get_post_status($id) === 'publish'),
            'term' => $this->repository->translationsOf('term', $ids['term'], $language),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     * @param callable(string, int): int       $map
     * @return array<int, array<string, mixed>>
     */
    private function walk(array $blocks, callable $map): array
    {
        foreach ($blocks as $i => $block) {
            if (!empty($block['attrs'])) {
                $blocks[$i]['attrs'] = $this->attributes((string) $block['blockName'], $block['attrs'], $map);
            }

            if (!empty($block['innerBlocks'])) {
                $blocks[$i]['innerBlocks'] = $this->walk($block['innerBlocks'], $map);
            }
        }

        return $blocks;
    }

    /**
     * @param array<string, mixed>       $attrs
     * @param callable(string, int): int $map
     * @return array<string, mixed>
     */
    private function attributes(string $name, array $attrs, callable $map): array
    {
        switch ($name) {
            case 'core/block':
            case 'core/navigation':
                return $this->replace($attrs, 'ref', 'post', $map);

            case 'core/page-list':
                return $this->replace($attrs, 'parentPageID', 'post', $map);

            case 'core/navigation-link':
            case 'core/navigation-submenu':
                return $this->link($attrs, $map);

            case 'core/latest-posts':
                foreach (is_array($attrs['categories'] ?? null) ? $attrs['categories'] : [] as $i => $category) {
                    if (is_array($category)) {
                        $attrs['categories'][$i] = $this->replace($category, 'id', 'term', $map);
                    }
                }

                return $attrs;

            case 'core/query':
                if (is_array($attrs['query'] ?? null)) {
                    foreach (['taxQuery', 'categoryIds', 'tagIds'] as $key) {
                        $attrs['query'] = $this->replace($attrs['query'], $key, 'term', $map);
                    }
                    $attrs['query'] = $this->replace($attrs['query'], 'parents', 'post', $map);
                }

                return $attrs;

            case 'core/terms-query':
                if (is_array($attrs['termQuery'] ?? null)) {
                    foreach (['include', 'parent'] as $key) {
                        $attrs['termQuery'] = $this->replace($attrs['termQuery'], $key, 'term', $map);
                    }
                }

                return $attrs;
        }

        return $attrs;
    }

    /**
     * Replace an id, or all ids in a nested list.
     *
     * @param array<string, mixed>       $attrs
     * @param callable(string, int): int $map
     * @return array<string, mixed>
     */
    private function replace(array $attrs, string $key, string $type, callable $map): array
    {
        $value = $attrs[$key] ?? null;

        if (is_array($value)) {
            array_walk_recursive($value, static function (mixed &$id) use ($type, $map): void {
                $id = is_int($id) && $id > 0 ? $map($type, $id) : $id;
            });
            $attrs[$key] = $value;
        } elseif (is_int($value) && $value > 0) {
            $attrs[$key] = $map($type, $value);
        }

        return $attrs;
    }

    /**
     * @param array<string, mixed>       $attrs
     * @param callable(string, int): int $map
     * @return array<string, mixed>
     */
    private function link(array $attrs, callable $map): array
    {
        $id = (int) ($attrs['id'] ?? 0);
        $type = ($attrs['kind'] ?? '') === 'taxonomy' ? 'term' : 'post';
        $target = $id > 0 && ($attrs['kind'] ?? '') !== 'custom' ? $map($type, $id) : $id;

        if ($target === $id) {
            return $attrs;
        }

        return ['id' => $target] + self::describe($type, $target) + $attrs;
    }

    /**
     * Address and name of an object, for links to it.
     *
     * @return array{url: string, label: string}
     */
    public static function describe(string $type, int $id): array
    {
        if ($type === 'term') {
            $term = get_term($id);
            $url = $term instanceof \WP_Term ? get_term_link($term) : '';

            return [
                'url' => is_string($url) ? $url : '',
                'label' => $term instanceof \WP_Term ? esc_html($term->name) : '',
            ];
        }

        return ['url' => (string) get_permalink($id), 'label' => get_the_title($id)];
    }
}
