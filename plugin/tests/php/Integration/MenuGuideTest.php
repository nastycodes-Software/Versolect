<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Tests\Support\Documentation;

/**
 * Runs the examples of docs/MENUS.md.
 */
final class MenuGuideTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        set_theme_mod('nav_menu_locations', []);

        if (!function_exists('mytheme_create_menu')) {
            foreach (Documentation::examples(Documentation::all()['docs/MENUS.md']) as $code) {
                // The other examples only call functions of WordPress.
                if (str_contains($code, 'function mytheme_')) {
                    eval($code);
                }
            }
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        remove_action('after_switch_theme', 'mytheme_create_main_menu');
        remove_action('versolect_register_strings', 'mytheme_register_menu_labels');
        remove_filter('nav_menu_item_title', 'mytheme_translate_menu_label');
    }

    public function test_one_menu_for_all_languages(): void
    {
        foreach (get_posts(['post_type' => 'page', 'name' => 'about', 'lang' => '']) as $page) {
            wp_delete_post($page->ID, true);
        }

        $pages = $this->translated(['en' => 'about', 'de' => 'ueber'], ['post_type' => 'page']);
        $sub = $this->translated(['en' => 'vl-team', 'de' => 'vl-leute'], ['post_type' => 'page']);
        mytheme_create_main_menu();
        mytheme_create_main_menu();
        $menu = get_nav_menu_locations()['primary'];
        mytheme_add_submenu($menu, $sub['en']);

        $this->visit('/de/ueber/');
        $html = $this->menu();
        $this->assertSame($pages['de'], versolect_translation($pages['en']));
        $this->assertStringContainsString("href=\"{$this->home()}/de/ueber/\" aria-current=\"page\">ueber<", $html);
        $this->assertStringContainsString("href=\"{$this->home()}/de/\">Home<", $html);
        $this->assertMatchesRegularExpression('#Company</a>\s*<ul class="sub-menu">\s*<li[^>]*><a href="[^"]*/de/vl-leute/"#', $html);
        $this->assertStringContainsString("<a href=\"{$this->home()}/de/ueber/\">ueber</a>", mytheme_menu_links('primary'));
    }

    public function test_labels_of_custom_links(): void
    {
        add_action('versolect_register_strings', 'mytheme_register_menu_labels');
        add_filter('nav_menu_item_title', 'mytheme_translate_menu_label', 10, 2);
        mytheme_create_main_menu();
        $strings = Plugin::app()->container()->get(StringManager::class);
        $labels = array_column(array_filter($strings->all(), static fn (array $string): bool => $string['context'] === 'Menu'), 'key', 'value');
        $strings->save($labels['Home'], 'de', 'Startseite');

        $this->visit('/de/');
        $this->assertStringContainsString('>Startseite<', $this->menu());
        $this->visit('/');
        $this->assertStringContainsString('>Home<', $this->menu());
    }

    public function test_one_menu_per_language_with_a_switcher(): void
    {
        $about = $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber'], ['post_type' => 'page']);
        $jobs = $this->translated(['de' => 'vl-jobs'], ['post_type' => 'page']);
        mytheme_create_menus_per_language($about['en'], $jobs['de']);
        mytheme_add_switcher(get_nav_menu_locations()['primary']);

        $this->visit('/');
        $this->assertStringNotContainsString('vl-jobs', $this->menu());
        $this->assertSame(3, substr_count($this->menu(), 'versolect-menu-item'));
        $this->visit('/fr/');
        $this->assertStringContainsString('vl-about', $this->menu());
        $this->visit('/de/');
        $this->assertStringContainsString('/de/vl-jobs/', $this->menu());
        $this->assertStringContainsString('/de/vl-ueber/', $this->menu());
    }

    public function test_navigation_block_per_language(): void
    {
        $this->settings(['enabledPostTypes' => ['post', 'page', 'wp_navigation']]);
        mytheme_create_navigation();
        $menu = get_posts(['post_type' => 'wp_navigation', 'title' => 'Main menu (en)', 'lang' => 'en'])[0]->ID;

        foreach (['/' => 'Contact', '/de/' => 'Kontakt'] as $path => $label) {
            $this->visit($path);
            $this->assertStringContainsString(">{$label}<", do_blocks("<!-- wp:navigation {\"ref\":{$menu}} /-->"));
        }
    }

    private function menu(): string
    {
        return (string) wp_nav_menu(['theme_location' => 'primary', 'fallback_cb' => false, 'echo' => false]);
    }
}
