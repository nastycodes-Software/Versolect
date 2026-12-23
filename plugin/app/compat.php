<?php

/**
 * The public functions of Polylang and the old ones of WPML, answered by
 * Versolect. Loaded only while neither of these plugins is active.
 */

declare(strict_types=1);

// Themes call these functions, so their names are given.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound

use Versolect\Content\StoredStrings;
use Versolect\Core\Plugin;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Integrations\Compatibility\PolylangApi;
use Versolect\Integrations\Compatibility\WpmlApi;

defined('ABSPATH') || exit;

if (!function_exists('pll_current_language')) {
    /**
     * @internal
     */
    function versolect_pll(): PolylangApi
    {
        return Plugin::app()->container()->get(PolylangApi::class);
    }

    function pll_current_language(string $field = 'slug'): mixed
    {
        return versolect_pll()->language($field);
    }

    function pll_default_language(string $field = 'slug'): mixed
    {
        return versolect_pll()->defaultLanguage($field);
    }

    /**
     * @param array<string, mixed>|string $args
     * @return string|array<string, array<string, mixed>>
     */
    function pll_the_languages(array|string $args = []): string|array
    {
        $args = wp_parse_args($args, ['echo' => 1]);
        $result = versolect_pll()->switcher($args);

        if ($args['echo'] && is_string($result)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
            echo $result;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $args
     * @return list<mixed>
     */
    function pll_languages_list(array $args = []): array
    {
        return versolect_pll()->list($args);
    }

    function pll_home_url(string $lang = ''): string
    {
        return Plugin::app()->container()->get(Router::class)->home($lang === '' ? null : $lang);
    }

    /** @return int|false */
    function pll_get_post(mixed $post_id, mixed $lang = ''): int|false
    {
        return versolect_pll()->translation('post', (int) $post_id, versolect_pll_code($lang));
    }

    /** @return int|false */
    function pll_get_term(mixed $term_id, mixed $lang = ''): int|false
    {
        return versolect_pll()->translation('term', (int) $term_id, versolect_pll_code($lang));
    }

    /**
     * Languages are given as code or as language object.
     *
     * @internal
     */
    function versolect_pll_code(mixed $lang): string
    {
        return is_object($lang) ? (string) ($lang->slug ?? '') : (is_string($lang) ? $lang : '');
    }

    function pll_get_post_language(mixed $post_id, string $field = 'slug'): mixed
    {
        return versolect_pll()->language($field, versolect_language_of('post', (int) $post_id) ?? '');
    }

    function pll_get_term_language(mixed $term_id, string $field = 'slug'): mixed
    {
        return versolect_pll()->language($field, versolect_language_of('term', (int) $term_id) ?? '');
    }

    /** @return array<string, int> */
    function pll_get_post_translations(mixed $post_id): array
    {
        return versolect_pll()->translations('post', (int) $post_id);
    }

    /** @return array<string, int> */
    function pll_get_term_translations(mixed $term_id): array
    {
        return versolect_pll()->translations('term', (int) $term_id);
    }

    function pll_set_post_language(mixed $id, mixed $lang): bool
    {
        return versolect_pll()->setLanguage('post', (int) $id, versolect_pll_code($lang));
    }

    function pll_set_term_language(mixed $id, mixed $lang): bool
    {
        return versolect_pll()->setLanguage('term', (int) $id, versolect_pll_code($lang));
    }

    /**
     * @param array<string, int> $arr
     * @return array<string, int>
     */
    function pll_save_post_translations(array $arr): array
    {
        return versolect_pll()->saveTranslations('post', $arr);
    }

    /**
     * @param array<string, int> $arr
     * @return array<string, int>
     */
    function pll_save_term_translations(array $arr): array
    {
        return versolect_pll()->saveTranslations('term', $arr);
    }

    /**
     * @param array<string, mixed> $postarr Slashed, as for wp_insert_post().
     */
    function pll_insert_post(array $postarr, mixed $language): int|WP_Error
    {
        $translations = (array) ($postarr['translations'] ?? []);
        unset($postarr['translations'], $postarr['lang']);

        return versolect_pll()->insert(
            'post',
            versolect_pll_code($language),
            $translations,
            static fn (): int|WP_Error => wp_insert_post($postarr, true)
        );
    }

    /**
     * @param array<string, mixed> $postarr Slashed, as for wp_update_post().
     */
    function pll_update_post(array $postarr): int|WP_Error
    {
        $id = (int) ($postarr['ID'] ?? 0);
        $language = versolect_pll_code($postarr['lang'] ?? '');
        $translations = (array) ($postarr['translations'] ?? []);
        unset($postarr['translations'], $postarr['lang']);

        if ($language !== '') {
            pll_set_post_language($id, $language);
        }

        if ($translations !== []) {
            pll_save_post_translations([(string) pll_get_post_language($id) => $id] + $translations);
        }

        return wp_update_post($postarr, true);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, int|string>|WP_Error
     */
    function pll_insert_term(string $term, string $taxonomy, mixed $language, array $args = []): array|WP_Error
    {
        $translations = (array) ($args['translations'] ?? []);
        unset($args['translations'], $args['lang']);

        return versolect_pll()->insert(
            'term',
            versolect_pll_code($language),
            $translations,
            static fn (): array|WP_Error => wp_insert_term($term, $taxonomy, $args)
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, int|string>|WP_Error
     */
    function pll_update_term(int $term_id, array $args = []): array|WP_Error
    {
        $language = versolect_pll_code($args['lang'] ?? '');
        $translations = (array) ($args['translations'] ?? []);
        unset($args['translations'], $args['lang']);
        $term = get_term($term_id);

        if (!($term instanceof WP_Term)) {
            return new WP_Error('invalid_term', __('Not found.', 'versolect'));
        }

        if ($language !== '') {
            pll_set_term_language($term_id, $language);
        }

        if ($translations !== []) {
            pll_save_term_translations([(string) pll_get_term_language($term_id) => $term_id] + $translations);
        }

        return wp_update_term($term_id, $term->taxonomy, $args);
    }

    /**
     * @param array<string, mixed> $args
     */
    function pll_count_posts(mixed $lang, array $args = []): int
    {
        return versolect_pll()->countPosts(versolect_pll_code($lang), $args);
    }

    function pll_is_translated_post_type(string $post_type): bool
    {
        return versolect_pll()->isTranslated('post', $post_type);
    }

    function pll_is_translated_taxonomy(string $tax): bool
    {
        return versolect_pll()->isTranslated('term', $tax);
    }

    function pll_register_string(
        mixed $name,
        mixed $string,
        mixed $context = 'Polylang',
        mixed $multiline = false
    ): void {
        if (is_scalar($string)) {
            versolect_pll()->registerString((string) $name, (string) $string, (string) $context, (bool) $multiline);
        }
    }

    function pll__(mixed $string): mixed
    {
        return is_string($string) ? versolect_pll()->translateString($string) : $string;
    }

    function pll_translate_string(mixed $string, mixed $lang): mixed
    {
        return is_string($string) ? versolect_pll()->translateString($string, versolect_pll_code($lang)) : $string;
    }

    function pll_esc_html__(mixed $string): string
    {
        return esc_html((string) pll__($string));
    }

    function pll_esc_attr__(mixed $string): string
    {
        return esc_attr((string) pll__($string));
    }

    function pll_e(mixed $string): void
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- As in Polylang: use pll_esc_html_e() for text.
        echo pll__($string);
    }

    function pll_esc_html_e(mixed $string): void
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the function.
        echo pll_esc_html__($string);
    }

    function pll_esc_attr_e(mixed $string): void
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the function.
        echo pll_esc_attr__($string);
    }
}

if (!function_exists('icl_object_id')) {
    /**
     * @internal
     */
    function versolect_wpml(): WpmlApi
    {
        return Plugin::app()->container()->get(WpmlApi::class);
    }

    function icl_object_id(
        mixed $element_id,
        mixed $element_type = 'post',
        mixed $return_original_if_missing = false,
        mixed $ulanguage_code = null
    ): ?int {
        return versolect_wpml()->objectId($element_id, $element_type, $return_original_if_missing, $ulanguage_code);
    }

    function wpml_object_id_filter(
        mixed $id,
        mixed $type = 'post',
        mixed $return_original_if_missing = false,
        mixed $lang = null
    ): ?int {
        return versolect_wpml()->objectId($id, $type, $return_original_if_missing, $lang);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    function icl_get_languages(mixed $args = ''): array
    {
        return versolect_wpml()->activeLanguages($args);
    }

    function icl_get_home_url(): string
    {
        return pll_home_url();
    }

    function icl_get_current_language(): string
    {
        return versolect_wpml()->current();
    }

    function icl_get_default_language(): ?string
    {
        return Plugin::app()->container()->get(LanguageManager::class)->default()?->code;
    }

    function wpml_get_current_language(): string
    {
        return icl_get_current_language();
    }

    function wpml_get_default_language(): ?string
    {
        return icl_get_default_language();
    }

    /**
     * @return array<string, mixed>
     */
    function wpml_get_language_information(mixed $empty = null, mixed $post_id = null): array
    {
        return versolect_wpml()->postLanguage((int) ($post_id ?: get_the_ID()));
    }

    function icl_register_string(mixed $context, mixed $name, mixed $string): void
    {
        do_action('wpml_register_single_string', $context, $name, $string);
    }

    function icl_unregister_string(string $context, string $name): void
    {
        Plugin::app()->container()->get(StoredStrings::class)->remove($context, $name);
    }

    function icl_t(
        mixed $context,
        mixed $name,
        mixed $string = '',
        mixed &$has_translation = null,
        mixed $bool = false,
        mixed $lang = null
    ): mixed {
        $translation = versolect_wpml()->translateString($string, $context, $name, $lang);
        $has_translation = $translation !== $string;

        return $translation;
    }

    function icl_translate(
        mixed $context,
        mixed $name,
        mixed $string = '',
        mixed $bool = false,
        mixed &$has_translation = null,
        mixed $lang = null
    ): mixed {
        return icl_t($context, $name, $string, $has_translation, $bool, $lang);
    }
}
