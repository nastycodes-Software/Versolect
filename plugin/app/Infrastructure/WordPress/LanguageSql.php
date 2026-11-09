<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\WordPress;

use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Infrastructure\Database\Database;

/**
 * SQL to limit a query of WordPress to one language. Content without a
 * language counts as the default language.
 */
final class LanguageSql
{
    public function __construct(private Database $db, private LanguageManager $languages)
    {
    }

    public function join(string $objectType, string $idColumn, string $alias = 'versolect'): string
    {
        $table = $this->db->table('versolect_translation_relations');

        // A subquery with two columns, because core and plugins use names such
        // as "ID" without a table. The database merges it into the join.
        return " LEFT JOIN (SELECT object_id, language_code FROM {$table} WHERE object_type = '{$objectType}')"
            . " AS {$alias} ON ({$alias}.object_id = {$idColumn})";
    }

    /**
     * Condition for rows in the given language.
     */
    public function matches(string $language, string $alias = 'versolect'): string
    {
        $language = strtolower($language);
        $sql = (string) $this->db->prepare("{$alias}.language_code = %s", $language);

        return $language === $this->languages->default()?->code
            ? "({$sql} OR {$alias}.object_id IS NULL)"
            : $sql;
    }

    /**
     * Like matches(), but rows of types without a language always pass.
     *
     * @param list<string> $enabled Values of $typeColumn that have a language.
     */
    public function matchesOrUntranslated(string $language, string $typeColumn, array $enabled): string
    {
        if ($enabled === []) {
            return '1 = 1';
        }

        $list = implode(', ', array_fill(0, count($enabled), '%s'));

        return "({$this->matches($language)} OR "
            . $this->db->prepare("{$typeColumn} NOT IN ({$list})", ...$enabled) . ')';
    }
}
