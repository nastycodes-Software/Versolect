<?php

declare(strict_types=1);

namespace Versolect\Domains\Routing;

/**
 * Translated first parts of a path: /product/lamp/ is /produkt/lamp/ in German.
 * WordPress only ever sees its own version, so no rewrite rules are needed.
 */
final class UrlBases
{
    /** @var array<string, array<string, array{to: string, end: string}>> By language and WordPress base. */
    private array $translated = [];
    /** @var array<string, array<string, array{to: string, end: string}>> By language and translated base. */
    private array $original = [];

    /**
     * @param bool                  $isArchive    Whether the base alone is a page of its own.
     * @param bool                  $isPage       Whether it is nothing else, so what is below it is not affected.
     * @param array<string, string> $translations Language code => base.
     */
    public function add(string $base, bool $isArchive, array $translations, bool $isPage = false): void
    {
        $base = self::encode($base);
        $end = implode('|', array_filter([
            $isPage ? '/(?:page|feed)/' : '/[^/?#]',
            $isArchive || $isPage ? '/?(?:[?#]|$)' : '',
        ]));

        foreach ($translations as $language => $translation) {
            $translation = self::encode($translation);
            $this->translated[$language][$base] = ['to' => $translation, 'end' => $end];
            $this->original[$language][$translation] = ['to' => $base, 'end' => $end];
        }
    }

    /**
     * @param string $path Path below the home page and the language, from its first slash.
     */
    public function translate(string $path, string $language): string
    {
        return $this->replace($path, $this->translated[$language] ?? []);
    }

    public function restore(string $path, string $language): string
    {
        return $this->replace($path, $this->original[$language] ?? []);
    }

    /**
     * @param array<string, array{to: string, end: string}> $bases
     */
    private function replace(string $path, array $bases): string
    {
        $length = 0;
        $result = $path;

        // The longest base wins: "shop/offers" before "shop".
        foreach ($bases as $base => ['to' => $to, 'end' => $end]) {
            if (
                strlen((string) $base) > $length
                && preg_match('~^/' . preg_quote((string) $base, '~') . "(?={$end})~i", $path, $match) === 1
            ) {
                $length = strlen((string) $base);
                $result = '/' . $to . substr($path, strlen($match[0]));
            }
        }

        return $result;
    }

    private static function encode(string $base): string
    {
        return implode('/', array_map('rawurlencode', explode('/', rawurldecode($base))));
    }
}
