<?php

declare(strict_types=1);

namespace Versolect\Domains\Strings\Entities;

/**
 * A text outside of posts and terms: the site title, a widget or an option of
 * a theme. Context and name identify it, so it keeps its translations when the
 * original changes.
 */
final class TranslatableString
{
    public readonly string $key;

    /**
     * @param (\Closure(string): string)|null $sanitize Prepares a translation for storage.
     * @param bool                             $isListed Whether it is shown among the texts to translate.
     */
    public function __construct(
        public readonly string $context,
        public readonly string $name,
        public readonly string $value,
        public readonly bool $isMultiline = false,
        public readonly ?\Closure $sanitize = null,
        public readonly bool $isListed = true
    ) {
        $this->key = self::key($context, $name);
    }

    public static function key(string $context, string $name): string
    {
        return md5($context . "\0" . $name);
    }
}
