<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Content\StoredStrings;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\Integrations\Compatibility\WpmlConfig;

/**
 * Code written for Polylang and WPML.
 */
final class CompatibilityTest extends PluginTestCase
{
    protected function tearDown(): void
    {
        // They would be stored when the process ends, after the rollback.
        icl_unregister_string('My theme', 'Footer');
        icl_unregister_string('my-plugin', 'greeting');
        parent::tearDown();
    }

    public function test_languages_of_polylang(): void
    {
        $this->assertSame('en', pll_default_language());
        $this->assertSame('en_US', pll_default_language('locale'));
        $this->assertSame(['en', 'de', 'fr'], pll_languages_list());
        $this->assertSame(['English', 'Deutsch', 'Français'], pll_languages_list(['fields' => 'name']));
        $this->assertSame('de', pll_languages_list(['fields' => ''])[1]->slug);
        // As in Polylang there is no current language in the admin.
        $this->assertFalse(pll_current_language());

        $this->visit('/de/');
        $this->assertSame('de', pll_current_language());
        $this->assertSame('de_DE', pll_current_language('locale'));
        $this->assertSame('Deutsch', pll_current_language(\OBJECT)->name);
        $this->assertSame($this->home() . '/fr/', pll_home_url('fr'));
        $this->assertSame($this->home() . '/de/', pll_home_url());
    }

    public function test_translations_of_polylang(): void
    {
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);

        $this->assertSame($ids['de'], pll_get_post($ids['en'], 'de'));
        $this->assertSame($ids['de'], pll_get_post($ids['en'], pll_languages_list(['fields' => ''])[1]));
        $this->assertSame(0, pll_get_post($ids['en'], 'fr'));
        $this->assertSame('de', pll_get_post_language($ids['de']));
        $this->assertEqualsCanonicalizing($ids, pll_get_post_translations($ids['de']));
        $this->visit('/de/');
        $this->assertSame($ids['de'], pll_get_post($ids['en']));
        $this->assertFalse(pll_get_post(PHP_INT_MAX, 'de'));
    }

    public function test_polylang_saves_languages_and_groups(): void
    {
        $a = $this->post(['post_title' => 'A']);
        $b = $this->post(['post_title' => 'B']);
        $c = $this->post(['post_title' => 'C']);
        $this->assertTrue(pll_set_post_language($a, 'en'));
        $this->assertFalse(pll_set_post_language($a, 'xx'));
        $this->assertEquals(['en' => $a, 'de' => $b], pll_save_post_translations(['en' => $a, 'de' => $b]));
        $this->assertSame('de', versolect_language_of('post', $b));

        // Another post takes the place, and what is left out leaves the group.
        $this->assertEquals(['en' => $a, 'fr' => $c], pll_save_post_translations(['en' => $a, 'fr' => $c]));
        $this->assertEquals(['de' => $b], pll_get_post_translations($b));
    }

    public function test_polylang_inserts_content(): void
    {
        $en = pll_insert_post(['post_title' => 'New', 'post_status' => 'publish'], 'en');
        $de = pll_insert_post(['post_title' => 'Neu', 'post_status' => 'publish', 'translations' => ['en' => $en]], 'de');
        $this->assertEquals(['en' => $en, 'de' => $de], pll_get_post_translations($en));
        $this->assertWPError(pll_insert_post(['post_title' => 'X'], 'xx'));

        $term = pll_insert_term('Vl Rot', 'category', 'de');
        $this->assertSame('de', pll_get_term_language($term['term_id']));
        $this->assertSame(1, pll_count_posts('de', ['post__in' => [$de]]));
        $this->assertTrue(pll_is_translated_post_type('post'));
        $this->assertFalse(pll_is_translated_post_type('nonsense'));
    }

    public function test_switcher_of_polylang(): void
    {
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $this->visit('/de/vl-b/');
        $items = pll_the_languages(['raw' => 1, 'hide_if_empty' => 0]);

        $this->assertSame(['en', 'de', 'fr'], array_keys($items));
        $this->assertSame(get_permalink($ids['en']), $items['en']['url']);
        $this->assertTrue($items['de']['current_lang']);
        $this->assertTrue($items['fr']['no_translation']);
        $this->assertContains('current-lang', $items['de']['classes']);

        $html = pll_the_languages(['echo' => 0, 'hide_if_no_translation' => 1]);
        $this->assertSame(2, substr_count($html, '<li '));
        $this->assertStringContainsString('hreflang="de-DE"', $html);
        $this->assertStringContainsString('<select', pll_the_languages(['echo' => 0, 'dropdown' => 1]));
    }

    public function test_strings_of_both_plugins(): void
    {
        pll_register_string('Footer', 'Made with care', 'My theme');
        do_action('wpml_register_single_string', 'my-plugin', 'greeting', 'Good day');
        $this->saveString('My theme', 'Footer', 'Mit Sorgfalt gemacht');
        $this->saveString('my-plugin', 'greeting', 'Guten Tag');

        $this->assertSame('Made with care', pll__('Made with care'));
        $this->assertSame('Mit Sorgfalt gemacht', pll_translate_string('Made with care', 'de'));
        $this->visit('/de/');
        $this->assertSame('Mit Sorgfalt gemacht', pll__('Made with care'));
        $this->assertSame('Unknown', pll__('Unknown'));
        $this->assertSame('Guten Tag', apply_filters('wpml_translate_single_string', 'Good day', 'my-plugin', 'greeting'));
        $this->assertSame('Guten Tag', icl_t('my-plugin', 'greeting', 'Good day', $has));
        $this->assertTrue($has);
        $this->assertSame(
            'Good day',
            apply_filters('wpml_translate_single_string', 'Good day', 'my-plugin', 'greeting', 'en')
        );
    }

    public function test_strings_are_remembered_for_the_list(): void
    {
        pll_register_string('Footer', 'Made with care', 'My theme');
        $stored = $this->get(StoredStrings::class);
        $stored->save();
        $option = get_option(StoredStrings::OPTION);
        $this->assertContains('Made with care', array_column($option, 'value'));

        icl_unregister_string('My theme', 'Footer');
        $this->assertNotContains('Made with care', array_column(get_option(StoredStrings::OPTION), 'value'));
    }

    public function test_objects_of_wpml(): void
    {
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);

        $this->assertSame($ids['de'], apply_filters('wpml_object_id', $ids['en'], 'post', false, 'de'));
        $this->assertNull(apply_filters('wpml_object_id', $ids['en'], 'post', false, 'fr'));
        $this->assertSame($ids['en'], apply_filters('wpml_object_id', $ids['en'], 'post', true, 'fr'));
        $this->assertSame($ids['de'], icl_object_id($ids['en'], 'post', false, 'de'));

        $term = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $this->content->setLanguage('term', $term, 'en');
        $german = $this->content->createTranslation('term', $term, 'de');
        $this->assertSame($german, apply_filters('wpml_object_id', $term, 'category', false, 'de'));

        $trid = apply_filters('wpml_element_trid', null, $ids['en'], 'post_post');
        $this->assertIsInt($trid);
        $elements = apply_filters('wpml_get_element_translations', null, $trid, 'post_post');
        $this->assertSame($ids['de'], $elements['de']->element_id);
        $this->assertSame('1', $elements['en']->original);
        $this->assertSame('en', $elements['de']->source_language_code);

        $french = $this->post(['post_title' => 'Vl C']);
        do_action('wpml_set_element_language_details', [
            'element_id' => $french, 'element_type' => 'post_post', 'trid' => $trid, 'language_code' => 'fr',
        ]);
        $this->assertSame($french, icl_object_id($ids['en'], 'post', false, 'fr'));
    }

    public function test_wpml_switches_the_language(): void
    {
        $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $this->visit('/de/');
        $this->assertSame('de', apply_filters('wpml_current_language', null));
        do_action('wpml_switch_language', 'fr');
        $this->assertSame('fr', apply_filters('wpml_current_language', null));
        do_action('wpml_switch_language', 'all');
        $this->assertSame('all', apply_filters('wpml_current_language', null));
        do_action('wpml_switch_language', null);
        $this->assertSame('de', apply_filters('wpml_current_language', null));
        $this->assertSame(['en', 'de', 'fr'], array_keys(apply_filters('wpml_active_languages', null)));
        $this->assertArrayNotHasKey('missing', array_filter(
            apply_filters('wpml_active_languages', null, ['skip_missing' => 1]),
            static fn (array $language): bool => $language['missing'] === 1 && !$language['active']
        ));
    }

    public function test_code_in_another_language(): void
    {
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $locale = determine_locale();
        $seen = versolect_with_language('de', fn (): array => [
            versolect_current_language(),
            array_map('intval', get_posts(['post_name__in' => ['vl-a', 'vl-b'], 'fields' => 'ids', 'suppress_filters' => false])),
            versolect_with_language('fr', static fn (): ?string => versolect_current_language()),
            versolect_with_language(null, static fn (): ?string => versolect_current_language()),
            versolect_current_language(),
        ]);

        $this->assertSame(['de', [$ids['de']], 'fr', null, 'de'], $seen);
        $this->assertNull(versolect_current_language());
        $this->assertSame($locale, determine_locale());

        try {
            versolect_with_language('de', static fn () => throw new \RuntimeException('x'));
        } catch (\RuntimeException) {
            $this->assertNull(versolect_current_language());
        }
    }

    public function test_config_files_of_plugins(): void
    {
        $file = (string) tempnam(get_temp_dir(), 'vl');
        file_put_contents($file, '<wpml-config>
            <custom-types><custom-type translate="1">vl_book</custom-type></custom-types>
            <custom-fields>
                <custom-field action="translate">_book_sub</custom-field>
                <custom-field action="copy">_book_price</custom-field>
                <custom-field action="ignore">_book_views</custom-field>
            </custom-fields>
            <admin-texts><key name="vl_test_option"><key name="foot"/></key></admin-texts>
        </wpml-config>');
        register_post_type('vl_book', ['public' => true]);
        update_option('vl_test_option', ['foot' => 'Bye', 'color' => 'red']);
        add_filter('versolect_wpml_config_files', static fn (): array => [$file]);

        try {
            $this->get(WpmlConfig::class)->register($this->get(WordPressContextInterface::class));
            $settings = $this->get(SettingsManager::class);
            $this->assertContains('vl_book', $settings->get()->enabledPostTypes);
            $this->assertTrue($settings->isRequired('post', 'vl_book'));
            // The user's own choice is stored without it.
            $this->assertNotContains('vl_book', get_option('versolect_settings')['enabledPostTypes'] ?? []);

            $id = $this->post(['post_type' => 'vl_book']);
            update_post_meta($id, '_book_sub', 'Subtitle');
            update_post_meta($id, '_book_price', '5');
            update_post_meta($id, '_book_views', '99');
            $this->content->setLanguage('post', $id, 'en');
            $de = $this->content->createTranslation('post', $id, 'de');
            $this->assertSame(['Subtitle', '5', ''], [
                get_post_meta($de, '_book_sub', true),
                get_post_meta($de, '_book_price', true),
                get_post_meta($de, '_book_views', true),
            ]);

            $this->saveString('vl_test_option', 'vl_test_option.foot', 'Tschüss');
            $this->visit('/de/');
            $this->assertSame(['foot' => 'Tschüss', 'color' => 'red'], get_option('vl_test_option'));
        } finally {
            unlink($file);
            unregister_post_type('vl_book');
            add_filter('versolect_wpml_config_files', '__return_empty_array', 20);
            $this->get(WpmlConfig::class)->register($this->get(WordPressContextInterface::class));
        }
    }

    public function test_background_requests_follow_their_page(): void
    {
        $_SERVER['HTTP_REFERER'] = $this->home() . '/de/laden/';
        $this->visit('/vl-anything');
        $router = $this->get(Router::class);
        $this->assertSame('en', $router->current());
        add_filter('versolect_follow_referer', '__return_true');
        $router->reset();
        $this->assertSame('de', $router->current());
        $_SERVER['HTTP_REFERER'] = 'https://evil.example/fr/';
        $router->reset();
        $this->assertSame('en', $router->current());
    }

    public function test_hooks_of_polylang(): void
    {
        $ids = $this->translated(['en' => 'vl-a']);
        update_post_meta($ids['en'], 'vl_public', 'x');
        update_post_meta($ids['en'], 'vl_ref', 'original');
        add_filter('pll_copy_post_metas', static fn (array $keys): array => array_diff($keys, ['vl_public']));
        add_filter('pll_translate_post_meta', static fn (mixed $value, string $key, string $lang): mixed
            => $key === 'vl_ref' ? "for {$lang}" : $value, 10, 3);
        $de = $this->content->createTranslation('post', $ids['en'], 'de');

        $this->assertSame('', get_post_meta($de, 'vl_public', true));
        $this->assertSame('for de', get_post_meta($de, 'vl_ref', true));
    }

    private function assertWPError(mixed $value): void
    {
        $this->assertInstanceOf(\WP_Error::class, $value);
    }
}
