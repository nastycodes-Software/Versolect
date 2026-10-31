<?php

declare(strict_types=1);

namespace Versolect\Domains\Language\Repositories;

use Versolect\Domains\Language\Entities\Language;
use Versolect\Infrastructure\Database\Database;

/**
 * Stores languages in the dedicated `versolect_languages` table.
 */
final class WpLanguageRepository implements LanguageRepositoryInterface
{
    private const TABLE = 'versolect_languages';

    public function __construct(private Database $db)
    {
    }

    public function save(Language $language): Language
    {
        $data = [
            'code' => $language->code,
            'locale' => $language->locale,
            'english_name' => $language->englishName,
            'native_name' => $language->nativeName,
            'is_default' => (int) $language->isDefault,
            'is_enabled' => (int) $language->isEnabled,
            'is_rtl' => (int) $language->isRtl,
            'flag' => $language->flag,
            'icon' => $language->icon,
            'fallback_code' => $language->fallbackCode,
            'region' => $language->region,
            'sort_order' => $language->order,
        ];

        if ($language->id > 0) {
            $this->db->update(
                self::TABLE,
                $data,
                ['id' => $language->id],
                ['%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d'],
                ['%d']
            );

            return $language->with(['id' => $language->id]);
        }

        $id = $this->db->insert(
            self::TABLE,
            $data,
            ['%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d']
        );

        return $language->with(['id' => $id]);
    }

    public function delete(int $id): bool
    {
        return $this->db->delete(self::TABLE, ['id' => $id], ['%d']) > 0;
    }

    public function find(int $id): ?Language
    {
        $row = $this->db->selectRow(
            "SELECT * FROM {$this->db->table(self::TABLE)} WHERE id = %d",
            [$id]
        );

        return $row === null ? null : Language::fromArray($row);
    }

    public function findByCode(string $code): ?Language
    {
        $row = $this->db->selectRow(
            "SELECT * FROM {$this->db->table(self::TABLE)} WHERE code = %s",
            [strtolower($code)]
        );

        return $row === null ? null : Language::fromArray($row);
    }

    public function all(): array
    {
        $rows = $this->db->select(
            "SELECT * FROM {$this->db->table(self::TABLE)} ORDER BY sort_order ASC, id ASC"
        );

        return array_map(static fn ($row) => Language::fromArray($row), $rows);
    }

    public function enabled(): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (Language $l) => $l->isEnabled
        ));
    }

    public function default(): ?Language
    {
        foreach ($this->all() as $language) {
            if ($language->isDefault) {
                return $language;
            }
        }

        return null;
    }

    public function count(): int
    {
        return count($this->all());
    }
}
