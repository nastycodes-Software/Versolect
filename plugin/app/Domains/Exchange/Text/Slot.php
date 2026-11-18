<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Text;

/**
 * A place for a translation inside of a {@see Template}.
 *
 * The text is an XML fragment in the notation of XLIFF 1.2: `<g id="1">…</g>`
 * stands for a pair of tags and `<x id="2"/>` for a single one. Translators can
 * move them, but not change or add HTML.
 */
final class Slot
{
    public const HTML = 'html';
    public const PLAIN = 'plain';
    public const ATTRIBUTE = 'attribute';
    /** HTML inside of the JSON attributes of a block. */
    public const JSON = 'json';

    public readonly string $source;

    /**
     * @param list<string|array{int, int}>                       $tokens Raw HTML text, or a code as
     *                                                                   [id, 0 = open or single, 1 = close].
     * @param array<int, array{0: Template, 1?: Template}> $codes The tags behind the ids. Their
     *                                                                   attributes can contain texts too.
     * @param array<int, string>                                 $labels Names of the tags, for translators.
     * @param list<string>                                       $within Names of the tags around the whole text.
     */
    public function __construct(
        private array $tokens,
        private array $codes = [],
        public readonly array $labels = [],
        private string $mode = self::HTML,
        public readonly array $within = []
    ) {
        $source = '';

        foreach ($tokens as $token) {
            $source .= is_string($token)
                ? ($mode === self::PLAIN ? Fragment::escape($token) : Fragment::fromHtml($token))
                : match (true) {
                    $token[1] === 1 => '</g>',
                    isset($codes[$token[0]][1]) => "<g id=\"{$token[0]}\">",
                    default => "<x id=\"{$token[0]}\"/>",
                };
        }

        $this->source = $source;
    }

    public function isAttribute(): bool
    {
        return $this->mode === self::ATTRIBUTE;
    }

    public function withMode(string $mode): self
    {
        return new self($this->tokens, $this->codes, $this->labels, $mode, $this->within);
    }

    /**
     * Templates of the tags in this text.
     *
     * @return list<Template>
     */
    public function inner(): array
    {
        return array_merge(...array_map('array_values', array_values($this->codes)));
    }

    /**
     * Which of the own tags stand for those of a translated slot. Links may
     * have another address there.
     *
     * @return array<int, int>|null Own id => id in the other slot, or null if a tag is missing.
     */
    public function match(self $other): ?array
    {
        $map = $this->matches($other);

        return count($map) === count($this->codes) ? $map : null;
    }

    /**
     * The text of a translated slot with the own ids. Somebody may have left
     * out a link or added formatting; it is a translation nevertheless.
     */
    public function textOf(self $other): string
    {
        $ids = array_flip($this->matches($other));
        $extra = array_keys(array_diff_key($other->codes, $ids));

        return (string) Fragment::renumber($extra === [] ? $other->source : Fragment::without($other->source, $extra), $ids);
    }

    /**
     * @return array<int, int>
     */
    private function matches(self $other): array
    {
        $free = $other->codes;
        $map = [];

        foreach ([true, false] as $isExact) {
            foreach (array_diff_key($this->codes, $map) as $id => $code) {
                foreach ($free as $otherId => $otherCode) {
                    if (
                        count($code) === count($otherCode) && ($isExact
                            ? $code[0]->render() === $otherCode[0]->render()
                            : $this->labels[$id] === $other->labels[$otherId])
                    ) {
                        $map[$id] = $otherId;
                        unset($free[$otherId]);
                        break;
                    }
                }
            }
        }

        return $map;
    }

    /**
     * The tag behind an id as HTML.
     */
    public function code(int $id): string
    {
        return $this->codes[$id][0]->render();
    }

    public function isPair(int $id): bool
    {
        return isset($this->codes[$id][1]);
    }

    public function render(Translations $translations): string
    {
        $translation = $translations->get($this);
        $html = $translation === null
            ? implode('', array_map(
                fn (string|array $token): string => is_string($token)
                    ? $token
                    : $this->codes[$token[0]][$token[1]]->render($translations),
                $this->tokens
            ))
            : $translation[1]->fill($translation[0], $translations);

        return match ($this->mode) {
            // Text that is not HTML. Without a translation it stays as it is.
            self::PLAIN => $translation === null ? $html : Fragment::plain($translation[0]),
            self::ATTRIBUTE => $translation === null ? $html : htmlspecialchars(
                Fragment::plain($translation[0]),
                ENT_QUOTES,
                'UTF-8'
            ),
            // Without the quotes around it.
            self::JSON => substr(serialize_block_attributes([$html]), 2, -2),
            default => $html,
        };
    }

    private function fill(string $fragment, Translations $translations): string
    {
        $html = '';
        $open = [];

        foreach (Fragment::tokens($fragment) as $token) {
            if (is_string($token)) {
                $html .= htmlspecialchars($token, ENT_NOQUOTES, 'UTF-8');
                continue;
            }

            [$kind, $id] = $token;

            if ($kind === 'close') {
                $id = array_pop($open);
                $html .= $id === null ? '' : $this->tag($id, 1, $translations);
            } elseif ($kind === 'open') {
                $open[] = $id;
                $html .= $this->tag($id, 0, $translations);
            } else {
                $html .= $this->tag($id, 0, $translations) . $this->tag($id, 1, $translations);
            }
        }

        while ($open !== []) {
            $html .= $this->tag(array_pop($open), 1, $translations);
        }

        return $html;
    }

    /**
     * Codes that do not exist in the original are ignored.
     */
    private function tag(int $id, int $side, Translations $translations): string
    {
        return isset($this->codes[$id][$side]) ? $this->codes[$id][$side]->render($translations) : '';
    }
}
