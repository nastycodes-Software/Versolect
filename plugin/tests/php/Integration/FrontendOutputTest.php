<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Frontend\Hreflang;

final class FrontendOutputTest extends IntegrationTestCase
{
    public function test_hreflang_lists_existing_translations_only(): void
    {
        $ids = $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber-uns', 'fr' => 'vl-a-propos']);
        wp_update_post(['ID' => $ids['fr'], 'post_status' => 'draft']);
        $home = $this->home();

        $this->visit('/de/vl-ueber-uns/');
        $this->assertSame([
            'en' => "{$home}/vl-about/",
            'de' => "{$home}/de/vl-ueber-uns/",
            'x-default' => "{$home}/vl-about/",
        ], $this->hreflang());

        $head = $this->head();
        $this->assertSame(1, substr_count($head, 'rel="canonical"'));
        $this->assertSame(3, substr_count($head, 'hreflang='));

        $this->visit('/de/');
        $this->assertSame(['de', 'en', 'x-default'], $this->sortedKeys());

        $this->languages->update($this->languages->findByCode('de')->id, ['isEnabled' => false]);
        $this->visit('/vl-about/');
        $this->assertSame([], $this->hreflang(), 'a disabled language is not advertised');
    }

    public function test_page_without_translation_has_no_hreflang(): void
    {
        $this->translated(['en' => 'vl-lonely']);
        $this->visit('/vl-lonely/');

        $this->assertSame([], $this->hreflang());
        $this->assertStringNotContainsString('hreflang=', $this->head());
    }

    public function test_sitemaps_cover_all_languages(): void
    {
        if (!wp_sitemaps_get_server()->sitemaps_enabled()) {
            self::markTestSkipped('A plugin replaces the sitemaps of WordPress.');
        }

        $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber-uns']);
        $this->visit('/');
        $server = wp_sitemaps_get_server();
        $posts = array_column($server->registry->get_provider('posts')->get_url_list(1, 'post'), 'loc');

        $this->assertContains($this->home() . '/vl-about/', $posts);
        $this->assertContains($this->home() . '/de/vl-ueber-uns/', $posts);
        $this->assertContains(
            $this->home() . '/de/',
            array_column($server->registry->get_provider('languages')->get_url_list(1), 'loc')
        );
    }

    /** @return array<string, string> */
    private function hreflang(): array
    {
        return Plugin::app()->container()->get(Hreflang::class)->links();
    }

    /** @return list<string> */
    private function sortedKeys(): array
    {
        $keys = array_keys($this->hreflang());
        sort($keys);

        return $keys;
    }

    private function head(): string
    {
        ob_start();
        do_action('wp_head');

        return (string) ob_get_clean();
    }
}
