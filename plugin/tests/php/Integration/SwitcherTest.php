<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Frontend\SwitcherMenuItem;

final class SwitcherTest extends IntegrationTestCase
{
    public function test_switcher_links_and_fallbacks(): void
    {
        $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber-uns']);
        $this->visit('/de/vl-ueber-uns/');
        $home = $this->home();

        $html = versolect_switcher();
        $this->assertStringContainsString("href=\"{$home}/vl-about/\" lang=\"en\"", $html);
        $this->assertStringContainsString('lang="de" hreflang="de" aria-current="true"', $html);
        $this->assertStringContainsString("href=\"{$home}/fr/\"", $html, 'falls back to the home page');

        $this->assertStringNotContainsString('lang="fr"', versolect_switcher(['hide_untranslated' => true]));
        $this->assertStringNotContainsString('lang="de"', versolect_switcher(['hide_current' => true]));
        $this->assertStringContainsString(
            '<details><summary><span>Deutsch</span></summary>',
            do_shortcode('[versolect_switcher variant="dropdown"]')
        );
        $this->assertStringContainsString(
            'is-floating',
            do_blocks('<!-- wp:versolect/language-switcher {"variant":"floating"} /-->')
        );
        $this->assertSame('de', versolect_current_language());
    }

    public function test_switcher_in_classic_menus(): void
    {
        $menu = wp_create_nav_menu('vl-test-menu');
        wp_update_nav_menu_item($menu, 0, [
            'menu-item-title' => 'Switcher',
            'menu-item-url' => SwitcherMenuItem::URL,
            'menu-item-status' => 'publish',
        ]);
        $this->visit('/de/');

        $html = (string) wp_nav_menu(['menu' => $menu, 'echo' => false]);

        $this->assertSame(3, substr_count($html, '<li'));
        $this->assertStringContainsString('href="' . $this->home() . '/fr/"', $html);
        $this->assertStringNotContainsString(SwitcherMenuItem::URL, $html);
    }

    public function test_block_preview_in_the_editor(): void
    {
        $this->actAs('editor');
        $request = new \WP_REST_Request('GET', '/wp/v2/block-renderer/versolect/language-switcher');
        $request->set_param('context', 'edit');
        $request->set_param('attributes', ['variant' => 'dropdown', 'showFlags' => false]);
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());
        $this->assertStringContainsString('<summary><span>English</span></summary>', $response->get_data()['rendered']);
        $this->assertNull(versolect_current_language());
    }

    public function test_php_functions(): void
    {
        $ids = $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber-uns']);
        $this->visit('/de/vl-ueber-uns/');

        $this->assertSame(['en', 'de', 'fr'], array_keys(versolect_languages()));
        $this->assertSame($ids, versolect_translations($ids['de']));
        $this->assertSame($ids['de'], versolect_translation($ids['en']));
        $this->assertNull(versolect_translation($ids['en'], 'fr'));
        $this->assertSame($this->home() . '/vl-about/', versolect_alternates()['en']);
    }
}
