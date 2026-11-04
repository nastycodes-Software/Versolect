<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Contracts;

/**
 * Replaces what a text refers to, such as links and embedded blocks, by its
 * translation.
 */
interface ContentReferencesInterface
{
    public function translate(string $content, string $languageCode): string;
}
