<?php

declare(strict_types=1);

namespace Versolect\Content\Exchange;

use Versolect\Content\Access;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Contracts\ItemSourceInterface;
use Versolect\Domains\Exchange\Entities\Field;
use Versolect\Domains\Exchange\Entities\Item;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Media\Contracts\MediaManagerInterface;

/**
 * Texts of the media library. Their originals are in the default language.
 */
final class MediaSource implements ItemSourceInterface
{
    public function __construct(
        private MediaManagerInterface $media,
        private LanguageManager $languages,
        private Access $access
    ) {
    }

    public function types(): array
    {
        return ['media'];
    }

    public function read(string $type, int $id, string $targetLang): Item
    {
        $post = get_post($id);
        $default = $this->languages->default()?->code;

        if (!$post instanceof \WP_Post || $post->post_type !== 'attachment') {
            DomainException::raise(__('This file no longer exists.', 'versolect'));
        }

        if ($default === null || $default === $targetLang) {
            DomainException::raise(__('The original is already in this language.', 'versolect'));
        }

        $file = pathinfo((string) get_attached_file($id), PATHINFO_FILENAME);
        $translations = $this->media->all($id, $targetLang);
        $texts = [
            'alt' => (string) get_post_meta($id, '_wp_attachment_image_alt', true),
            // WordPress uses the name of the file, which nobody has to translate.
            'title' => sanitize_title($post->post_title) === sanitize_title($file) ? '' : $post->post_title,
            'caption' => $post->post_excerpt,
            'description' => $post->post_content,
        ];
        $fields = [];

        foreach ($texts as $name => $text) {
            if (trim($text) !== '') {
                $fields[] = new Field(
                    $name,
                    $text,
                    $translations[$name] === '' ? null : $translations[$name],
                    Field::kindOf($text),
                    $name
                );
            }
        }

        return new Item('media', $id, "versolect:media:{$id}", $post->post_title, $default, $targetLang, $id, $fields);
    }

    public function canExport(string $type, int $id): bool
    {
        return get_current_user_id() === 0 || $this->access->canEdit('post', $id);
    }

    public function canImport(Item $item, ?string $status): bool
    {
        return $this->canExport($item->type, $item->id);
    }

    public function create(Item $item): void
    {
        // Every file can have texts in every language.
    }

    public function write(Item $item, array $texts, ?string $status, bool $isNew): void
    {
        foreach ($texts as $name => $text) {
            $texts[$name] = in_array($name, ['caption', 'description'], true)
                ? wp_kses_post($text)
                : sanitize_text_field($text);
        }

        $this->media->save($item->id, $item->targetLang, $texts);
    }

    public function adapt(string $text, string $targetLang): string
    {
        return $text;
    }
}
