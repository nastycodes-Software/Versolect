<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;

/**
 * Runs code in another language than that of the request, for example to write
 * an e-mail to a customer. Queries, links, strings and the locale follow.
 */
final class LanguageSwitch
{
    /** @var list<bool> Whether the locale was switched as well. */
    private array $locales = [];

    public function __construct(private Router $router, private LanguageManager $languages)
    {
    }

    /**
     * @param string|null $code Null for all languages, as in the admin.
     * @return bool False if the language does not exist; nothing has changed then.
     */
    public function enter(?string $code): bool
    {
        $language = $code === null ? null : $this->languages->findByCode($code);

        if ($code !== null && $language === null) {
            return false;
        }

        $this->router->enter($language?->code);
        $this->locales[] = $language !== null && switch_to_locale($language->locale);

        return true;
    }

    public function leave(): void
    {
        if ($this->locales === []) {
            return;
        }

        $this->router->leave();

        if (array_pop($this->locales)) {
            restore_previous_locale();
        }
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function within(?string $code, callable $callback): mixed
    {
        $hasSwitched = $this->enter($code);

        try {
            return $callback();
        } finally {
            if ($hasSwitched) {
                $this->leave();
            }
        }
    }
}
