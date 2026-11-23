<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Entities;

/**
 * Something with texts to translate into one language: a post, a term, a file
 * of the media library, or all strings.
 */
final class Item
{
    /**
     * @param string      $key       Finds the item again, and only on the site it is from.
     * @param int|null    $targetId  The translation; null if it has to be created first.
     * @param list<Field> $fields
     */
    public function __construct(
        public readonly string $type,
        public readonly int $id,
        public readonly string $key,
        public readonly string $title,
        public readonly string $sourceLang,
        public readonly string $targetLang,
        public readonly ?int $targetId,
        public readonly array $fields,
        public readonly bool $isMirror = false
    ) {
    }
}
