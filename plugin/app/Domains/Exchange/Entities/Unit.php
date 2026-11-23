<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Entities;

/**
 * One text to translate in a file. The texts are fragments, see
 * {@see \Versolect\Domains\Exchange\Text\Slot}.
 */
final class Unit
{
    /** Not translated, or nobody said that it is. */
    public const INITIAL = 'initial';
    /** Translated, but the original has changed since then. */
    public const REVIEW = 'review';
    public const TRANSLATED = 'translated';

    /**
     * @param self::*                                               $state
     * @param array<int, array{name: string, html: string}> $codes What the ids stand for.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $source,
        public readonly ?string $target = null,
        public readonly string $state = self::INITIAL,
        public readonly array $codes = [],
        public readonly string $note = ''
    ) {
    }

    /**
     * Whether it contains a translation. Some programs fill in the original.
     */
    public function isTranslated(): bool
    {
        return $this->target !== null
            && trim($this->target) !== ''
            && ($this->state === self::TRANSLATED || $this->target !== $this->source);
    }
}
