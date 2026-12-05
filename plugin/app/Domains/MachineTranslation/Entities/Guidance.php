<?php

declare(strict_types=1);

namespace Versolect\Domains\MachineTranslation\Entities;

/**
 * How this site wants to be translated: tone of voice and glossary.
 */
final class Guidance
{
    public const MAX_TONE = 1000;
    public const MAX_TERMS = 1000;
    public const MAX_TERM = 200;

    /**
     * @param string                $tone  For all languages, e.g. "Friendly and short. For craftspeople."
     * @param array<string, string> $tones More for single languages by code, e.g. "Informal: du".
     * @param list<array{term: string, translations: array<string, string>, note: string}> $glossary
     *        The term is in the default language. One without any translation,
     *        such as the name of a product, stays as it is in all languages.
     */
    public function __construct(
        public readonly string $tone = '',
        public readonly array $tones = [],
        public readonly array $glossary = []
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $glossary = [];

        foreach (is_array($data['glossary'] ?? null) ? $data['glossary'] : [] as $entry) {
            $term = is_array($entry) ? self::line($entry['term'] ?? '', self::MAX_TERM) : '';

            if ($term !== '') {
                $glossary[$term] = [
                    'term' => $term,
                    'translations' => self::byLanguage($entry['translations'] ?? [], self::MAX_TERM),
                    'note' => self::line($entry['note'] ?? '', self::MAX_TERM),
                ];
            }
        }

        return new self(
            self::text($data['tone'] ?? ''),
            array_map(self::text(...), self::byLanguage($data['tones'] ?? [], null)),
            array_slice(array_values($glossary), 0, self::MAX_TERMS)
        );
    }

    /**
     * @return array{
     *     tone: string,
     *     tones: array<string, string>,
     *     glossary: list<array{term: string, translations: array<string, string>, note: string}>
     * }
     */
    public function toArray(): array
    {
        return ['tone' => $this->tone, 'tones' => $this->tones, 'glossary' => $this->glossary];
    }

    /**
     * The entries of the glossary that matter for a text.
     *
     * @param string $default Code of the default language.
     * @return list<array{term: string, translation: string, note?: string}>
     */
    public function termsIn(string $text, string $source, string $target, string $default): array
    {
        $found = [];

        foreach ($this->glossary as $entry) {
            $forms = $entry['translations'] + [$default => $entry['term']];
            $isName = $entry['translations'] === [];
            $term = $forms[$source] ?? ($isName ? $entry['term'] : null);
            $translation = $forms[$target] ?? ($isName ? $entry['term'] : null);

            if ($term !== null && $translation !== null && mb_stripos($text, $term) !== false) {
                $found[] = ['term' => $term, 'translation' => $translation]
                    + ($entry['note'] === '' ? [] : ['note' => $entry['note']]);
            }
        }

        return $found;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function schema(): array
    {
        $term = ['type' => 'string', 'maxLength' => self::MAX_TERM];
        $tone = ['type' => 'string', 'maxLength' => self::MAX_TONE];

        return [
            'tone' => $tone,
            'tones' => ['type' => 'object', 'additionalProperties' => $tone],
            'glossary' => ['type' => 'array', 'maxItems' => self::MAX_TERMS, 'items' => [
                'type' => 'object',
                'properties' => [
                    'term' => ['required' => true, 'minLength' => 1] + $term,
                    'translations' => ['type' => 'object', 'additionalProperties' => $term],
                    'note' => $term,
                ],
                'additionalProperties' => false,
            ]],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function byLanguage(mixed $value, ?int $length): array
    {
        $texts = [];

        foreach (is_array($value) ? $value : [] as $code => $text) {
            $text = $length === null ? self::text($text) : self::line($text, $length);

            if (is_string($code) && $text !== '') {
                $texts[strtolower($code)] = $text;
            }
        }

        return $texts;
    }

    private static function line(mixed $value, int $length): string
    {
        return is_string($value) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, $length) : '';
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, self::MAX_TONE) : '';
    }
}
