<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Text;

/**
 * Finds out which texts of a translation belong to which ones of its original
 * if somebody has added, removed or changed paragraphs in one of them.
 *
 * The order stays the same. Within it, texts belong together that are alike:
 * the kind of element, the length, links, formatting and numbers.
 *
 * @phpstan-type Traits array{kind: string, text: string, length: float, tags: list<string>, links: list<string>, numbers: list<string>}
 */
final class Aligner
{
    /** Two texts that are less alike do not belong together. */
    private const MIN_SCORE = 0.5;
    /** Share of the texts of the shorter side. With less, it is another text. */
    private const MIN_SHARE = 2 / 3;
    /** More comparisons would take too long. */
    private const MAX_COMPARISONS = 250000;

    /**
     * @param list<array{Slot, string}> $own   With the name of the element around it.
     * @param list<array{Slot, string}> $other
     * @return list<array{Slot|null, Slot|null}>|null Null if they have too little in common.
     */
    public function align(array $own, array $other): ?array
    {
        [$n, $m] = [count($own), count($other)];

        if ($n === 0 || $m === 0 || $n * $m > self::MAX_COMPARISONS) {
            return null;
        }

        $a = array_map(self::traits(...), $own);
        $b = array_map(self::traits(...), $other);
        $best = array_fill(0, $n + 1, array_fill(0, $m + 1, 0.0));
        $isPair = [];

        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $score = self::score($a[$i], $b[$j]);
                $skip = max($best[$i + 1][$j], $best[$i][$j + 1]);
                $isPair[$i][$j] = $score >= self::MIN_SCORE && $best[$i + 1][$j + 1] + $score >= $skip;
                $best[$i][$j] = $isPair[$i][$j] ? $best[$i + 1][$j + 1] + $score : $skip;
            }
        }

        $pairs = [];
        $count = 0;
        [$i, $j] = [0, 0];

        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $isPair[$i][$j]) {
                $pairs[] = [$own[$i++][0], $other[$j++][0]];
                $count++;
            } elseif ($j === $m || ($i < $n && $best[$i + 1][$j] >= $best[$i][$j + 1])) {
                $pairs[] = [$own[$i++][0], null];
            } else {
                $pairs[] = [null, $other[$j++][0]];
            }
        }

        return $count >= min($n, $m) * self::MIN_SHARE ? $pairs : null;
    }

    /**
     * @param array{Slot, string} $entry
     * @return Traits
     */
    private static function traits(array $entry): array
    {
        [$slot, $kind] = $entry;
        $text = Fragment::plain($slot->source);
        $tags = array_values($slot->labels);
        $links = [];
        sort($tags);

        foreach (array_keys($slot->labels) as $id) {
            if (preg_match('~\shref\s*=\s*["\']([^"\']+)~i', $slot->code($id), $match) === 1) {
                $links[] = $match[1];
            }
        }

        // 2.000 and 2,000 are the same number.
        preg_match_all('/\d+/', (string) preg_replace('/(?<=\d)[.,\s](?=\d{3})/u', '', $text), $numbers);
        // One character of these scripts says as much as several letters.
        $dense = (int) preg_match_all('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $text);

        return [
            'kind' => $kind,
            'text' => $text,
            'length' => 10 + mb_strlen($text) + 1.5 * $dense,
            'tags' => $tags,
            'links' => $links,
            'numbers' => array_values(array_unique($numbers[0])),
        ];
    }

    /**
     * @param Traits $a
     * @param Traits $b
     */
    private static function score(array $a, array $b): float
    {
        if (($a['kind'] === Slot::ATTRIBUTE) !== ($b['kind'] === Slot::ATTRIBUTE)) {
            return 0.0;
        }

        $score = 2 * min($a['length'], $b['length']) / max($a['length'], $b['length']) - 1;
        $score += match (true) {
            $a['kind'] === $b['kind'] => 1,
            self::isHeading($a['kind']) && self::isHeading($b['kind']) => 0.5,
            default => -0.6,
        };
        $score += $a['text'] === $b['text'] ? 2 : 0;
        $score += match (true) {
            $a['tags'] !== $b['tags'] => -0.5,
            $a['tags'] !== [] => 0.5,
            default => 0,
        };

        foreach (['links', 'numbers'] as $trait) {
            if ($a[$trait] !== [] && $b[$trait] !== []) {
                $score += array_intersect($a[$trait], $b[$trait]) !== [] ? 1 : ($trait === 'numbers' ? -1 : 0);
            }
        }

        return $score;
    }

    private static function isHeading(string $kind): bool
    {
        return preg_match('/^h[1-6]$/D', $kind) === 1;
    }
}
