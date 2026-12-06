<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Infrastructure\Database\Database;
use Versolect\Infrastructure\WordPress\WpContentAdapter;

/**
 * Finds what stops visitors or search engines from reaching a translation.
 * Imports, other plugins and changes in the database can cause such problems.
 */
final class Health
{
    /** Relations whose post or term no longer exists, and groups without any. */
    public const ORPHANS = 'orphans';
    /** Content in a language that is not configured. */
    public const UNKNOWN_LANGUAGE = 'unknown-language';
    /** The language in the metadata is not the one that is used. */
    public const DIFFERENT_LANGUAGE = 'different-language';
    /** Groups without exactly one original, or without their own row. */
    public const ORIGINALS = 'originals';
    /** The same address twice in one language. Only one of them opens. */
    public const SAME_SLUG = 'same-slug';
    /** Pages with the address of a language, e.g. /de/. */
    public const LANGUAGE_ADDRESS = 'language-address';
    /** Languages without a domain of their own, or with that of another one. */
    public const DOMAINS = 'domains';
    /** Codes search engines do not know. */
    public const HREFLANG = 'hreflang';
    /** The front page or the posts page is not published in a language. */
    public const FRONT_PAGE = 'front-page';

    private const SERIOUS = [self::SAME_SLUG, self::LANGUAGE_ADDRESS, self::DOMAINS, self::UNKNOWN_LANGUAGE];
    private const REPAIRABLE = [
        self::ORPHANS,
        self::UNKNOWN_LANGUAGE,
        self::DIFFERENT_LANGUAGE,
        self::ORIGINALS,
        self::SAME_SLUG,
    ];
    private const MAX_ITEMS = 10;
    /** ISO 639-1, optional script, optional region. The code of Great Britain is "gb". */
    private const HREFLANG_PATTERN = '/^[a-z]{2}(-[a-z]{4})?(-(?!uk$)[a-z]{2})?$/D';

    public function __construct(
        private Database $db,
        private LanguageManager $languages,
        private SettingsManager $settings,
        private ContentTranslationService $content,
        private SharedSlugs $slugs
    ) {
    }

    /**
     * @return list<array{
     *     id: string,
     *     count: int,
     *     isSerious: bool,
     *     isRepairable: bool,
     *     items: list<array{objectType: string, objectId: int, title: string, detail: string, lang: string}>
     * }> Only problems that exist.
     */
    public function report(): array
    {
        if ($this->languages->default() === null) {
            return [];
        }

        $report = [];

        foreach ($this->checks() as $id => $check) {
            $found = $check();

            if ($found !== []) {
                $report[] = [
                    'id' => $id,
                    'count' => count($found),
                    'isSerious' => in_array($id, self::SERIOUS, true),
                    'isRepairable' => in_array($id, self::REPAIRABLE, true),
                    'items' => array_map($this->describe(...), array_slice($found, 0, self::MAX_ITEMS)),
                ];
            }
        }

        return $report;
    }

    /**
     * @return int How many problems of this kind are solved now.
     */
    public function repair(string $id): int
    {
        if (!in_array($id, self::REPAIRABLE, true)) {
            DomainException::raise(__('This has to be solved by hand.', 'versolect'));
        }

        if ($this->languages->default() === null) {
            return 0;
        }

        $find = $this->checks()[$id];
        $found = $find();

        match ($id) {
            self::ORPHANS => $this->removeOrphans($found),
            self::UNKNOWN_LANGUAGE => array_map(
                $this->content->forgetLanguage(...),
                array_values(array_unique(array_column($found, 'detail')))
            ),
            self::DIFFERENT_LANGUAGE => $this->restoreLanguages($found),
            self::ORIGINALS => $this->repairGroups($found),
            self::SAME_SLUG => $this->separateSlugs($found),
        };

        return max(0, count($found) - count($find()));
    }

    /**
     * @return array<string, callable(): list<array<string, mixed>>>
     */
    private function checks(): array
    {
        return [
            self::SAME_SLUG => $this->sameSlugs(...),
            self::LANGUAGE_ADDRESS => $this->languageAddresses(...),
            self::DOMAINS => $this->domains(...),
            self::UNKNOWN_LANGUAGE => $this->unknownLanguages(...),
            self::DIFFERENT_LANGUAGE => $this->differentLanguages(...),
            self::FRONT_PAGE => $this->frontPages(...),
            self::HREFLANG => $this->hreflang(...),
            self::ORIGINALS => $this->originals(...),
            self::ORPHANS => $this->orphans(...),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function orphans(): array
    {
        $relations = $this->relations();
        $groups = $this->db->table('versolect_translation_groups');

        return $this->db->select(
            "SELECT r.object_type AS type, r.object_id AS id, r.language_code AS detail, r.group_id
             FROM {$relations} r LEFT JOIN {$this->db->table('posts')} p ON p.ID = r.object_id
             WHERE r.object_type = 'post' AND p.ID IS NULL
             UNION ALL
             SELECT r.object_type, r.object_id, r.language_code, r.group_id
             FROM {$relations} r LEFT JOIN {$this->db->table('terms')} t ON t.term_id = r.object_id
             WHERE r.object_type = 'term' AND t.term_id IS NULL
             UNION ALL
             SELECT 'group', g.id, g.source_lang, g.id
             FROM {$groups} g LEFT JOIN {$relations} r ON r.group_id = g.id WHERE r.id IS NULL"
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function unknownLanguages(): array
    {
        $codes = array_map(static fn (Language $language): string => $language->code, $this->languages->all());
        $list = implode(', ', array_fill(0, count($codes), '%s'));
        $parts = ["SELECT object_type AS type, object_id AS id, language_code AS detail
             FROM {$this->relations()} WHERE language_code NOT IN ({$list})"];
        $args = $codes;

        foreach (['post' => 'postmeta', 'term' => 'termmeta'] as $type => $table) {
            $parts[] = "SELECT '{$type}', {$type}_id, meta_value FROM {$this->db->table($table)}
                 WHERE meta_key = %s AND meta_value <> '' AND meta_value NOT IN ({$list})";
            $args = [...$args, WpContentAdapter::LANG_META, ...$codes];
        }

        // Without ALL, so that an object with both only counts once.
        return $this->db->select(implode(' UNION ', $parts), $args);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function differentLanguages(): array
    {
        $settings = $this->settings->get();
        $default = $this->languages->default()->code ?? '';
        $codes = array_map(static fn (Language $language): string => $language->code, $this->languages->all());
        $list = implode(', ', array_fill(0, count($codes), '%s'));
        $found = [];

        foreach (
            [
                ['post', 'postmeta', 'posts', 'ID', 'post_type', $settings->enabledPostTypes],
                ['term', 'termmeta', 'term_taxonomy', 'term_id', 'taxonomy', $settings->enabledTaxonomies],
            ] as [$type, $meta, $table, $id, $column, $names]
        ) {
            if ($names === []) {
                continue;
            }

            $types = implode(', ', array_fill(0, count($names), '%s'));
            // Without a relation, content counts as the default language.
            array_push($found, ...$this->db->select(
                "SELECT '{$type}' AS type, m.{$type}_id AS id, m.meta_value AS detail, r.language_code AS used
                 FROM {$this->db->table($meta)} m
                 JOIN {$this->db->table($table)} o ON o.{$id} = m.{$type}_id AND o.{$column} IN ({$types})
                 LEFT JOIN {$this->relations()} r ON r.object_type = '{$type}' AND r.object_id = m.{$type}_id
                 WHERE m.meta_key = %s AND m.meta_value IN ({$list}) AND m.meta_value <> COALESCE(r.language_code, %s)",
                [...$names, WpContentAdapter::LANG_META, ...$codes, $default]
            ));
        }

        return $found;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function originals(): array
    {
        return $this->db->select(
            "SELECT MIN(r.object_type) AS type, MIN(r.object_id) AS id, MIN(r.language_code) AS detail, r.group_id,
                MAX(g.id) AS known
             FROM {$this->relations()} r LEFT JOIN {$this->db->table('versolect_translation_groups')} g ON g.id = r.group_id
             GROUP BY r.group_id HAVING SUM(r.is_original) <> 1 OR MAX(g.id) IS NULL"
        );
    }

    /**
     * All but the oldest one of each address.
     *
     * @return list<array<string, mixed>>
     */
    private function sameSlugs(): array
    {
        $settings = $this->settings->get();
        $default = $this->languages->default()->code ?? '';
        $names = $settings->enabledPostTypes;
        $found = [];

        if ($names !== []) {
            $tree = array_values(array_filter($names, 'is_post_type_hierarchical'));
            $isTree = $tree === [] ? '0' : 'p.post_type IN (' . implode(', ', array_fill(0, count($tree), '%s')) . ')';
            $types = implode(', ', array_fill(0, count($names), '%s'));
            $parent = "IF({$isTree}, p.post_parent, 0)";
            $lang = 'COALESCE(r.language_code, %s)';
            $from = "FROM {$this->db->table('posts')} p
                LEFT JOIN {$this->relations()} r ON r.object_type = 'post' AND r.object_id = p.ID
                WHERE p.post_type IN ({$types}) AND p.post_status IN ('publish', 'future', 'private') AND p.post_name <> ''";
            $args = [...$tree, $default, ...$names];
            // No window functions, because MySQL 5.7 has none.
            $found = $this->db->select(
                "SELECT 'post' AS type, one.id, one.slug AS detail FROM (
                    SELECT p.ID AS id, p.post_type AS kind, p.post_name AS slug, {$parent} AS parent, {$lang} AS lang {$from}
                 ) AS one JOIN (
                    SELECT MIN(p.ID) AS id, p.post_type AS kind, p.post_name AS slug, {$parent} AS parent, {$lang} AS lang {$from}
                    GROUP BY kind, slug, parent, lang HAVING COUNT(*) > 1
                 ) AS first ON first.kind = one.kind AND first.slug = one.slug AND first.parent = one.parent
                    AND first.lang = one.lang AND first.id <> one.id
                 ORDER BY one.id",
                [...$args, ...$args]
            );
        }

        $names = $settings->enabledTaxonomies;

        if ($names !== []) {
            $types = implode(', ', array_fill(0, count($names), '%s'));
            $from = "FROM {$this->db->table('terms')} t
                JOIN {$this->db->table('term_taxonomy')} tt ON tt.term_id = t.term_id
                LEFT JOIN {$this->relations()} r ON r.object_type = 'term' AND r.object_id = t.term_id
                WHERE tt.taxonomy IN ({$types})";
            $columns = 'tt.taxonomy AS kind, t.slug AS slug, COALESCE(r.language_code, %s) AS lang';
            $args = [$default, ...$names];
            array_push($found, ...$this->db->select(
                "SELECT 'term' AS type, one.id, one.slug AS detail FROM (SELECT t.term_id AS id, {$columns} {$from}) AS one
                 JOIN (
                    SELECT MIN(t.term_id) AS id, {$columns} {$from} GROUP BY kind, slug, lang HAVING COUNT(*) > 1
                 ) AS first ON first.kind = one.kind AND first.slug = one.slug AND first.lang = one.lang
                    AND first.id <> one.id
                 ORDER BY one.id",
                [...$args, ...$args]
            ));
        }

        return $found;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function languageAddresses(): array
    {
        $settings = $this->settings->get();
        $structure = (string) get_option('permalink_structure');

        // Everywhere else the address of the content starts with its language.
        if ($settings->urlMode !== 'prefix' || !$settings->hideDefaultPrefix || $structure === '') {
            return [];
        }

        $default = $this->languages->default()->code ?? '';
        $codes = array_map(static fn (Language $language): string => $language->code, $this->languages->all());
        $list = implode(', ', array_fill(0, count($codes), '%s'));
        $isPostToo = trim($structure, '/') === '%postname%';

        return $this->db->select(
            "SELECT 'post' AS type, p.ID AS id, p.post_name AS detail FROM {$this->db->table('posts')} p
             LEFT JOIN {$this->relations()} r ON r.object_type = 'post' AND r.object_id = p.ID
             WHERE p.post_type IN ('page'" . ($isPostToo ? ", 'post'" : '') . ")
                AND p.post_status IN ('publish', 'future', 'private') AND p.post_parent = 0
                AND p.post_name IN ({$list}) AND COALESCE(r.language_code, %s) = %s",
            [...$codes, $default, $default]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function domains(): array
    {
        $settings = $this->settings->get();

        if ($settings->urlMode !== 'domain') {
            return [];
        }

        $home = wp_parse_url((string) get_option('home'));
        $seen = [strtolower(($home['host'] ?? '') . (isset($home['port']) ? ":{$home['port']}" : '')) => true];
        $found = [];

        foreach ($this->languages->enabled() as $language) {
            $host = $settings->domainMap[$language->code] ?? '';

            // The default language always has the address of the site.
            if (!$language->isDefault && ($host === '' || isset($seen[$host]))) {
                $found[] = self::language($language, $host);
            }

            $seen[$host] = true;
        }

        return $found;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function hreflang(): array
    {
        $languages = array_filter(
            $this->languages->enabled(),
            static fn (Language $language): bool => preg_match(self::HREFLANG_PATTERN, $language->code) !== 1
        );

        return array_values(array_map(
            static fn (Language $language): array => self::language($language, $language->code),
            $languages
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function frontPages(): array
    {
        if (
            get_option('show_on_front') !== 'page'
            || !in_array('page', $this->settings->get()->enabledPostTypes, true)
        ) {
            return [];
        }

        $found = [];

        foreach (['page_on_front', 'page_for_posts'] as $option) {
            $id = (int) get_option($option);

            if ($id === 0 || get_post_status($id) !== 'publish') {
                continue;
            }

            $translations = $this->content->getTranslations('post', $id);
            $own = $this->content->getLanguage('post', $id) ?? $this->languages->default()?->code;

            foreach ($this->languages->enabled() as $language) {
                $target = $translations[$language->code]['objectId'] ?? null;

                if ($language->code !== $own && ($target === null || get_post_status($target) !== 'publish')) {
                    $found[] = ['type' => 'post', 'id' => $id, 'detail' => $language->nativeName, 'lang' => $language->code];
                }
            }
        }

        return $found;
    }

    /**
     * @param list<array<string, mixed>> $found
     */
    private function removeOrphans(array $found): void
    {
        foreach ($found as $row) {
            if ($row['type'] === 'group') {
                $this->content->repairGroup((int) $row['id']);
            } else {
                $this->content->forget((string) $row['type'], (int) $row['id']);
            }
        }
    }

    /**
     * What is used wins: links and lists already show it like that.
     *
     * @param list<array<string, mixed>> $found
     */
    private function restoreLanguages(array $found): void
    {
        foreach ($found as $row) {
            // An import brings the metadata, but not the relation.
            $this->content->setLanguage(
                (string) $row['type'],
                (int) $row['id'],
                (string) ($row['used'] ?? $row['detail'])
            );
        }
    }

    /**
     * @param list<array<string, mixed>> $found
     */
    private function repairGroups(array $found): void
    {
        foreach ($found as $row) {
            if ($row['known'] === null) {
                $this->db->insert('versolect_translation_groups', [
                    'id' => (int) $row['group_id'],
                    'uuid' => wp_generate_uuid4(),
                    'source_lang' => (string) $row['detail'],
                ], ['%d', '%s', '%s']);
            }

            $this->content->repairGroup((int) $row['group_id']);
        }
    }

    /**
     * @param list<array<string, mixed>> $found
     */
    private function separateSlugs(array $found): void
    {
        foreach ($found as $row) {
            $this->slugs->repair((string) $row['type'], (int) $row['id']);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array{objectType: string, objectId: int, title: string, detail: string, lang: string}
     */
    private function describe(array $row): array
    {
        $id = (int) $row['id'];
        $title = $row['title'] ?? match ($row['type']) {
            'post' => get_the_title($id),
            'term' => (string) get_term_field('name', $id, '', 'raw'),
            default => '',
        };

        return [
            'objectType' => (string) $row['type'],
            'objectId' => $id,
            'title' => html_entity_decode((string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'detail' => (string) $row['detail'],
            'lang' => (string) ($row['lang'] ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function language(Language $language, string $detail): array
    {
        return [
            'type' => 'language',
            'id' => $language->id,
            'title' => $language->nativeName,
            'detail' => $detail,
            'lang' => $language->code,
        ];
    }

    private function relations(): string
    {
        return $this->db->table('versolect_translation_relations');
    }
}
