<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Repositories;

use Versolect\Domains\Translation\Entities\TranslationGroup;
use Versolect\Domains\Translation\Entities\TranslationRelation;

interface TranslationRepositoryInterface
{
    public function saveGroup(TranslationGroup $group): TranslationGroup;

    public function saveRelation(TranslationRelation $relation): TranslationRelation;

    public function deleteGroup(int $id): void;

    public function deleteRelation(int $id): void;

    public function deleteRelationsForLanguage(string $languageCode): void;

    public function findGroup(int $id): ?TranslationGroup;

    /**
     * @return list<TranslationRelation>
     */
    public function relationsForGroup(int $groupId): array;

    /**
     * All members of an object's group, the object included.
     *
     * @return list<TranslationRelation>
     */
    public function relationsOfSameGroup(string $objectType, int $objectId): array;

    /**
     * Load the groups of many objects with one query, before
     * relationsOfSameGroup() is called for each.
     *
     * @param array<int> $objectIds
     */
    public function prime(string $objectType, array $objectIds): void;

    /**
     * Translations of many objects at once. Objects without one are left out.
     *
     * @param array<int> $objectIds
     * @return array<int, int> Object id => id of its translation.
     */
    public function translationsOf(string $objectType, array $objectIds, string $languageCode): array;

    public function relationForObject(string $objectType, int $objectId): ?TranslationRelation;

    /**
     * @return list<TranslationRelation>
     */
    public function relationsForLanguage(string $languageCode): array;

    /**
     * Ids of all groups with more than one member.
     *
     * @return list<int>
     */
    public function translatedGroups(): array;
}
