<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Repositories;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Translation\Entities\TranslationGroup;
use Versolect\Domains\Translation\Entities\TranslationRelation;
use Versolect\Infrastructure\Database\Database;

final class WpTranslationRepository implements TranslationRepositoryInterface
{
    private const GROUPS = 'versolect_translation_groups';
    private const RELATIONS = 'versolect_translation_relations';
    private const CACHE = 'versolect_relations';

    public function __construct(private Database $db)
    {
    }

    public function saveGroup(TranslationGroup $group): TranslationGroup
    {
        $data = [
            'uuid' => $group->uuid,
            'source_lang' => $group->sourceLang,
            'status' => $group->status->value,
        ];

        if ($group->id > 0) {
            $this->db->update(self::GROUPS, $data, ['id' => $group->id], ['%s', '%s', '%s'], ['%d']);

            return $group;
        }

        $id = $this->db->insert(self::GROUPS, $data, ['%s', '%s', '%s']);

        if ($id === 0) {
            DomainException::raise(__('The translation group could not be saved.', 'versolect'));
        }

        return new TranslationGroup(
            id: $id,
            uuid: $group->uuid,
            sourceLang: $group->sourceLang,
            status: $group->status,
            createdAt: (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s')
        );
    }

    public function saveRelation(TranslationRelation $relation): TranslationRelation
    {
        $data = [
            'group_id' => $relation->groupId,
            'language_code' => $relation->languageCode,
            'object_type' => $relation->objectType,
            'object_id' => $relation->objectId,
            'is_original' => (int) $relation->isOriginal,
            'is_mirror' => (int) $relation->isMirror,
            'updated_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
        ];

        if ($relation->id > 0) {
            $this->db->update(
                self::RELATIONS,
                $data,
                ['id' => $relation->id],
                ['%d', '%s', '%s', '%d', '%d', '%d', '%s'],
                ['%d']
            );
            $this->changed();

            return $relation;
        }

        $id = $this->db->insert(
            self::RELATIONS,
            $data,
            ['%d', '%s', '%s', '%d', '%d', '%d', '%s']
        );

        // 0 means a unique key rejected the row: the object is already linked, or
        // the group already has this language.
        if ($id === 0) {
            DomainException::raise(__('The translation could not be linked.', 'versolect'));
        }

        $this->changed();

        return $relation->withId($id);
    }

    public function deleteGroup(int $id): void
    {
        $this->db->delete(self::GROUPS, ['id' => $id], ['%d']);
    }

    public function deleteRelation(int $id): void
    {
        $this->db->delete(self::RELATIONS, ['id' => $id], ['%d']);
        $this->changed();
    }

    public function deleteRelationsForLanguage(string $languageCode): void
    {
        $this->db->delete(self::RELATIONS, ['language_code' => strtolower($languageCode)], ['%s']);
        $this->changed();
    }

    public function findGroup(int $id): ?TranslationGroup
    {
        $row = $this->db->selectRow("SELECT * FROM {$this->db->table(self::GROUPS)} WHERE id = %d", [$id]);

        return $row === null ? null : TranslationGroup::fromArray($row);
    }

    public function relationsForGroup(int $groupId): array
    {
        $rows = $this->db->select(
            "SELECT * FROM {$this->db->table(self::RELATIONS)} WHERE group_id = %d ORDER BY id ASC",
            [$groupId]
        );

        return array_map(static fn ($r) => TranslationRelation::fromArray($r), $rows);
    }

    public function relationsOfSameGroup(string $objectType, int $objectId): array
    {
        $rows = $this->cached(
            $this->sameGroupQuery(),
            [$objectType, $objectId]
        );

        return array_map(static fn ($r) => TranslationRelation::fromArray($r), $rows);
    }

    public function prime(string $objectType, array $objectIds): void
    {
        $query = $this->sameGroupQuery();
        $found = [];

        foreach (array_unique(array_map('intval', $objectIds)) as $id) {
            if (wp_cache_get($this->cacheKey($query, [$objectType, $id]), self::CACHE) === false) {
                $found[$id] = [];
            }
        }

        if (count($found) < 2) {
            return;
        }

        $table = $this->db->table(self::RELATIONS);
        $rows = $this->db->select(
            "SELECT self.object_id AS self_id, member.* FROM {$table} AS self
             JOIN {$table} AS member ON member.group_id = self.group_id
             WHERE self.object_type = %s AND self.object_id IN (" . implode(',', array_keys($found)) . ')
             ORDER BY member.id ASC',
            [$objectType]
        );

        foreach ($rows as $row) {
            $found[(int) $row['self_id']][] = $row;
        }

        foreach ($found as $id => $members) {
            wp_cache_set($this->cacheKey($query, [$objectType, $id]), $members, self::CACHE, DAY_IN_SECONDS);
        }
    }

    public function translationsOf(string $objectType, array $objectIds, string $languageCode): array
    {
        $ids = array_unique(array_filter(array_map('intval', $objectIds)));
        sort($ids);

        if ($ids === []) {
            return [];
        }

        $table = $this->db->table(self::RELATIONS);
        $list = implode(',', $ids);
        $rows = $this->cached(
            "SELECT self.object_id AS source, member.object_id AS target FROM {$table} AS self
             JOIN {$table} AS member ON member.group_id = self.group_id
             WHERE self.object_type = %s AND self.object_id IN ({$list}) AND member.language_code = %s",
            [$objectType, strtolower($languageCode)]
        );

        return array_map('intval', array_column($rows, 'target', 'source'));
    }

    public function relationForObject(string $objectType, int $objectId): ?TranslationRelation
    {
        $row = $this->db->selectRow(
            "SELECT * FROM {$this->db->table(self::RELATIONS)} WHERE object_type = %s AND object_id = %d",
            [$objectType, $objectId]
        );

        return $row === null ? null : TranslationRelation::fromArray($row);
    }

    public function relationsForLanguage(string $languageCode): array
    {
        $rows = $this->db->select(
            "SELECT * FROM {$this->db->table(self::RELATIONS)} WHERE language_code = %s",
            [strtolower($languageCode)]
        );

        return array_map(static fn ($r) => TranslationRelation::fromArray($r), $rows);
    }

    public function translatedGroups(): array
    {
        $rows = $this->db->select(
            "SELECT group_id FROM {$this->db->table(self::RELATIONS)} GROUP BY group_id HAVING COUNT(*) > 1"
        );

        return array_map('intval', array_column($rows, 'group_id'));
    }

    /**
     * Pages ask for the same translations on every view. A persistent object
     * cache answers without the database until a relation changes.
     *
     * @param list<mixed> $args
     * @return list<array<string, mixed>>
     */
    private function cached(string $query, array $args): array
    {
        $key = $this->cacheKey($query, $args);
        $rows = wp_cache_get($key, self::CACHE);

        if (!is_array($rows)) {
            $rows = $this->db->select($query, $args);
            wp_cache_set($key, $rows, self::CACHE, DAY_IN_SECONDS);
        }

        return $rows;
    }

    private function changed(): void
    {
        wp_cache_set_last_changed(self::CACHE);
    }

    private function sameGroupQuery(): string
    {
        $table = $this->db->table(self::RELATIONS);

        return "SELECT member.* FROM {$table} AS self
             JOIN {$table} AS member ON member.group_id = self.group_id
             WHERE self.object_type = %s AND self.object_id = %d ORDER BY member.id ASC";
    }

    /**
     * @param list<mixed> $args
     */
    private function cacheKey(string $query, array $args): string
    {
        return 'relations:' . md5($query . serialize($args)) . ':' . wp_cache_get_last_changed(self::CACHE);
    }
}
