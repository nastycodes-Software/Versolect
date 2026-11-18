<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Entities;

/**
 * One text of an {@see Item} with its current translation.
 */
final class Field
{
    /** HTML with paragraphs. */
    public const TEXT = 'text';
    /** HTML that is translated as a whole. */
    public const LINE = 'line';
    /** Not HTML. */
    public const PLAIN = 'plain';

    /**
     * @param string|null  $translation Null if there is none.
     * @param self::*      $kind
     * @param bool         $isOutdated  The original has changed since it was translated.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $text,
        public readonly ?string $translation,
        public readonly string $kind = self::PLAIN,
        public readonly string $note = '',
        public readonly bool $isOutdated = false
    ) {
    }

    /**
     * For texts of which nobody says whether they are HTML.
     *
     * @return self::*
     */
    public static function kindOf(string $text): string
    {
        return match (true) {
            preg_match('~<[a-z!/]|&(#\d+|[a-z]+\d*);~i', $text) !== 1 => self::PLAIN,
            preg_match('~\n|<!-- wp:|<(p|div|h[1-6]|ul|ol|table|figure|section|blockquote)[\s>]~i', $text) === 1 => self::TEXT,
            default => self::LINE,
        };
    }

    /**
     * Identifies a text by its content. If the original changes, translations
     * of the old one no longer fit.
     */
    public function unitId(string $source): string
    {
        $name = preg_match('/^[a-z0-9._-]{1,64}$/iD', $this->name) === 1 ? $this->name : md5($this->name);

        return $name . '-' . substr(md5($source), 0, 12);
    }
}
