<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Entities;

/**
 * Texts for a translator, from one language into another.
 */
final class Document
{
    /**
     * @param string                                                               $sourceLang BCP 47, e.g. "en-US".
     * @param string                                                               $targetLang
     * @param list<array{key: string, title: string, units: list<Unit>}> $items
     */
    public function __construct(
        public readonly string $sourceLang,
        public readonly string $targetLang,
        public readonly array $items
    ) {
    }
}
