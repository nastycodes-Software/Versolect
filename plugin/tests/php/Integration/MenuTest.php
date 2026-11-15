<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Frontend\Menus;

final class MenuTest extends IntegrationTestCase
{
    public function test_one_classic_menu_for_all_languages(): void
    {
        $pages = $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber'], ['post_type' => 'page']);
        $only = $this->post(['post_type' => 'page', 'post_name' => 'vl-only', 'post_title' => 'Only']);
        $term = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $german = $this->content->createTranslation('term', $term, 'de');
        wp_update_term($german, 'category', ['name' => 'Vl Neues', 'slug' => 'vl-neues']);
        $menu = $this->menu('Main', [
            ['menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $pages['en'], 'menu-item-title' => 'Us'],
            ['menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $only],
            ['menu-item-type' => 'taxonomy', 'menu-item-object' => 'category', 'menu-item-object-id' => $term],
            ['menu-item-type' => 'custom', 'menu-item-title' => 'Home', 'menu-item-url' => $this->home() . '/'],
            ['menu-item-type' => 'custom', 'menu-item-title' => 'Shop', 'menu-item-url' => 'https://other.test/'],
        ]);
        $links = static fn (): array => wp_list_pluck((array) wp_get_nav_menu_items($menu), 'url', 'title');

        $this->visit('/');
        $this->assertSame($this->home() . '/vl-about/', $links()['Us']);

        $this->visit('/de/vl-ueber/');
        $this->assertSame([
            'vl-ueber' => $this->home() . '/de/vl-ueber/',
            'Only' => $this->home() . '/vl-only/',
            'Vl Neues' => $this->home() . '/de/category/vl-neues/',
            'Home' => $this->home() . '/de/',
            'Shop' => 'https://other.test/',
        ], $links());
        $this->assertStringContainsString(
            'current-menu-item',
            (string) wp_nav_menu(['menu' => $menu, 'echo' => false])
        );
    }

    public function test_a_language_can_have_its_own_menu(): void
    {
        $english = $this->menu('English', []);
        $german = $this->menu('German', []);
        set_theme_mod('nav_menu_locations', ['primary' => $english, 'primary___de' => $german, 'primary___fr' => 0]);

        foreach (['/' => $english, '/de/' => $german, '/fr/' => $english] as $path => $menu) {
            $this->visit($path);
            $this->assertSame($menu, get_nav_menu_locations()['primary'], $path);
        }
    }

    public function test_menu_locations_are_offered_per_language(): void
    {
        register_nav_menu('vl_main', 'Main');
        set_current_screen('nav-menus');
        Plugin::app()->container()->get(Menus::class)->registerLocations();
        $locations = get_registered_nav_menus();
        unset($GLOBALS['current_screen']);

        foreach (['vl_main', 'vl_main___de', 'vl_main___fr'] as $location) {
            unregister_nav_menu($location);
        }

        $this->assertSame('Main (Deutsch)', $locations['vl_main___de']);
        $this->assertArrayNotHasKey('vl_main___en', $locations);
    }

    public function test_navigation_block_leads_to_translations(): void
    {
        $pages = $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber'], ['post_type' => 'page']);
        $link = static fn (int $id, string $label): string => sprintf(
            '<!-- wp:navigation-link {"label":"%s","type":"page","id":%d,"url":"x","kind":"post-type"} /-->',
            $label,
            $id
        );
        $menu = $this->post(['post_type' => 'wp_navigation', 'post_content' => $link($pages['en'], 'Us')
            . '<!-- wp:navigation-submenu {"label":"More","url":"/","kind":"custom"} -->'
            . $link($pages['en'], 'Nested') . '<!-- /wp:navigation-submenu -->']);
        $render = static fn (): string => do_blocks("<!-- wp:navigation {\"ref\":{$menu}} /-->");

        $this->visit('/de/vl-ueber/');
        $html = $render();
        $this->assertSame(2, substr_count($html, "href=\"{$this->home()}/de/vl-ueber/\""));
        $this->assertStringContainsString("href=\"{$this->home()}/de/\"", $html);
        $this->assertStringNotContainsString('Us<', $html);
        $this->assertStringContainsString('current-menu-item', $html);

        $this->visit('/');
        $this->assertStringContainsString('Us<', $render());
    }

    public function test_a_translated_navigation_and_pattern_replace_the_original(): void
    {
        $this->settings(['enabledPostTypes' => ['post', 'page', 'wp_navigation', 'wp_block']]);
        $menus = $this->translated(['en' => 'vl-menu', 'de' => 'vl-menue'], ['post_type' => 'wp_navigation']);
        $patterns = $this->translated(['en' => 'vl-hint', 'de' => 'vl-hinweis'], ['post_type' => 'wp_block']);

        foreach (['en' => 'EN', 'de' => 'DE'] as $code => $text) {
            wp_update_post(['ID' => $menus[$code], 'post_content' => "<!-- wp:navigation-link {\"label\":\"Menu {$text}\",\"url\":\"/x\"} /-->"]);
            wp_update_post(['ID' => $patterns[$code], 'post_content' => "<p>Pattern {$text}</p>"]);
        }

        foreach (['/' => 'EN', '/de/' => 'DE', '/fr/' => 'EN'] as $path => $text) {
            $this->visit($path);
            $this->assertStringContainsString("Menu {$text}", do_blocks("<!-- wp:navigation {\"ref\":{$menus['en']}} /-->"));
            $this->assertStringContainsString("Pattern {$text}", do_blocks(
                "<!-- wp:group --><div><!-- wp:block {\"ref\":{$patterns['en']}} /--></div><!-- /wp:group -->"
            ));
        }

        // Without a chosen menu WordPress shows the newest one.
        $this->visit('/');
        $this->assertSame($menus['en'], \WP_Navigation_Fallback::get_fallback()->ID);
        $this->visit('/de/');
        $this->assertSame($menus['de'], \WP_Navigation_Fallback::get_fallback()->ID);
        $this->visit('/fr/');
        $this->assertInstanceOf(\WP_Post::class, \WP_Navigation_Fallback::get_fallback());
    }

    public function test_a_post_list_in_a_template_uses_the_translated_category(): void
    {
        $term = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $german = $this->content->createTranslation('term', $term, 'de');
        $this->translated(['en' => 'vl-one', 'de' => 'vl-eins']);
        $post = $this->translated(['de' => 'vl-zwei'], ['post_category' => [$german]])['de'];

        $this->visit('/de/');
        $html = do_blocks('<!-- wp:query {"query":{"postType":"post","perPage":5,"taxQuery":{"include":{"category":['
            . $term . ']}}}} --><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --><!-- /wp:query -->');
        $this->assertStringContainsString(get_the_title($post), $html);
        $this->assertStringNotContainsString('vl-eins', $html);
    }

    /** @param list<array<string, mixed>> $items */
    private function menu(string $name, array $items): int
    {
        $menu = wp_create_nav_menu('Vl ' . $name);
        self::assertIsInt($menu);

        foreach ($items as $item) {
            self::assertIsInt(wp_update_nav_menu_item($menu, 0, $item + ['menu-item-status' => 'publish']));
        }

        return $menu;
    }
}
