<?php

/**
 * Functions for themes and other plugins.
 */

declare(strict_types=1);

use Versolect\Content\OptionStrings;
use Versolect\Core\Plugin;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Domains\Strings\Services\StringRegistry;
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

    /**
     * Offer a text for translation under Languages → Site texts. Call it in every
     * request, or on the action "versolect_register_strings".
     *
     * @param string $context Groups strings, for example the name of the theme.
     * @param string $name    Identifies the string within its context.
     */
    function versolect_register_string(string $context, string $name, string $value, bool $multiline = false): void
    {
        Plugin::app()->container()->get(StringRegistry::class)
            ->add(new TranslatableString($context, $name, $value, $multiline));
    }

    /**
     * Translation of a registered string, or the value if there is none.
     *
     * @param string|null $language Defaults to the current language.
     */
    function versolect_translate(string $value, string $context, string $name, ?string $language = null): string
    {
        return Plugin::app()->container()->get(StringManager::class)->translate($value, $context, $name, $language);
    }

    /**
     * Offer texts of an option for translation. get_option() then returns them
     * in the language of the page.
     *
     * @param list<string> $paths Where the texts are in an array, for example
     *                            "footer.text" or "slides.*.title". Leave it
     *                            out if the option itself is the text.
     */
    function versolect_translate_option(string $option, array $paths = [''], string $context = 'Options'): void
    {
        Plugin::app()->container()->get(OptionStrings::class)->add($option, $paths, $context);
    }
}
