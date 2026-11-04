<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Services;

use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Custom fields that contain text. They are part of translation files, and
 * synchronization leaves them alone.
 */
final class TranslatableMeta
{
    public function __construct(private WordPressContextInterface $wp)
    {
    }

    /**
     * @param int $objectId 0 for the keys that all objects of this type have in common.
     * @return array<string, list<string>> Meta key => paths inside of its value; "" is the value itself.
     */
    public function paths(string $objectType, int $objectId = 0): array
    {
        $paths = [];

        foreach ((array) $this->wp->applyFilters('versolect_translatable_meta', [], $objectType, $objectId) as $path) {
            if (is_string($path) && $path !== '') {
                [$key, $rest] = explode('.', $path, 2) + ['', ''];
                $paths[$key][] = $rest;
            }
        }

        return $paths;
    }
}
