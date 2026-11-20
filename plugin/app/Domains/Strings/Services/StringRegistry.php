<?php

declare(strict_types=1);

namespace Versolect\Domains\Strings\Services;

use Versolect\Domains\Strings\Entities\TranslatableString;

/**
 * The strings plugins and themes offer for translation. They are announced in
 * every request and kept in memory only, so nothing is written on page views
 * and strings of removed plugins disappear by themselves.
 */
final class StringRegistry
{
    /** @var array<string, TranslatableString> */
    private array $strings = [];
    /** @var array<string, TranslatableString>|null */
    private ?array $collected = null;

    public function add(TranslatableString $string): void
    {
        if (trim($string->value) === '' || self::isPlaceholder($string->value)) {
            return;
        }

        if ($this->collected === null) {
            $this->strings[$string->key] = $string;
        } else {
            $this->collected[$string->key] = $string;
        }
    }

    /**
     * "%%title%% %%sep%% %%sitename%%" has nothing to translate.
     */
    private static function isPlaceholder(string $value): bool
    {
        $rest = (string) preg_replace('/%%?[a-z][\w-]*(\([^)]*\))?%%?/i', '', $value, -1, $count);

        return $count > 0 && preg_match('/\p{L}/u', $rest) !== 1 && preg_match('/%[a-z][\w-]*%/i', $value) === 1;
    }

    public function find(string $key): ?TranslatableString
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * @return array<string, TranslatableString> By key.
     */
    public function all(): array
    {
        $this->collected = [];

        try {
            // Collecting can be expensive, so it waits until somebody asks.
            do_action('versolect_register_strings');

            return $this->collected + $this->strings;
        } finally {
            $this->collected = null;
        }
    }
}
