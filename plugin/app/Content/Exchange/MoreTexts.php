<?php

declare(strict_types=1);

namespace Versolect\Content\Exchange;

use Versolect\Domains\Exchange\Entities\Field;

/**
 * The texts that integrations add to posts and terms.
 */
final class MoreTexts
{
    /** @var array<string, TextProviderInterface> */
    private array $providers = [];

    /**
     * @param string $prefix Keeps the names of different providers apart.
     */
    public function add(string $prefix, TextProviderInterface $provider): void
    {
        $this->providers[$prefix] = $provider;
    }

    /**
     * @return list<Field>
     */
    public function fields(string $objectType, int $id, ?int $targetId): array
    {
        $fields = [];

        foreach ($this->providers as $prefix => $provider) {
            $texts = $provider->read($objectType, $id);
            $translations = $texts === [] || $targetId === null ? [] : $provider->read($objectType, $targetId);

            foreach ($texts as $name => ['text' => $text, 'note' => $note]) {
                if (trim($text) !== '') {
                    $fields[] = new Field(
                        "{$prefix}.{$name}",
                        $text,
                        $translations[$name]['text'] ?? null,
                        Field::kindOf($text),
                        $note
                    );
                }
            }
        }

        return $fields;
    }

    /**
     * @param array<string, string> $texts By field name, those of WordPress included.
     */
    public function write(string $objectType, int $sourceId, int $id, array $texts): void
    {
        foreach ($this->providers as $prefix => $provider) {
            $own = [];

            foreach ($texts as $name => $text) {
                if (str_starts_with((string) $name, "{$prefix}.")) {
                    $own[substr((string) $name, strlen($prefix) + 1)] = $text;
                }
            }

            if ($own !== []) {
                $provider->write($objectType, $sourceId, $id, $own);
            }
        }
    }

    /**
     * @return list<string>
     */
    public function replaced(string $objectType, int $id): array
    {
        return array_merge([], ...array_values(array_map(
            static fn (TextProviderInterface $provider): array => $provider->replaces($objectType, $id),
            $this->providers
        )));
    }
}
