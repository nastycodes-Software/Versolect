<?php

declare(strict_types=1);

namespace Versolect\Domains\Strings\Repositories;

use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Infrastructure\Database\Database;

/**
 * Stores translations of strings. A page loads those of its language with one
 * query, and with none if there are no translations or a persistent cache.
 */
final class WpStringRepository implements StringRepositoryInterface
{
    private const TABLE = 'versolect_strings';
    private const CACHE = 'versolect_strings';
    /** Autoloaded list of the languages that have translations. */
    private const LANGUAGES = 'versolect_string_languages';

    public function __construct(private Database $db)
    {
    }

    public function forLanguage(string $languageCode): array
    {
        $languageCode = strtolower($languageCode);

        if (!in_array($languageCode, $this->languages(), true)) {
            return [];
        }

        $strings = wp_cache_get($languageCode, self::CACHE);

        if (!is_array($strings)) {
            $rows = $this->db->select(
                "SELECT string_key, source, value FROM {$this->db->table(self::TABLE)} WHERE language_code = %s",
                [$languageCode]
            );
            $strings = [];

            foreach ($rows as $row) {
                $strings[(string) $row['string_key']] = [
                    'value' => (string) $row['value'],
                    'source' => (string) $row['source'],
                ];
            }

            wp_cache_set($languageCode, $strings, self::CACHE, DAY_IN_SECONDS);
        }

        return $strings;
    }

    public function save(TranslatableString $string, string $languageCode, string $value): void
    {
        $languageCode = strtolower($languageCode);

        $this->db->execute((string) $this->db->prepare(
            "INSERT INTO {$this->db->table(self::TABLE)}
                (language_code, string_key, context, name, source, value, updated_at)
             VALUES (%s, %s, %s, %s, %s, %s, %s)
             ON DUPLICATE KEY UPDATE source = VALUES(source), value = VALUES(value), updated_at = VALUES(updated_at)",
            $languageCode,
            $string->key,
            mb_substr($string->context, 0, 191),
            $string->name,
            $string->value,
            $value,
            gmdate('Y-m-d H:i:s')
        ));
        wp_cache_delete($languageCode, self::CACHE);

        if (!in_array($languageCode, $this->languages(), true)) {
            update_option(self::LANGUAGES, [...$this->languages(), $languageCode], true);
        }
    }

    public function delete(string $key, string $languageCode): void
    {
        $languageCode = strtolower($languageCode);
        $this->db->delete(self::TABLE, ['string_key' => $key, 'language_code' => $languageCode], ['%s', '%s']);
        wp_cache_delete($languageCode, self::CACHE);

        if ($this->forLanguage($languageCode) === []) {
            update_option(self::LANGUAGES, array_values(array_diff($this->languages(), [$languageCode])), true);
        }
    }

    /**
     * @return list<string>
     */
    private function languages(): array
    {
        $languages = get_option(self::LANGUAGES);

        return is_array($languages) ? array_values($languages) : [];
    }
}
