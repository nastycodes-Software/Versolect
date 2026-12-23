<?php

/**
 * Functions for themes and other plugins.
 */

declare(strict_types=1);

use Versolect\Content\OptionStrings;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Core\Plugin;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Domains\Strings\Services\StringRegistry;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Domains\Translation\Services\NewContentLanguage;
use Versolect\Frontend\LanguageLinks;
use Versolect\Frontend\LanguageSwitch;
use Versolect\Frontend\Switcher;

defined('ABSPATH') || exit;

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
     * Code of the language of a post or term, or null without one.
     *
     * @param string $type "post" for every post type, or "term".
     */
    function versolect_language_of(string $type, int $id): ?string
    {
        return Plugin::app()->container()->get(ContentTranslationService::class)->getLanguage($type, $id);
    }

    /**
     * Run code as if the page was in another language: queries, links, strings
     * and the locale follow.
     *
     * @template T
     * @param string|null   $language Null for all languages, as in the admin.
     * @param callable(): T $callback
     * @return T
     */
    function versolect_with_language(?string $language, callable $callback): mixed
    {
        return Plugin::app()->container()->get(LanguageSwitch::class)->within($language, $callback);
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
     * Create posts or terms in a language. They have it, and a slug that is
     * free in it, from the start.
     *
     * @template T
     * @param callable(): T $create For example fn () => wp_insert_post([...]).
     * @return T
     */
    function versolect_in_language(string $language, callable $create): mixed
    {
        $code = Plugin::app()->container()->get(LanguageManager::class)->get($language)->code;

        return Plugin::app()->container()->get(NewContentLanguage::class)->within($code, $create);
    }

    /**
     * Give a post or term a language.
     *
     * @param string $type "post" for every post type, or "term".
     * @throws DomainException If its type has no languages, the language does
     *                         not exist, or a translation already has it.
     */
    function versolect_set_language(int $id, string $language, string $type = 'post'): void
    {
        Plugin::app()->container()->get(ContentTranslationService::class)->setLanguage($type, $id, $language);
    }

    /**
     * Connect posts or terms as translations of each other. The first one is
     * the original. Translations in languages that are not named stay.
     *
     * @param array<string, int> $ids  Language code => object ID.
     * @param string             $type "post" for every post type, or "term".
     * @throws DomainException If they cannot be connected, for example because
     *                         one of them already has other translations.
     */
    function versolect_link_translations(array $ids, string $type = 'post'): void
    {
        $content = Plugin::app()->container()->get(ContentTranslationService::class);
        $first = (int) reset($ids);

        foreach ($ids as $language => $id) {
            if ($id === $first) {
                $content->setLanguage($type, $id, $language);
            } else {
                $content->link($type, $first, $id, $language);
            }
        }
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
