<?php

declare(strict_types=1);

namespace Versolect\Content\Exchange;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Settings\Services\SettingsManager;

/**
 * Finds content to export.
 */
final class Selection
{
    public function __construct(private SettingsManager $settings)
    {
    }

    /**
     * @param list<string> $postTypes
     * @param list<string> $taxonomies
     * @return list<array{type: string, id: int}>
     */
    public function find(array $postTypes, array $taxonomies, bool $withMedia = false, bool $withStrings = false): array
    {
        $settings = $this->settings->get();
        $unknown = [
            ...array_diff($postTypes, $settings->enabledPostTypes),
            ...array_diff($taxonomies, $settings->enabledTaxonomies),
        ];

        if ($unknown !== []) {
            DomainException::raise(
                /* translators: %s: post type or taxonomy */
                __('"%s" is not translatable.', 'versolect'),
                implode('", "', $unknown)
            );
        }

        return [
            ...self::items('post', $postTypes === [] ? [] : self::posts($postTypes, [
                'publish', 'future', 'draft', 'pending', 'private',
            ])),
            ...self::items('term', $taxonomies === [] ? [] : (array) get_terms([
                'taxonomy' => $taxonomies,
                'hide_empty' => false,
                'fields' => 'ids',
                'orderby' => 'term_id',
            ])),
            ...self::items('media', $withMedia ? self::posts(['attachment'], ['inherit', 'private']) : []),
            ...self::items('strings', $withStrings ? [0] : []),
        ];
    }

    /**
     * @param list<string> $types
     * @param list<string> $statuses
     * @return array<mixed>
     */
    private static function posts(array $types, array $statuses): array
    {
        return get_posts([
            'post_type' => $types,
            'post_status' => $statuses,
            'fields' => 'ids',
            'posts_per_page' => -1,
            'orderby' => 'ID',
            'order' => 'ASC',
        ]);
    }

    /**
     * @param array<mixed> $ids
     * @return list<array{type: string, id: int}>
     */
    private static function items(string $type, array $ids): array
    {
        return array_values(array_map(static fn (mixed $id): array => ['type' => $type, 'id' => (int) $id], $ids));
    }
}
