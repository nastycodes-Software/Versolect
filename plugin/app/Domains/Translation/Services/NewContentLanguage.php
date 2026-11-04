<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Services;

/**
 * Language for posts and terms that are about to be created. WordPress saves
 * them, and gives them a slug, before anybody could assign it.
 */
final class NewContentLanguage
{
    /** @var list<string|null> */
    private array $codes = [];

    /**
     * Null stands for the default language.
     */
    public function get(): ?string
    {
        return $this->codes === [] ? null : $this->codes[count($this->codes) - 1];
    }

    public function push(?string $code): void
    {
        $this->codes[] = $code;
    }

    public function pop(): void
    {
        array_pop($this->codes);
    }

    /**
     * @template T
     * @param callable(): T $create
     * @return T
     */
    public function within(string $code, callable $create): mixed
    {
        $this->push($code);

        try {
            return $create();
        } finally {
            $this->pop();
        }
    }
}
