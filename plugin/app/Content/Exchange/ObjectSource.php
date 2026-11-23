<?php

declare(strict_types=1);

namespace Versolect\Content\Exchange;

use Versolect\Content\Access;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Core\Support\Paths;
use Versolect\Domains\Exchange\Contracts\ItemSourceInterface;
use Versolect\Domains\Exchange\Entities\Field;
use Versolect\Domains\Exchange\Entities\Item;
use Versolect\Domains\Translation\Contracts\ContentAdapterInterface;
use Versolect\Domains\Translation\Contracts\ContentReferencesInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Domains\Translation\Services\TranslatableMeta;

/**
 * Texts of posts and terms. The original is always what gets translated.
 */
final class ObjectSource implements ItemSourceInterface
{
    private const FIELDS = [
        'post' => ['title' => Field::LINE, 'content' => Field::TEXT, 'excerpt' => Field::TEXT],
        'term' => ['title' => Field::LINE, 'description' => Field::TEXT],
    ];

    public function __construct(
        private ContentTranslationService $content,
        private ContentAdapterInterface $adapter,
        private ContentReferencesInterface $references,
        private TranslatableMeta $meta,
        private Access $access,
        private MoreTexts $more
    ) {
    }

    public function types(): array
    {
        return ['post', 'term'];
    }

    public function read(string $type, int $id, string $targetLang): Item
    {
        $group = $this->content->ensureGroup($type, $id);
        $translations = $this->content->getTranslations($type, $id);
        $id = $this->content->originalId($type, $id) ?? $id;
        $language = (string) $this->content->getLanguage($type, $id);
        $original = $this->object($type, $id);
        $target = $translations[$targetLang] ?? null;

        if ($language === $targetLang) {
            DomainException::raise(__('The original is already in this language.', 'versolect'));
        }

        $targetId = $target === null || $this->adapter->getObject($type, $target['objectId']) === null
            ? null
            : $target['objectId'];

        return new Item(
            $type,
            $id,
            "versolect:{$type}:{$id}:{$group->uuid}",
            (string) $original['title'],
            $language,
            $targetLang,
            $targetId,
            [
                ...$this->columns($type, $original, $targetId === null ? null : $this->object($type, $targetId)),
                ...$this->metaFields($type, $id, $targetId),
                ...$this->more->fields($type, $id, $targetId),
            ],
            $target['isMirror'] ?? false
        );
    }

    public function canExport(string $type, int $id): bool
    {
        return get_current_user_id() === 0 || $this->access->canEdit($type, $id);
    }

    public function canImport(Item $item, ?string $status): bool
    {
        // Without a user it comes from WP-CLI, which has no limits.
        return get_current_user_id() === 0 || (
            ($item->targetId === null
                ? $this->access->canTranslate($item->type, $item->id)
                : $this->access->canEdit($item->type, $item->targetId))
            && ($status !== 'publish' || $item->type !== 'post'
                || current_user_can('publish_post', $item->targetId ?? $item->id))
        );
    }

    public function create(Item $item): void
    {
        $this->content->createTranslation($item->type, $item->id, $item->targetLang, true);
    }

    public function write(Item $item, array $texts, ?string $status, bool $isNew): void
    {
        $id = (int) $item->targetId;
        $changes = array_intersect_key($texts, self::FIELDS[$item->type]);

        foreach ($this->meta->paths($item->type, $item->id) as $key => $paths) {
            $values = $this->adapter->getMetaValues($item->type, $id, $key);
            $values = $values === [] ? $this->adapter->getMetaValues($item->type, $item->id, $key) : $values;
            $new = Paths::map(
                $values,
                self::below($paths),
                static fn (string $text, string $path): string => isset($texts["meta.{$key}.{$path}"])
                    ? self::filtered($texts["meta.{$key}.{$path}"])
                    : $text
            );

            if ($new !== $values) {
                $this->adapter->setMetaValues($item->type, $id, $key, $new);
            }
        }

        if ($item->type === 'post' && $status !== null) {
            $changes['status'] = $status;
        }

        if ($item->type === 'term' && $isNew && isset($changes['title'])) {
            // Until now it has the slug of the original.
            $changes['slug'] = '';
        }

        if ($changes !== [] && !$this->adapter->updateObject($item->type, $id, $changes)) {
            DomainException::raise(__('WordPress could not save the translation.', 'versolect'));
        }

        $this->more->write($item->type, $item->id, $id, array_map(self::filtered(...), $texts));
    }

    public function adapt(string $text, string $targetLang): string
    {
        return $this->references->translate($text, $targetLang);
    }

    /**
     * @return array<string, mixed>
     */
    private function object(string $type, int $id): array
    {
        $object = $this->adapter->getObject($type, $id) ?? DomainException::raise(__('This no longer exists.', 'versolect'));

        return in_array($object['status'], ['trash', 'auto-draft'], true)
            ? DomainException::raise(__('This is in the trash or was never saved.', 'versolect'))
            : ['id' => $id] + $object;
    }

    /**
     * @param array<string, mixed>      $original
     * @param array<string, mixed>|null $translation
     * @return list<Field>
     */
    private function columns(string $type, array $original, ?array $translation): array
    {
        $fields = [];

        foreach (array_diff_key(self::FIELDS[$type], array_flip($this->more->replaced($type, (int) $original['id']))) as $name => $kind) {
            if (trim((string) $original[$name]) !== '') {
                $fields[] = new Field(
                    $name,
                    (string) $original[$name],
                    $translation === null ? null : (string) $translation[$name],
                    $kind,
                    $name
                );
            }
        }

        return $fields;
    }

    /**
     * @return list<Field>
     */
    private function metaFields(string $type, int $id, ?int $targetId): array
    {
        $fields = [];

        foreach ($this->meta->paths($type, $id) as $key => $paths) {
            $read = function (int $id) use ($type, $key, $paths): array {
                $texts = [];
                Paths::map(
                    $this->adapter->getMetaValues($type, $id, $key),
                    self::below($paths),
                    static function (string $text, string $path) use (&$texts): string {
                        return $texts[$path] = $text;
                    }
                );

                return $texts;
            };
            $translations = $targetId === null ? [] : $read($targetId);

            foreach ($read($id) as $path => $text) {
                $fields[] = new Field(
                    "meta.{$key}.{$path}",
                    $text,
                    $translations[$path] ?? null,
                    Field::kindOf($text),
                    $key
                );
            }
        }

        return $fields;
    }

    /**
     * A key can have several values.
     *
     * @param list<string> $paths
     * @return list<string>
     */
    private static function below(array $paths): array
    {
        return array_map(static fn (string $path): string => $path === '' ? '*' : "*.{$path}", $paths);
    }

    private static function filtered(string $text): string
    {
        return get_current_user_id() === 0 || current_user_can('unfiltered_html') ? $text : wp_kses_post($text);
    }
}
