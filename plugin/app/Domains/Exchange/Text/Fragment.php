<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Text;

/**
 * Notation for translatable text, see {@see Slot}.
 */
final class Fragment
{
    public static function fromHtml(string $html): string
    {
        return self::escape(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function escape(string $text): string
    {
        // Characters XML does not allow.
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);

        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }

    /**
     * @return list<string|array{'open'|'close'|'single', int}> Plain text and codes.
     */
    public static function tokens(string $fragment): array
    {
        $tokens = [];
        $parts = preg_split('~(<g id="\d+">|</g>|<x id="\d+"/>)~', $fragment, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach (is_array($parts) ? $parts : [] as $i => $part) {
            if ($i % 2 === 0) {
                if ($part !== '') {
                    $tokens[] = str_replace(['&lt;', '&gt;', '&amp;'], ['<', '>', '&'], $part);
                }
                continue;
            }

            $id = (int) preg_replace('/\D/', '', $part);
            $tokens[] = match ($part[1]) {
                '/' => ['close', 0],
                'g' => ['open', $id],
                default => ['single', $id],
            };
        }

        return $tokens;
    }

    /**
     * @param array<int, int> $ids Old id => new id.
     * @return string|null Null if the fragment uses another id.
     */
    public static function renumber(string $fragment, array $ids): ?string
    {
        $isKnown = true;
        $result = preg_replace_callback(
            '~(?<=<[gx] id=")\d+(?="/?>)~',
            static function (array $match) use ($ids, &$isKnown): string {
                $isKnown = $isKnown && isset($ids[(int) $match[0]]);

                return (string) ($ids[(int) $match[0]] ?? '');
            },
            $fragment
        );

        return $isKnown ? $result : null;
    }

    /**
     * Remove codes, but not the text in them.
     *
     * @param array<int> $ids
     */
    public static function without(string $fragment, array $ids): string
    {
        $result = '';
        $open = [];

        foreach (self::tokens($fragment) as $token) {
            if (is_string($token)) {
                $result .= self::escape($token);
                continue;
            }

            [$kind, $id] = $token;

            if ($kind === 'close') {
                $id = array_pop($open);
            } elseif ($kind === 'open') {
                $open[] = $id;
            }

            if ($id !== null && !in_array($id, $ids, true)) {
                $result .= match ($kind) {
                    'open' => "<g id=\"{$id}\">",
                    'close' => '</g>',
                    'single' => "<x id=\"{$id}\"/>",
                };
            }
        }

        return $result;
    }

    /**
     * Whether all tags are known, closed and used at most once.
     *
     * @param list<int> $ids
     */
    public static function isValid(string $fragment, array $ids): bool
    {
        $depth = 0;
        $used = [];

        foreach (self::tokens($fragment) as $token) {
            if (is_string($token)) {
                continue;
            }

            [$kind, $id] = $token;
            $depth += ['open' => 1, 'close' => -1, 'single' => 0][$kind];

            if ($depth < 0 || ($kind !== 'close' && (!in_array($id, $ids, true) || isset($used[$id])))) {
                return false;
            }

            if ($kind !== 'close') {
                $used[$id] = true;
            }
        }

        return $depth === 0;
    }

    /**
     * Number of words in it.
     */
    public static function words(string $fragment): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}]+(?:[\'’.,-][\p{L}\p{N}]+)*/u', self::plain($fragment));
    }

    /**
     * The text without codes, to compare or show it.
     */
    public static function plain(string $fragment): string
    {
        return implode('', array_filter(self::tokens($fragment), 'is_string'));
    }
}
