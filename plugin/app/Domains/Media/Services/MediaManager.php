<?php

declare(strict_types=1);

namespace Versolect\Domains\Media\Services;

use Versolect\Domains\Media\Contracts\MediaManagerInterface;

/**
 * Stores language-specific media metadata in post meta, namespaced by the
 * language code so the original attachment metadata stays intact.
 */
final class MediaManager implements MediaManagerInterface
{
    private const FIELDS = ['alt', 'title', 'caption', 'description'];

    public function __construct(private string $metaPrefix = 'versolect_media_')
    {
    }

    public function getAltText(int $attachmentId, string $languageCode): string
    {
        return (string) $this->read($attachmentId, $languageCode, 'alt');
    }

    public function setAltText(int $attachmentId, string $languageCode, string $value): void
    {
        $this->write($attachmentId, $languageCode, 'alt', $value);
    }

    public function getTitle(int $attachmentId, string $languageCode): string
    {
        return (string) $this->read($attachmentId, $languageCode, 'title');
    }

    public function setTitle(int $attachmentId, string $languageCode, string $value): void
    {
        $this->write($attachmentId, $languageCode, 'title', $value);
    }

    public function getCaption(int $attachmentId, string $languageCode): string
    {
        return (string) $this->read($attachmentId, $languageCode, 'caption');
    }

    public function setCaption(int $attachmentId, string $languageCode, string $value): void
    {
        $this->write($attachmentId, $languageCode, 'caption', $value);
    }

    public function getDescription(int $attachmentId, string $languageCode): string
    {
        return (string) $this->read($attachmentId, $languageCode, 'description');
    }

    public function setDescription(int $attachmentId, string $languageCode, string $value): void
    {
        $this->write($attachmentId, $languageCode, 'description', $value);
    }

    public function all(int $attachmentId, string $languageCode): array
    {
        return [
            'alt' => $this->getAltText($attachmentId, $languageCode),
            'title' => $this->getTitle($attachmentId, $languageCode),
            'caption' => $this->getCaption($attachmentId, $languageCode),
            'description' => $this->getDescription($attachmentId, $languageCode),
        ];
    }

    public function save(int $attachmentId, string $languageCode, array $values): void
    {
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $values)) {
                $this->write($attachmentId, $languageCode, $field, (string) $values[$field]);
            }
        }
    }

    private function read(int $attachmentId, string $languageCode, string $field): mixed
    {
        return get_post_meta($attachmentId, $this->key($languageCode, $field), true);
    }

    private function write(int $attachmentId, string $languageCode, string $field, string $value): void
    {
        $key = $this->key($languageCode, $field);

        if ($value === '') {
            delete_post_meta($attachmentId, $key);
        } else {
            update_post_meta($attachmentId, $key, wp_slash($value));
        }
    }

    private function key(string $languageCode, string $field): string
    {
        return $this->metaPrefix . strtolower($languageCode) . '_' . $field;
    }
}
