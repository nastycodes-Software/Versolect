<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Frontend\LanguageLinks;

final class RoutingTest extends IntegrationTestCase
{
    public function test_prefix_url_shows_the_translation_in_its_locale(): void
    {
        $ids = $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber-uns'], ['post_type' => 'page']);

        $this->assertNull($this->visit('/de/vl-ueber-uns/'));
        $this->assertSame($ids['de'], get_queried_object_id());
        $this->assertSame('de_DE', get_locale());
        $this->assertSame('/de/vl-ueber-uns/', $_SERVER['REQUEST_URI'], 'others see the real URL');
        $this->assertSame($this->home() . '/de/vl-ueber-uns/', get_permalink($ids['de']));
        $this->assertSame($this->home() . '/vl-about/', get_permalink($ids['en']));
        $this->assertSame($this->home() . '/de/vl-ueber-uns/', wp_get_canonical_url());

        $this->assertNull($this->visit('/vl-about/'));
        $this->assertSame('en_US', get_locale());
    }

    public function test_every_page_has_one_address(): void
    {
        $ids = $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber-uns']);
        $home = $this->home();

        $this->assertSame(['url' => "{$home}/de/vl-ueber-uns/", 'status' => 301], $this->visit('/vl-ueber-uns/'));
        $this->assertSame(['url' => "{$home}/vl-about/?a=1", 'status' => 301], $this->visit('/de/vl-about/?a=1'));
        $this->assertSame(['url' => "{$home}/vl-about/", 'status' => 301], $this->visit('/en/vl-about/'));
        $this->assertNull($this->visit('/de/'));
        $this->assertNull($this->visit('/de/vl-missing-page/'));
        $this->assertTrue(is_404());

        $this->settings(['hideDefaultPrefix' => false]);
        $this->assertSame(['url' => "{$home}/en/vl-about/", 'status' => 301], $this->visit('/vl-about/'));
        $this->assertSame(['url' => "{$home}/en/", 'status' => 302], $this->visit('/'));
        $this->assertSame("{$home}/en/vl-about/", get_permalink($ids['en']));
    }

    public function test_translated_static_front_page(): void
    {
        $front = $this->translated(['en' => 'vl-start', 'de' => 'vl-startseite'], ['post_type' => 'page']);
        $blog = $this->translated(['en' => 'vl-blog', 'de' => 'vl-beitraege'], ['post_type' => 'page']);
        update_option('show_on_front', 'page');
        update_option('page_on_front', $front['en']);
        update_option('page_for_posts', $blog['en']);

        $this->assertNull($this->visit('/de/'));
        $this->assertTrue(is_front_page());
        $this->assertSame($front['de'], get_queried_object_id());
        $this->assertSame($this->home() . '/', get_permalink($front['en']));
        $this->assertSame($this->home() . '/de/', get_permalink($front['de']));

        $this->assertNull($this->visit('/de/vl-beitraege/'));
        $this->assertTrue(is_home());

        // No French front page: do not show the English one under /fr/.
        $this->assertSame(['url' => $this->home() . '/', 'status' => 302], $this->visit('/fr/'));
    }

    public function test_query_parameter_urls(): void
    {
        $this->settings(['urlMode' => 'query']);
        $ids = $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber-uns']);
        $url = $this->home() . '/vl-ueber-uns/?lang=de';

        $this->assertSame($url, get_permalink($ids['de']));
        $this->assertNull($this->visit('/vl-ueber-uns/?lang=de'));
        $this->assertSame($ids['de'], get_queried_object_id());
        $this->assertSame(['url' => $url, 'status' => 301], $this->visit('/vl-ueber-uns/'));
        $this->visit('/?lang=de');
        $this->assertSame($this->home() . '/vl-ueber-uns/feed/?lang=de', get_post_comments_feed_link($ids['de']));
        $this->assertStringContainsString('name="lang" value="de"', get_search_form(['echo' => false]));
    }

    public function test_domains_and_forged_host_headers(): void
    {
        $this->settings(['urlMode' => 'domain', 'domainMap' => ['de' => 'https://vl-beispiel.test/']]);
        $ids = $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber-uns']);

        $this->assertNull($this->visit('/vl-ueber-uns/', 'vl-beispiel.test'));
        $this->assertSame('de_DE', get_locale());
        $this->assertStringEndsWith('//vl-beispiel.test/vl-ueber-uns/', get_permalink($ids['de']));
        $this->assertStringContainsString('//vl-beispiel.test/', content_url('x.css'));
        $this->assertStringContainsString('//vl-beispiel.test/', home_url('/x'));
        $this->assertStringNotContainsString('vl-beispiel.test', get_permalink($ids['en']));

        $redirect = $this->visit('/vl-about/', 'vl-beispiel.test');
        $this->assertStringNotContainsString('vl-beispiel.test', $redirect['url'] ?? 'vl-beispiel.test');

        $this->assertNull($this->visit('/vl-about/', 'evil.test'));
        $this->assertStringNotContainsString('evil.test', implode(' ', $this->alternates()));
    }

    public function test_address_is_read_without_the_slashes_of_wordpress(): void
    {
        $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber-uns'], ['post_type' => 'page']);
        $path = "/de/vl-ueber-uns/?q=it's%20%C3%BC";

        $this->visit(wp_slash($path));

        $this->assertSame($this->home() . $path, Plugin::app()->container()->get(Router::class)->requestUrl());
        $this->assertSame(wp_slash($path), $_SERVER['REQUEST_URI'], 'others see what WordPress has put there');
    }

    public function test_browser_language_only_for_first_visits_of_the_home_page(): void
    {
        $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber-uns']);
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de-AT,de;q=0.9';
        $german = ['url' => $this->home() . '/de/', 'status' => 302];

        $this->assertNull($this->visit('/'), 'off by default');

        $this->settings(['detectBrowserLanguage' => true]);
        $this->assertSame($german, $this->visit('/'));
        $this->assertNull($this->visit('/vl-about/'));

        $_SERVER['HTTP_REFERER'] = $this->home() . '/de/';
        $this->assertNull($this->visit('/'), 'chosen in the switcher');
        unset($_SERVER['HTTP_REFERER']);

        // There is nothing in French.
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'fr';
        $this->assertNull($this->visit('/'));
    }

    public function test_rest_language_parameter(): void
    {
        $ids = $this->translated(['en' => 'vl-about', 'de' => 'vl-ueber-uns']);
        $request = new \WP_REST_Request('GET', '/wp/v2/posts');
        $listed = static fn (): array => array_column((array) rest_do_request($request)->get_data(), 'id');

        // The editor sees everything.
        $this->assertContains($ids['en'], $listed());
        $this->assertContains($ids['de'], $listed());

        $request->set_param('lang', 'de');
        $this->assertSame([$ids['de']], $listed());

        $request->set_param('lang', 'xx');
        $this->assertSame(400, rest_do_request($request)->get_status());
    }

    /** @return array<string, string> */
    private function alternates(): array
    {
        return Plugin::app()->container()->get(LanguageLinks::class)->alternates();
    }
}
