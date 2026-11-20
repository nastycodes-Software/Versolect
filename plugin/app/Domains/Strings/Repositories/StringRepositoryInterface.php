<?php

declare(strict_types=1);

namespace Versolect\Domains\Strings\Repositories;

use Versolect\Domains\Strings\Entities\TranslatableString;

interface StringRepositoryInterface
{
    /**
     * All translations into one language.
     *
     * @return array<string, array{value: string, source: string}> By key; "source" is the
     *                                                              original they were made for.
     */
    public function forLanguage(string $languageCode): array;

    public function save(TranslatableString $string, string $languageCode, string $value): void;

    public function delete(string $key, string $languageCode): void;
}
