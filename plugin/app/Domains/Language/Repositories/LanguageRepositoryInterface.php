<?php

declare(strict_types=1);

namespace Versolect\Domains\Language\Repositories;

use Versolect\Domains\Language\Entities\Language;

/**
 * Persistence contract for languages, independent of the storage engine.
 */
interface LanguageRepositoryInterface
{
    public function save(Language $language): Language;

    public function delete(int $id): bool;

    public function find(int $id): ?Language;

    public function findByCode(string $code): ?Language;

    /**
     * @return list<Language>
     */
    public function all(): array;

    /**
     * @return list<Language>
     */
    public function enabled(): array;

    public function default(): ?Language;

    public function count(): int;
}
