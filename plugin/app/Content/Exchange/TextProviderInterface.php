<?php

declare(strict_types=1);

namespace Versolect\Content\Exchange;

/**
 * Texts of posts or terms that are neither in WordPress' own fields nor in a
 * custom field of their own, such as the elements of a page builder.
 */
interface TextProviderInterface
{
    /**
     * @return array<string, array{text: string, note: string}> By a name that stays the same when the text changes.
     */
    public function read(string $objectType, int $id): array;

    /**
     * @param array<string, string> $texts Translations by name; the others stay as they are.
     */
    public function write(string $objectType, int $sourceId, int $id, array $texts): void;

    /**
     * Fields of WordPress that only repeat these texts and need no translation.
     *
     * @return list<'title'|'content'|'excerpt'|'description'>
     */
    public function replaces(string $objectType, int $id): array;
}
