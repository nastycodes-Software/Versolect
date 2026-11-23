<?php

declare(strict_types=1);

namespace Versolect\Content\Exchange;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Contracts\ItemSourceInterface;
use Versolect\Domains\Exchange\Entities\Field;
use Versolect\Domains\Exchange\Entities\Item;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Strings\Services\StringManager;

/**
 * All texts outside of posts and terms, as one item.
 */
final class StringSource implements ItemSourceInterface
{
    public function __construct(private StringManager $strings, private LanguageManager $languages)
    {
    }

    public function types(): array
    {
        return ['strings'];
    }

    public function read(string $type, int $id, string $targetLang): Item
    {
        $default = $this->languages->default()?->code;

        if ($default === null || $default === $targetLang) {
            DomainException::raise(__('The original is already in this language.', 'versolect'));
        }

        return new Item('strings', 0, 'versolect:strings:0', 'Strings', $default, $targetLang, 0, array_map(
            static fn (array $string): Field => new Field(
                $string['key'],
                $string['value'],
                $string['translations'][$targetLang]['value'] ?? null,
                Field::kindOf($string['value']),
                "{$string['context']}: {$string['name']}",
                $string['translations'][$targetLang]['isOutdated'] ?? false
            ),
            $this->strings->all()
        ));
    }

    public function canExport(string $type, int $id): bool
    {
        return get_current_user_id() === 0 || current_user_can('manage_options');
    }

    public function canImport(Item $item, ?string $status): bool
    {
        return $this->canExport($item->type, $item->id);
    }

    public function create(Item $item): void
    {
        // Every string can have a translation into every language.
    }

    public function write(Item $item, array $texts, ?string $status, bool $isNew): void
    {
        foreach ($texts as $key => $text) {
            $this->strings->save((string) $key, $item->targetLang, $text);
        }
    }

    public function adapt(string $text, string $targetLang): string
    {
        return $text;
    }
}
