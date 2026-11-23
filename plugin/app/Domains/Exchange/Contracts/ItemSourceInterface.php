<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Contracts;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Entities\Item;

/**
 * Reads and writes the texts of one kind of content.
 */
interface ItemSourceInterface
{
    /**
     * @return list<string>
     */
    public function types(): array;

    /**
     * @throws DomainException If it does not exist or cannot be translated into the language.
     */
    public function read(string $type, int $id, string $targetLang): Item;

    /**
     * Whether the current user may read the texts for translation.
     */
    public function canExport(string $type, int $id): bool;

    /**
     * Whether the current user may store a translation.
     */
    public function canImport(Item $item, ?string $status): bool;

    /**
     * Create the missing translation of an item.
     */
    public function create(Item $item): void;

    /**
     * @param array<string, string> $texts  By field name.
     * @param string|null           $status New status of the translation, for content that has one.
     */
    public function write(Item $item, array $texts, ?string $status, bool $isNew): void;

    /**
     * Adapt a text of the original to the language of its translation, apart
     * from the words: links lead to translated pages.
     */
    public function adapt(string $text, string $targetLang): string;
}
