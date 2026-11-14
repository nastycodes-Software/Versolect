<?php

/**
 * Functions for themes and other plugins.
 */

declare(strict_types=1);

use Versolect\Core\Plugin;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Frontend\LanguageLinks;
use Versolect\Frontend\Switcher;

if (!function_exists('versolect_current_language')) {
    /**
     * Code of the language the page is shown in, or null in the admin, in
     * WP-CLI and while no language is configured.
     */
    function versolect_current_language(): ?string
    {
        $router = Plugin::app()->container()->get(Router::class);

        return $router->isFrontend() ? $router->current() : null;
    }

    /**
     * @return array<string, array<string, mixed>> Enabled languages by code.
     */
    function versolect_languages(): array
    {
        $languages = Plugin::app()->container()->get(LanguageManager::class)->enabled();

        return array_column(
            array_map(static fn (Language $language): array => $language->toArray(), $languages),
            null,
            'code'
        );
    }

    /**
     * @param string $type "post" for every post type, or "term".
     * @return array<string, int> Language code => object ID, the object included.
     */
    function versolect_translations(int $id, string $type = 'post'): array
    {
        return array_map(
            static fn (array $member): int => $member['objectId'],
            Plugin::app()->container()->get(ContentTranslationService::class)->getTranslations($type, $id)
        );
    }

    /**
     * ID of a translation, or null when there is none.
     *
     * @param string|null $language Defaults to the current language.
     * @param string      $type     "post" for every post type, or "term".
     */
    function versolect_translation(int $id, ?string $language = null, string $type = 'post'): ?int
    {
        $language ??= versolect_current_language();

        return $language === null ? null : versolect_translations($id, $type)[$language] ?? null;
    }

    /**
     * @return array<string, string> Language code => URL of the current page.
     */
    function versolect_alternates(): array
    {
        return Plugin::app()->container()->get(LanguageLinks::class)->alternates();
    }

    /**
     * HTML of the language switcher.
     *
     * @param array{
     *     variant?: 'list'|'dropdown'|'floating',
     *     flags?: bool,
     *     names?: bool,
     *     hide_current?: bool,
     *     hide_untranslated?: bool
     * } $args
     */
    function versolect_switcher(array $args = []): string
    {
        return Plugin::app()->container()->get(Switcher::class)->render($args);
    }
}
