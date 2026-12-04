<?php

declare(strict_types=1);

namespace Versolect\Integrations\Compatibility;

use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Frontend\Switcher;

/**
 * Languages in the form that code for Polylang expects.
 */
final class LanguageData
{
    public function __construct(private Router $router, private Switcher $switcher)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function of(Language $language): array
    {
        return [
            'term_id' => $language->id,
            'slug' => $language->code,
            'locale' => $language->locale,
            'name' => $language->nativeName,
            'w3c' => str_replace('_', '-', $language->locale),
            'is_rtl' => (int) $language->isRtl,
            'is_default' => $language->isDefault,
            'active' => $language->isEnabled,
            'term_group' => $language->order,
            'home_url' => $this->router->home($language->code),
            'search_url' => $this->router->home($language->code),
            'flag_code' => strtolower((string) substr((string) strrchr($language->locale, '_'), 1)),
            // Flags are characters here, not files.
            'flag_url' => '',
            'flag' => (string) $language->flag === '' ? '' : $this->switcher->label($language, true, false),
        ];
    }

    /**
     * @param string $field Name of a field, or OBJECT for all of them.
     */
    public function field(?Language $language, string $field): mixed
    {
        $data = $language === null ? null : $this->of($language);

        return match (true) {
            $data === null => false,
            $field === OBJECT => (object) $data,
            default => $data[$field] ?? false,
        };
    }
}
