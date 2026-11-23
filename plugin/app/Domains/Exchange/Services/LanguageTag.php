<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Services;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Entities\Language;

/**
 * Names of languages in files (BCP 47), for example "de-AT" for "de_AT".
 */
final class LanguageTag
{
    public static function of(?Language $language): string
    {
        return $language === null
            ? DomainException::raise(__('This language no longer exists.', 'versolect'))
            : str_replace('_', '-', $language->locale);
    }

    /**
     * The language a tag means: the same locale or code, or else the only one
     * with the same main language.
     *
     * @param list<Language> $languages
     */
    public static function find(string $tag, array $languages): ?Language
    {
        $tag = strtolower(str_replace('_', '-', trim($tag)));

        foreach ($languages as $language) {
            if (strtolower(self::of($language)) === $tag || $language->code === $tag) {
                return $language;
            }
        }

        $similar = array_values(array_filter(
            $languages,
            static fn (Language $language): bool => explode('-', $language->code)[0] === explode('-', $tag)[0]
        ));

        return count($similar) === 1 ? $similar[0] : null;
    }
}
