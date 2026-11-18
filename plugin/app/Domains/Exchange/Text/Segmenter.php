<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Text;

use Versolect\Core\Support\Paths;
use Versolect\Domains\Exchange\Entities\Field;

/**
 * Splits text of posts into paragraphs, headings, list items and so on. Inline
 * formatting becomes codes, everything else stays outside of the translation.
 */
final class Segmenter
{
    public const INLINE = [
        'a', 'abbr', 'acronym', 'b', 'bdi', 'bdo', 'big', 'br', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'font',
        'i', 'img', 'ins', 'kbd', 'mark', 'q', 'rp', 'rt', 'ruby', 's', 'samp', 'small', 'span', 'strike', 'strong',
        'sub', 'sup', 'time', 'tt', 'u', 'var', 'wbr',
    ];
    private const VOID = ['br', 'img', 'wbr', 'hr', 'input', 'source', 'track', 'embed', 'col', 'area', 'param'];
    /** Elements without text for readers. */
    private const OPAQUE = ['script', 'style', 'svg', 'math', 'iframe', 'object', 'template', 'canvas'];
    /** Blocks without text for readers. */
    private const SKIPPED = ['core/code', 'core/math'];
    /** Texts in the attributes of blocks that WordPress renders on the server. */
    private const ATTRIBUTES = [
        'core/block' => ['content.*.content', 'content.*.text', 'content.*.alt', 'content.*.title'],
        'core/categories' => ['label'],
        'core/comments-pagination-next' => ['label'],
        'core/comments-pagination-previous' => ['label'],
        // Also stored in the HTML. The same text always gets the same translation.
        'core/cover' => ['alt'],
        'core/home-link' => ['label'],
        'core/navigation-link' => ['label', 'title', 'description'],
        'core/navigation-submenu' => ['label', 'title', 'description'],
        'core/post-excerpt' => ['moreText'],
        'core/post-navigation-link' => ['label'],
        'core/post-terms' => ['prefix', 'suffix'],
        'core/query-pagination-next' => ['label'],
        'core/query-pagination-previous' => ['label'],
        'core/read-more' => ['content'],
        'core/search' => ['label', 'placeholder', 'buttonText'],
        'core/social-link' => ['label'],
        'core/widget-group' => ['title'],
    ];

    /**
     * @param Field::* $kind
     */
    public function split(string $text, string $kind): Template
    {
        return match ($kind) {
            Field::TEXT => $this->text($text),
            Field::LINE => $this->line($text),
            Field::PLAIN => new Template(
                preg_match('/[\p{L}\p{N}]/u', $text) === 1 ? [new Slot([$text], mode: Slot::PLAIN)] : [$text]
            ),
        };
    }

    /**
     * Text with paragraphs, with or without blocks.
     */
    public function text(string $text): Template
    {
        if (!has_blocks($text)) {
            return new Template($this->segments($text));
        }

        // Put markers into the blocks, let WordPress serialize them, and split
        // the result at the markers.
        $slots = [];
        $mark = 'versolect' . strtolower(wp_generate_password(12, false));
        $keep = static function (Slot $slot) use (&$slots, $mark): string {
            $slots[] = $slot;

            return "{$mark}x" . (count($slots) - 1) . 'x';
        };
        $blocks = [];

        foreach (parse_blocks($text) as $block) {
            $serialized = serialize_blocks($this->mark([$block], $keep));
            $parts = preg_split("/{$mark}x(\d+)x/", $serialized, -1, PREG_SPLIT_DELIM_CAPTURE);
            $template = [];

            foreach (is_array($parts) ? $parts : [] as $i => $part) {
                if ($i % 2 === 1) {
                    $template[] = $slots[(int) $part];
                } elseif ($part !== '') {
                    $template[] = $part;
                }
            }

            $blocks[] = new Template($template);
        }

        return new Template(array_merge(...array_column($blocks, 'parts')), $blocks);
    }

    /**
     * Text that is translated as a whole, such as a title.
     */
    public function line(string $html): Template
    {
        return new Template($this->segment(array_map(
            static fn (array $token): array => $token['kind'] === 'break' ? ['kind' => 'text'] + $token : $token,
            $this->tokens($html)
        )));
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     * @param callable(Slot): string           $keep
     * @return array<int, array<string, mixed>>
     */
    private function mark(array $blocks, callable $keep): array
    {
        foreach ($blocks as $i => $block) {
            $name = (string) $block['blockName'];

            if (in_array($name, self::SKIPPED, true)) {
                continue;
            }

            $paths = (array) apply_filters(
                'versolect_translatable_block_attributes',
                self::ATTRIBUTES[$name] ?? [],
                $name,
                $block['attrs']
            );
            $blocks[$i]['attrs'] = Paths::map(
                $block['attrs'],
                array_values($paths),
                fn (string $text): string => $this->join(
                    array_map(
                        static fn (string|Slot $part): string|Slot => $part instanceof Slot
                            ? $part->withMode(Slot::JSON)
                            : $part,
                        $this->line($text)->parts
                    ),
                    $keep
                )
            );
            $blocks[$i]['innerContent'] = array_map(
                fn (?string $html): ?string => $html === null ? null : $this->join($this->segments($html), $keep),
                $block['innerContent']
            );
            $blocks[$i]['innerBlocks'] = $this->mark($block['innerBlocks'], $keep);
        }

        return $blocks;
    }

    /**
     * @param list<string|Slot>      $parts
     * @param callable(Slot): string $keep
     */
    private function join(array $parts, callable $keep): string
    {
        return implode('', array_map(
            static fn (string|Slot $part): string => is_string($part) ? $part : $keep($part),
            $parts
        ));
    }

    /**
     * @return list<string|Slot>
     */
    private function segments(string $html): array
    {
        $parts = [];
        $current = [];

        foreach ($this->tokens($html) as $token) {
            if ($token['kind'] === 'break' || ($token['kind'] !== 'text' && !$token['isInline'])) {
                $parts = [...$parts, ...$this->segment($current), ...$this->tag($token['html'])];
                $current = [];
            } else {
                $current[] = $token;
            }
        }

        return [...$parts, ...$this->segment($current)];
    }

    /**
     * Turn the tokens of one segment into a slot, with everything around the
     * text outside of it.
     *
     * @param list<array{kind: string, html: string, name: string, isInline: bool}> $tokens
     * @return list<string|Slot>
     */
    private function segment(array $tokens): array
    {
        $before = [];
        $after = [];
        $within = [];

        while ($tokens !== []) {
            $first = $tokens[0];
            $last = $tokens[count($tokens) - 1];

            if ($first['kind'] === 'text' && trim($first['html']) === '' || $first['kind'] === 'single') {
                $before = [...$before, ...$this->tag($first['html'])];
                array_shift($tokens);
            } elseif ($last['kind'] === 'text' && trim($last['html']) === '' || $last['kind'] === 'single') {
                $after = [...$this->tag($last['html']), ...$after];
                array_pop($tokens);
            } elseif ($first['kind'] === 'open' && self::closing($tokens, 0) === count($tokens) - 1) {
                // Formatting of the whole text does not concern the translator.
                $before = [...$before, ...$this->tag($first['html'])];
                $after = [...$this->tag($last['html']), ...$after];
                $within[] = $first['name'];
                $tokens = array_slice($tokens, 1, -1);
            } else {
                break;
            }
        }

        $text = implode('', array_column(array_filter(
            $tokens,
            static fn (array $token): bool => $token['kind'] === 'text'
        ), 'html'));

        if (preg_match('/[\p{L}\p{N}]/u', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== 1) {
            return [
                ...$before,
                ...array_merge(...array_map(fn (array $token): array => $this->tag($token['html']), $tokens)),
                ...$after,
            ];
        }

        // Spaces around the text are not part of it.
        $edge = count($tokens) - 1;

        if ($tokens[0]['kind'] === 'text' && preg_match('/^\s+/', $tokens[0]['html'], $match) === 1) {
            $before[] = $match[0];
            $tokens[0]['html'] = substr($tokens[0]['html'], strlen($match[0]));
        }

        if ($tokens[$edge]['kind'] === 'text' && preg_match('/\s+$/', $tokens[$edge]['html'], $match) === 1) {
            array_unshift($after, $match[0]);
            $tokens[$edge]['html'] = substr($tokens[$edge]['html'], 0, -strlen($match[0]));
        }

        return [...$before, $this->slot($tokens, $within), ...$after];
    }

    /**
     * @param list<array{kind: string, html: string, name: string, isInline: bool}> $tokens
     * @param list<string>                                                          $within
     */
    private function slot(array $tokens, array $within): Slot
    {
        $result = [];
        $codes = [];
        $labels = [];
        $closers = [];
        $next = 1;

        foreach ($tokens as $i => $token) {
            if ($token['kind'] === 'text') {
                $result[] = $token['html'];
                continue;
            }

            if (isset($closers[$i])) {
                $codes[$closers[$i]][1] = new Template($this->tag($token['html']));
                $result[] = [$closers[$i], 1];
                continue;
            }

            $end = $token['kind'] === 'open' ? self::closing($tokens, $i) : null;
            $codes[$next] = [new Template($this->tag($token['html']))];
            $labels[$next] = $token['name'];
            $result[] = [$next, 0];

            if ($end !== null) {
                $closers[$end] = $next;
            }

            $next++;
        }

        return new Slot($result, $codes, $labels, within: $within);
    }

    /**
     * Position of the tag that closes the one at $start.
     *
     * @param list<array{kind: string, html: string, name: string, isInline: bool}> $tokens
     */
    private static function closing(array $tokens, int $start): ?int
    {
        $open = [];

        for ($i = $start; $i < count($tokens); $i++) {
            if ($tokens[$i]['kind'] === 'open') {
                $open[] = $tokens[$i]['name'];
            } elseif ($tokens[$i]['kind'] === 'close') {
                if (array_pop($open) !== $tokens[$i]['name']) {
                    return null;
                }

                if ($open === []) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * A tag as it is, with its readable attributes as translatable places.
     *
     * @return list<string|Slot>
     */
    private function tag(string $html): array
    {
        if ($html === '') {
            return [];
        }

        if ($html[0] !== '<' || str_starts_with($html, '<!')) {
            return [$html];
        }

        $end = (int) strpos($html, '>') + 1;
        $parts = preg_split(
            '~(\s(?:alt|title|placeholder|aria-label|aria-description)\s*=\s*(?:"[^"]+"|\'[^\']+\'))~i',
            $html,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        $result = [];
        $length = 0;

        foreach (is_array($parts) ? $parts : [$html] as $i => $part) {
            $length += strlen($part);
            $quote = $i % 2 === 1 ? (int) strcspn($part, '"\'') + 1 : 0;
            $value = $quote === 0 ? '' : substr($part, $quote, -1);

            // Beyond the first tag are the contents of an opaque element.
            if ($length > $end || preg_match('/\p{L}/u', $value) !== 1) {
                $result[] = $part;
                continue;
            }

            array_push(
                $result,
                substr($part, 0, $quote),
                new Slot([$value], mode: Slot::ATTRIBUTE),
                substr($part, -1)
            );
        }

        return array_values(array_filter($result, static fn (string|Slot $part): bool => $part !== ''));
    }

    /**
     * Kinds: text, open, close, single and break (end of a paragraph).
     *
     * @return list<array{kind: string, html: string, name: string, isInline: bool}>
     */
    private function tokens(string $html): array
    {
        $tokens = [];
        $pieces = wp_html_split($html);
        $add = static function (string $kind, string $html, string $name = '', bool $isInline = true) use (&$tokens): void {
            $tokens[] = compact('kind', 'html', 'name', 'isInline');
        };

        for ($i = 0; $i < count($pieces); $i++) {
            $piece = $pieces[$i];

            if ($piece === '') {
                continue;
            }

            if ($i % 2 === 0) {
                $this->splitText($piece, $add);
                continue;
            }

            if (preg_match('~^<(/?)([a-z][a-z0-9-]*)~i', $piece, $match) !== 1) {
                $add('single', $piece, 'comment', false);
                continue;
            }

            $name = strtolower($match[2]);
            $isInline = in_array($name, self::INLINE, true);

            if ($match[1] === '/') {
                $add('close', $piece, $name, $isInline);
                continue;
            }

            $isVoid = in_array($name, self::VOID, true) || str_ends_with($piece, '/>');
            $isProtected = preg_match('~\stranslate\s*=\s*["\']?no|\sclass\s*=\s*["\'][^"\']*\bnotranslate\b~i', $piece) === 1;

            if (!$isVoid && ($isProtected || in_array($name, self::OPAQUE, true))) {
                // Take everything up to the end of the element as one piece.
                for ($depth = 1; $depth > 0 && isset($pieces[$i + 1]); $i++) {
                    $piece .= $pieces[$i + 1];

                    if (preg_match("~^<(/?){$name}[\s/>]~i", $pieces[$i + 1], $inner) === 1) {
                        $depth += $inner[1] === '/' ? -1 : 1;
                    }
                }

                $add('single', $piece, $name, $isInline || $name === 'svg');
                continue;
            }

            $add($isVoid ? 'single' : 'open', $piece, $name, $isInline);
        }

        return $tokens;
    }

    /**
     * Split text at blank lines, which separate paragraphs in classic content,
     * and at shortcodes.
     *
     * @param callable(string, string, string=, bool=): void $add
     */
    private function splitText(string $text, callable $add): void
    {
        $names = implode('|', array_map(
            static fn (int|string $name): string => preg_quote((string) $name, '~'),
            array_keys((array) ($GLOBALS['shortcode_tags'] ?? []))
        ));
        $pattern = '~(\R[^\S\r\n]*\R\s*' . ($names === '' ? '' : "|\[/?(?:{$names})(?:\s[^\[\]]*)?/?\]") . ')~';
        $parts = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach (is_array($parts) ? $parts : [$text] as $i => $part) {
            if ($part === '') {
                continue;
            }

            if ($i % 2 === 0) {
                $add('text', $part);
            } elseif ($part[0] === '[') {
                $add('single', $part, (string) preg_replace('~^\[/?([^\s\]/]+).*$~s', '[$1]', $part));
            } else {
                $add('break', $part);
            }
        }
    }
}
