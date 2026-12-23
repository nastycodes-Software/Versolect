<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringManager;

/**
 * How a language writes dates and times. Stored like translations of the two
 * options of WordPress, but nobody has to translate "F j, Y" as a text.
 */
final class DateFormats
{
    /** Field of a language => option of WordPress. */
    public const FIELDS = ['dateFormat' => 'date_format', 'timeFormat' => 'time_format'];

    public function __construct(private StringManager $strings, private OptionStrings $options)
    {
    }

    /**
     * @return array{dateFormat: string, timeFormat: string} Empty: like the site.
     */
    public function of(string $languageCode): array
    {
        return [
            'dateFormat' => $this->strings->translation(OptionStrings::CONTEXT, 'date_format', $languageCode) ?? '',
            'timeFormat' => $this->strings->translation(OptionStrings::CONTEXT, 'time_format', $languageCode) ?? '',
        ];
    }

    /**
     * @param array<string, mixed> $data Fields that are left out stay as they are.
     */
    public function save(string $languageCode, array $data): void
    {
        foreach (array_intersect_key(self::FIELDS, $data) as $field => $option) {
            $this->strings->save(
                TranslatableString::key(OptionStrings::CONTEXT, $option),
                $languageCode,
                (string) $data[$field]
            );
        }
    }

    /**
     * Formats to choose from, each with the current date or time as visitors
     * of the language see it. The first one is that of the site.
     *
     * @return array<string, list<array{format: string, preview: string}>> By field.
     */
    public function choices(Language $language, string $date = '', string $time = ''): array
    {
        $isSwitched = switch_to_locale($language->locale);

        try {
            // The translation of WordPress knows what is usual in a language.
            // phpcs:disable WordPress.WP.I18n.TextDomainMismatch
            return [
                'dateFormat' => $this->previews('date_format', [__('F j, Y', 'default'), 'Y-m-d', 'm/d/Y', 'd/m/Y', 'd.m.Y', $date]),
                'timeFormat' => $this->previews('time_format', [__('g:i a', 'default'), 'g:i A', 'H:i', $time]),
            ];
            // phpcs:enable
        } finally {
            if ($isSwitched) {
                restore_previous_locale();
            }
        }
    }

    /**
     * @param list<string> $formats
     * @return list<array{format: string, preview: string}>
     */
    private function previews(string $option, array $formats): array
    {
        $result = [['format' => '', 'preview' => (string) wp_date((string) $this->options->raw($option))]];

        foreach (array_unique(array_filter($formats, static fn (string $format): bool => trim($format) !== '')) as $format) {
            $result[] = ['format' => $format, 'preview' => (string) wp_date($format)];
        }

        return $result;
    }
}
