<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\Database\Database;

/**
 * How much of the content is translated, for each language and content type.
 * An original and its translations count once, content that nobody has ever
 * translated counts too. Drafts are not translated yet: they start as copies
 * of their original.
 */
final class Coverage
{
    public function __construct(
        private Database $db,
        private LanguageManager $languages,
        private SettingsManager $settings
    ) {
    }

    /**
     * @return array{
     *     groups: int,
     *     objects: int,
     *     coverage: list<array{code: string, name: string, translated: int, drafts: int, outdated: int, total: int, percent: int}>,
     *     types: list<array{
     *         objectType: string,
     *         subtype: string,
     *         label: string,
     *         total: int,
     *         translated: array<string, int>,
     *         drafts: array<string, int>,
     *         outdated: array<string, int>
     *     }>
     * }
     */
    public function report(): array
    {
        $settings = $this->settings->get();
        $types = [
            ...$this->types('post', $settings->enabledPostTypes),
            ...$this->types('term', $settings->enabledTaxonomies),
        ];
        $total = array_sum(array_column($types, 'total'));
        $objects = 0;
        $coverage = [];

        foreach ($this->languages->all() as $language) {
            $sum = static fn (string $state): int => array_sum(array_column(array_column($types, $state), $language->code));
            $translated = $sum('translated');
            $objects += $translated + $sum('drafts');
            $coverage[] = [
                'code' => $language->code,
                'name' => $language->nativeName,
                'translated' => $translated,
                'drafts' => $sum('drafts'),
                'outdated' => $sum('outdated'),
                'total' => $total,
                // Rounded down: 100 % means everything.
                'percent' => $total > 0 ? intdiv($translated * 100, $total) : 0,
            ];
        }

        return ['groups' => $total, 'objects' => $objects, 'coverage' => $coverage, 'types' => $types];
    }

    /**
     * @param list<string> $names
     * @return list<array{
     *     objectType: string,
     *     subtype: string,
     *     label: string,
     *     total: int,
     *     translated: array<string, int>,
     *     drafts: array<string, int>,
     *     outdated: array<string, int>
     * }>
     */
    private function types(string $objectType, array $names): array
    {
        $isTerm = $objectType === 'term';
        $names = array_values(array_filter($names, $isTerm ? 'taxonomy_exists' : 'post_type_exists'));

        if ($names === []) {
            return [];
        }

        $relations = $this->db->table('versolect_translation_relations');
        $list = implode(', ', array_fill(0, count($names), '%s'));
        $id = $isTerm ? 'o.term_id' : 'o.ID';
        $subtype = $isTerm ? 'o.taxonomy' : 'o.post_type';
        $from = $isTerm
            ? "{$this->db->table('term_taxonomy')} o"
            : "{$this->db->table('posts')} o";
        $from .= " LEFT JOIN {$relations} r ON r.object_type = '{$objectType}' AND r.object_id = {$id}";
        $where = " WHERE {$subtype} IN ({$list})" . ($isTerm ? '' : ' AND o.post_status IN (' . ContentList::STATUSES . ')');
        $drafts = '0';
        $outdated = '0';
        $original = '';

        if (!$isTerm) {
            $original = " LEFT JOIN {$relations} s ON s.group_id = r.group_id AND s.is_original = 1 AND r.is_original = 0"
                . " LEFT JOIN {$this->db->table('posts')} p ON p.ID = s.object_id";
            $drafts = 'COALESCE(SUM(' . ContentList::DRAFT . '), 0)';
            $outdated = 'COALESCE(SUM(' . ContentList::OUTDATED . '), 0)';
        }

        $totals = [];
        $counted = [];

        foreach (
            $this->db->select(
                "SELECT {$subtype} AS subtype, COUNT(DISTINCT COALESCE(r.group_id, -1 * CAST({$id} AS SIGNED))) AS total
                 FROM {$from}{$where} GROUP BY {$subtype}",
                $names
            ) as $row
        ) {
            $totals[(string) $row['subtype']] = (int) $row['total'];
        }

        $default = $this->languages->default()->code ?? '';

        foreach (
            $this->db->select(
                "SELECT {$subtype} AS subtype, r.language_code AS code, COUNT(*) AS objects, {$drafts} AS drafts, {$outdated} AS outdated
                 FROM {$from}{$original}{$where} GROUP BY {$subtype}, r.language_code",
                $names
            ) as $row
        ) {
            $code = $row['code'] === null ? $default : strtolower((string) $row['code']);
            // Content without a language adds to the default language.
            $key = "{$row['subtype']} {$code}";
            $states = [
                'translated' => (int) $row['objects'] - (int) $row['drafts'],
                'drafts' => (int) $row['drafts'],
                'outdated' => (int) $row['outdated'],
            ];

            foreach ($states as $state => $count) {
                $counted[$state][$key] = ($counted[$state][$key] ?? 0) + $count;
            }
        }

        $codes = array_column($this->languages->all(), 'code');

        return array_map(static function (string $name) use ($objectType, $isTerm, $codes, $totals, $counted): array {
            $counts = static fn (string $state): array => array_combine(
                $codes,
                array_map(static fn (string $code): int => $counted[$state]["{$name} {$code}"] ?? 0, $codes)
            );

            return [
                'objectType' => $objectType,
                'subtype' => $name,
                'label' => (string) ($isTerm ? get_taxonomy($name) : get_post_type_object($name))->label,
                'total' => $totals[$name] ?? 0,
                'translated' => $counts('translated'),
                'drafts' => $counts('drafts'),
                'outdated' => $counts('outdated'),
            ];
        }, $names);
    }
}
