<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Media\Contracts\MediaManagerInterface;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Fields for the translated texts of a file in the media library. WordPress
 * checks the nonce and the right to edit the file before it saves them.
 */
final class MediaFields
{
    public function __construct(private LanguageManager $languages, private MediaManagerInterface $media)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addFilter('attachment_fields_to_edit', [$this, 'show'], 10, 2);
        $wp->addFilter('attachment_fields_to_save', [$this, 'save'], 10, 2);
    }

    /**
     * @param array<string, array<string, mixed>> $fields
     * @return array<string, array<string, mixed>>
     */
    public function show(array $fields, \WP_Post $post): array
    {
        foreach ($this->languages() as $language) {
            $texts = $this->media->all($post->ID, $language->code);

            foreach (self::labels() as $name => $label) {
                $fields[self::key($language, $name)] = [
                    'label' => "{$label} ({$language->nativeName})",
                    'input' => in_array($name, ['caption', 'description'], true) ? 'textarea' : 'text',
                    'value' => $texts[$name],
                ];
            }
        }

        return $fields;
    }

    /**
     * @param array<string, mixed>      $post
     * @param array<string, mixed>|null $data Slashed form data.
     * @return array<string, mixed>
     */
    public function save(array $post, ?array $data): array
    {
        foreach ($this->languages() as $language) {
            $texts = [];

            foreach (array_keys(self::labels()) as $name) {
                $value = $data[self::key($language, $name)] ?? null;

                if (is_string($value)) {
                    $value = wp_unslash($value);
                    $texts[$name] = in_array($name, ['caption', 'description'], true)
                        ? wp_kses_post($value)
                        : sanitize_text_field($value);
                }
            }

            $this->media->save((int) $post['ID'], $language->code, $texts);
        }

        return $post;
    }

    /** @return list<Language> */
    private function languages(): array
    {
        return array_values(array_filter(
            $this->languages->all(),
            static fn (Language $language): bool => !$language->isDefault
        ));
    }

    private static function key(Language $language, string $field): string
    {
        return "versolect_{$language->code}_{$field}";
    }

    /** @return array<string, string> */
    private static function labels(): array
    {
        return [
            'alt' => __('Alternative Text', 'versolect'),
            'title' => __('Title', 'versolect'),
            'caption' => __('Caption', 'versolect'),
            'description' => __('Description', 'versolect'),
        ];
    }
}
