<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\Database\Database;
use Versolect\Infrastructure\WordPress\LanguageSql;

/**
 * Lists posts or terms with their translations, for example everything that
 * is not translated into a language yet.
 */
final class ContentList
{
    /** Everything but the trash and what was never saved, as SQL. */
    public const STATUSES = "'publish', 'future', 'draft', 'pending', 'private'";
    /** Whether the post o with the relation r is a translation that nobody has finished yet. */
    public const DRAFT = "r.is_original = 0 AND o.post_status IN ('draft', 'pending')";
    /** Whether the original p was changed after its finished translation o with the relation r. */
    public const OUTDATED = "r.is_mirror = 0 AND o.post_status NOT IN ('draft', 'pending') AND p.post_modified_gmt > o.post_modified_gmt";

    public function __construct(
        private Database $db,
        private LanguageSql $sql,
        private LanguageManager $languages,
        private SettingsManager $settings
    ) {
    }

    /**
     * @param array{
     *     subtype?: ?string,
     *     lang?: ?string,
     *     missing?: ?string,
     *     drafts?: ?string,
     *     outdated?: ?string,
     *     originals?: ?bool,
     *     search?: ?string
     * } $filter
     * @param bool $isLimited Only what the current user may edit.
     * @return array{total: int, items: list<array{
     *     objectId: int,
     *     subtype: string,
     *     title: string,
     *     status: string,
     *     language: string,
     *     translations: array<string, int>,
     *     drafts: list<string>,
     *     outdated: list<string>
     * }>}
     */
    public function find(string $objectType, array $filter, int $page = 1, int $perPage = 50, bool $isLimited = false): array
    {
        $isTerm = $objectType === 'term';
        $settings = $this->settings->get();
        $types = $isTerm ? $settings->enabledTaxonomies : $settings->enabledPostTypes;
        $subtype = (string) ($filter['subtype'] ?? '');

        if ($subtype !== '') {
            $types = in_array($subtype, $types, true)
                ? [$subtype]
                : DomainException::raise(
                    /* translators: %s: post type or taxonomy */
                    __('"%s" is not translatable.', 'versolect'),
                    $subtype
                );
        }

        $author = null;

        if ($isLimited) {
            $types = array_values(array_filter($types, static fn (string $type): bool => self::can($type, $isTerm)));
            $isEveryones = array_filter($types, static fn (string $type): bool => self::can($type, $isTerm, true)) === $types;
            $author = $isEveryones ? null : get_current_user_id();
        }

        if ($types === []) {
            return ['total' => 0, 'items' => []];
        }

        $id = $isTerm ? 't.term_id' : 'p.ID';
        $title = $isTerm ? 't.name' : 'p.post_title';
        $where = [];
        $args = $types;
        $list = implode(', ', array_fill(0, count($types), '%s'));

        if ($isTerm) {
            $from = "{$this->db->table('terms')} t JOIN {$this->db->table('term_taxonomy')} tt ON tt.term_id = t.term_id";
            $columns = "t.term_id AS id, t.name AS title, tt.taxonomy AS subtype, '' AS status";
            $where[] = "tt.taxonomy IN ({$list})";
        } else {
            $from = "{$this->db->table('posts')} p";
            $columns = 'p.ID AS id, p.post_title AS title, p.post_type AS subtype, p.post_status AS status';
            $where[] = "p.post_type IN ({$list}) AND p.post_status IN (" . self::STATUSES . ')';
        }

        if ($author !== null) {
            $where[] = 'p.post_author = %d';
            $args[] = $author;
        }

        if ((string) ($filter['search'] ?? '') !== '') {
            $where[] = "{$title} LIKE %s";
            $args[] = '%' . addcslashes((string) $filter['search'], '_%\\') . '%';
        }

        $conditions = $this->db->prepare(implode(' AND ', $where), ...$args)
            . $this->languageConditions($objectType, $id, $filter['lang'] ?? null, $filter['missing'] ?? null);

        if (!empty($filter['originals'])) {
            $conditions .= " AND NOT EXISTS (SELECT 1 FROM {$this->db->table('versolect_translation_relations')} own"
                . " WHERE own.object_type = '{$objectType}' AND own.object_id = {$id} AND own.is_original = 0)";
        }

        foreach (['drafts' => self::DRAFT, 'outdated' => self::OUTDATED] as $name => $state) {
            if ((string) ($filter[$name] ?? '') !== '') {
                $conditions .= $isTerm ? ' AND 1 = 0' : $this->db->prepare(
                    " AND p.ID IN (SELECT s.object_id {$this->withTranslations($state)} AND r.language_code = %s)",
                    $this->code((string) $filter[$name])
                );
            }
        }

        $from .= $this->sql->join($objectType, $id) . " WHERE {$conditions}";
        $offset = (max(1, $page) - 1) * $perPage;
        $rows = $this->db->select("SELECT {$columns} FROM {$from} ORDER BY {$id} DESC LIMIT {$perPage} OFFSET {$offset}");

        $ids = array_map('intval', array_column($rows, 'id'));
        $translations = $this->translations($objectType, $ids);
        $drafts = $isTerm ? [] : $this->languagesWith(self::DRAFT, $ids);
        $outdated = $isTerm ? [] : $this->languagesWith(self::OUTDATED, $ids);
        $default = $this->languages->default()->code ?? '';

        return [
            'total' => (int) ($this->db->select("SELECT COUNT(*) AS total FROM {$from}")[0]['total'] ?? 0),
            'items' => array_map(static fn (array $row): array => [
                'objectId' => (int) $row['id'],
                'subtype' => (string) $row['subtype'],
                'title' => html_entity_decode((string) $row['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'status' => (string) $row['status'],
                'language' => (string) (array_search((int) $row['id'], $translations[$row['id']] ?? [], true) ?: $default),
                'translations' => $translations[$row['id']] ?? [],
                'drafts' => $drafts[$row['id']] ?? [],
                'outdated' => $outdated[$row['id']] ?? [],
            ], $rows),
        ];
    }

    /**
     * Post types and taxonomies can have rights of their own.
     */
    private static function can(string $type, bool $isTerm, bool $ofOthers = false): bool
    {
        $caps = ($isTerm ? get_taxonomy($type) : get_post_type_object($type))->cap ?? null;
        $cap = $isTerm ? ($caps->edit_terms ?? '') : ($ofOthers ? $caps->edit_others_posts ?? '' : $caps->edit_posts ?? '');

        return $cap !== '' && current_user_can($cap);
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, int>> Object id => language code => id.
     */
    private function translations(string $objectType, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $relations = $this->db->table('versolect_translation_relations');
        $result = [];

        $rows = $this->db->select(
            "SELECT own.object_id AS id, other.language_code AS code, other.object_id AS translation
             FROM {$relations} own JOIN {$relations} other ON other.group_id = own.group_id
             WHERE own.object_type = %s AND own.object_id IN (" . implode(',', $ids) . ') ORDER BY other.id',
            [$objectType]
        );

        foreach ($rows as $row) {
            $result[(int) $row['id']][(string) $row['code']] = (int) $row['translation'];
        }

        return $result;
    }

    /**
     * @param string $state One of the constants above.
     * @param list<int> $ids
     * @return array<int, list<string>> Original => languages of its translations in this state.
     */
    private function languagesWith(string $state, array $ids): array
    {
        $result = [];

        if ($ids !== []) {
            $rows = $this->db->select(
                "SELECT s.object_id AS id, r.language_code AS code {$this->withTranslations($state)}
                 AND s.object_id IN (" . implode(',', $ids) . ')'
            );

            foreach ($rows as $row) {
                $result[(int) $row['id']][] = (string) $row['code'];
            }
        }

        return $result;
    }

    /**
     * Originals and their translations in a state, as the end of a query.
     */
    private function withTranslations(string $state): string
    {
        $relations = $this->db->table('versolect_translation_relations');
        $posts = $this->db->table('posts');

        return "FROM {$relations} s
            JOIN {$relations} r ON r.group_id = s.group_id AND r.is_original = 0
            JOIN {$posts} p ON p.ID = s.object_id JOIN {$posts} o ON o.ID = r.object_id
            WHERE s.object_type = 'post' AND s.is_original = 1 AND {$state}
            AND o.post_status IN (" . self::STATUSES . ')';
    }

    private function languageConditions(string $objectType, string $idColumn, ?string $lang, ?string $missing): string
    {
        $sql = (string) $lang === '' ? '' : ' AND ' . $this->sql->matches($this->code((string) $lang));

        if ((string) $missing === '') {
            return $sql;
        }

        $relations = $this->db->table('versolect_translation_relations');
        $missing = $this->code((string) $missing);

        // Content that has no language yet belongs to the default language.
        return $sql . ($missing === $this->languages->default()?->code ? ' AND versolect.object_id IS NOT NULL' : '')
            . $this->db->prepare(
                " AND NOT EXISTS (SELECT 1 FROM {$relations} own JOIN {$relations} other ON other.group_id = own.group_id
                  WHERE own.object_type = %s AND own.object_id = {$idColumn} AND other.language_code = %s)",
                $objectType,
                $missing
            );
    }

    private function code(string $code): string
    {
        return $this->languages->get($code)->code;
    }
}
