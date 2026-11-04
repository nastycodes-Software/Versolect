<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Contracts;

/**
 * Port that abstracts read/write access to translatable WordPress objects
 * (posts, pages, custom post types and taxonomy terms) so the domain layer
 * stays free of WordPress globals.
 */
interface ContentAdapterInterface
{
    /**
     * Whether the given object type is translatable by this adapter.
     */
    public function supports(string $objectType): bool;

    /**
     * Post type or taxonomy of an object, or null when it does not exist.
     */
    public function getSubtype(string $objectType, int $objectId): ?string;

    /**
     * Return the canonical fields of an object as an associative array.
     *
     * Keys: title, content, excerpt, author, type, status, slug, parent,
     *       taxonomy, description; for posts also password, date, dateGmt,
     *       order, commentStatus, pingStatus.
     *
     * @return array<string, mixed>|null
     */
    public function getObject(string $objectType, int $objectId): ?array;

    /**
     * Create a new draft object of the given type and return its id. The key
     * `language` names the language it is going to have.
     *
     * @param array<string, mixed> $data
     */
    public function createObject(string $objectType, array $data): int;

    /**
     * @param array<string, mixed> $data
     */
    public function updateObject(string $objectType, int $objectId, array $data): bool;

    /**
     * @return list<string>
     */
    public function getMetaKeys(string $objectType, int $objectId): array;

    /**
     * @return list<mixed> All values stored under the key.
     */
    public function getMetaValues(string $objectType, int $objectId, string $key): array;

    /**
     * Replace all values of the key. An empty list removes it.
     *
     * @param list<mixed> $values
     */
    public function setMetaValues(string $objectType, int $objectId, string $key, array $values): void;

    public function getLanguage(string $objectType, int $objectId): ?string;

    public function setLanguage(string $objectType, int $objectId, string $languageCode): void;

    /**
     * Remove a language from every object that carries it.
     */
    public function clearLanguage(string $languageCode): void;

    /**
     * Taxonomies registered for the type of an object.
     *
     * @return list<string>
     */
    public function getTaxonomies(string $objectType, int $objectId): array;

    /**
     * @return list<int>
     */
    public function getTermIds(string $objectType, int $objectId, string $taxonomy): array;

    /**
     * @param list<int> $termIds
     */
    public function setTermIds(string $objectType, int $objectId, string $taxonomy, array $termIds): void;

    public function isSticky(int $postId): bool;

    public function setSticky(int $postId, bool $isSticky): void;
}
