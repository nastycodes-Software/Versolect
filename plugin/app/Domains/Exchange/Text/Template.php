<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Text;

/**
 * A text split into what is translated and what stays as it is.
 */
final class Template
{
    /**
     * @param list<string|Slot> $parts
     * @param list<Template>    $blocks The same in pieces, one for each block that is in no other.
     */
    public function __construct(public readonly array $parts, public readonly array $blocks = [])
    {
    }

    /**
     * All translatable places in reading order, those in tags included.
     *
     * @return list<Slot>
     */
    public function slots(): array
    {
        $slots = [];

        foreach ($this->parts as $part) {
            if ($part instanceof Slot) {
                $slots[] = $part;

                foreach ($part->inner() as $template) {
                    $slots = [...$slots, ...$template->slots()];
                }
            }
        }

        return $slots;
    }

    /**
     * The text with translations. Everything else stays exactly as it is.
     */
    public function render(Translations $translations = new Translations()): string
    {
        return implode('', array_map(
            static fn (string|Slot $part): string => is_string($part) ? $part : $part->render($translations),
            $this->parts
        ));
    }

    /**
     * The slots of a translation next to the own ones. Null stands for a text
     * that the other side does not have.
     *
     * @return list<array{Slot|null, Slot|null}>|null Null if the texts do not fit together.
     */
    public function pairs(self $translated): ?array
    {
        $own = $this->slots();
        $other = $translated->slots();

        return count($own) === count($other) && $this->shape() === $translated->shape()
            ? array_map(null, $own, $other)
            : (new Aligner())->align($this->places(), $translated->places());
    }

    /**
     * All slots with the name of the element they are in.
     *
     * @return list<array{Slot, string}>
     */
    private function places(): array
    {
        $places = [];
        $element = '';

        foreach ($this->parts as $part) {
            if (is_string($part)) {
                $tags = self::tags($part);
                $element = $tags === [] ? $element : trim((string) end($tags), '</');
                continue;
            }

            $places[] = [$part, $part->isAttribute() ? Slot::ATTRIBUTE : $element];

            foreach ($part->inner() as $template) {
                foreach ($template->slots() as $slot) {
                    $places[] = [$slot, Slot::ATTRIBUTE];
                }
            }
        }

        return $places;
    }

    private function shape(): string
    {
        $shape = implode('', array_map(
            static fn (string|Slot $part): string => $part instanceof Slot
                ? '#'
                : implode('', array_map(static fn (string $tag): string => "{$tag}>", self::tags($part))),
            $this->parts
        ));

        // The editor likes to leave empty paragraphs behind.
        do {
            $shape = (string) preg_replace('~<([a-z][a-z0-9-]*)></\1>~', '', $shape, -1, $count);
        } while ($count > 0);

        return $shape;
    }

    /**
     * @return list<string> Tags that are not only formatting, such as "<p" and "</p".
     */
    private static function tags(string $html): array
    {
        preg_match_all('~</?[a-z][a-z0-9-]*~i', $html, $match);

        return array_values(array_filter(
            array_map('strtolower', $match[0]),
            static fn (string $tag): bool => !in_array(trim($tag, '</'), Segmenter::INLINE, true)
        ));
    }
}
