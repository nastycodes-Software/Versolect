<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Frontend\PathResolver;

final class SharedSlugTest extends IntegrationTestCase
{
    public function test_a_slug_is_unique_per_language(): void
    {
        $ids = $this->translated(['en' => 'vl-team', 'de' => 'vl-team-de', 'fr' => 'vl-team-fr'], ['post_type' => 'page']);

        wp_update_post(['ID' => $ids['de'], 'post_name' => 'vl-team']);
        $this->assertSame('vl-team', get_post($ids['de'])->post_name);

        // Saving again must not add a suffix.
        wp_update_post(['ID' => $ids['en'], 'post_title' => 'Team']);
        $this->assertSame('vl-team', get_post($ids['en'])->post_name);

        $second = $this->post(['post_type' => 'page', 'post_name' => 'vl-team']);
        $this->assertSame('vl-team-2', get_post($second)->post_name, 'taken in the default language');
        $this->content->setLanguage('post', $second, 'de');
        wp_update_post(['ID' => $second, 'post_name' => 'vl-team']);
        $this->assertSame('vl-team-2', get_post($second)->post_name, 'taken in the same language');

        foreach (['feed', 'embed', 'page2'] as $reserved) {
            wp_update_post(['ID' => $ids['de'], 'post_name' => $reserved]);
            $this->assertNotSame($reserved, get_post($ids['de'])->post_name);
        }
    }

    public function test_without_languages_wordpress_decides(): void
    {
        $GLOBALS['wpdb']->query("DELETE FROM {$GLOBALS['wpdb']->prefix}versolect_languages");
        wp_cache_flush();

        $this->post(['post_type' => 'page', 'post_name' => 'vl-team']);
        $second = $this->post(['post_type' => 'page', 'post_name' => 'vl-team']);
        $this->assertSame('vl-team-2', get_post($second)->post_name);

        $this->term('VL News');
        $this->assertWPErrorCode('term_exists', wp_insert_term('VL News', 'category'));
        $this->assertWPErrorCode('duplicate_term_slug', wp_update_term($this->term('VL Other'), 'category', ['slug' => 'vl-news']));
    }

    public function test_pages_with_a_shared_path(): void
    {
        $ids = $this->shared('vl-team', 'page');
        $children = [];

        foreach ($ids as $code => $id) {
            $children[$code] = $this->post(['post_type' => 'page', 'post_name' => 'vl-jobs', 'post_parent' => $id, 'post_status' => 'draft']);
            $this->content->setLanguage('post', $children[$code], $code);
            wp_publish_post($children[$code]);
        }
        $this->content->link('post', $children['en'], $children['de'], 'de');

        foreach (['en' => '', 'de' => '/de'] as $code => $prefix) {
            $this->assertSame("{$this->home()}{$prefix}/vl-team/vl-jobs/", get_permalink($children[$code]));

            foreach (['/vl-team/' => $ids, '/vl-team/vl-jobs/' => $children] as $path => $pages) {
                $this->assertNull($this->visit($prefix . $path), $prefix . $path);
                $this->assertSame($pages[$code], get_queried_object_id(), $prefix . $path);
                $this->assertTrue(is_page('vl-jobs') || is_page('vl-team'));
                $this->assertCount(1, $GLOBALS['wp_query']->posts);
            }
        }
    }

    public function test_posts_with_a_shared_slug(): void
    {
        $ids = $this->shared('vl-news', 'post');

        foreach (['en' => '/vl-news/', 'de' => '/de/vl-news/'] as $code => $path) {
            $this->assertNull($this->visit($path));
            $this->assertSame($ids[$code], get_queried_object_id());
            $this->assertCount(1, $GLOBALS['wp_query']->posts);
        }

        $this->visit('/fr/vl-news/');
        $this->assertTrue(is_single(), 'still found, to be redirected');
    }

    public function test_a_page_does_not_hide_a_post_of_another_language(): void
    {
        $page = $this->post(['post_type' => 'page', 'post_name' => 'vl-info']);
        $post = $this->post(['post_name' => 'vl-info']);
        $this->content->setLanguage('post', $post, 'de');

        $this->visit('/vl-info/');
        $this->assertSame($page, get_queried_object_id());
        $this->assertNull($this->visit('/de/vl-info/'));
        $this->assertSame($post, get_queried_object_id());
        $this->assertTrue(is_single());
        $this->assertSame($this->home() . '/vl-info/', $this->visit('/fr/vl-info/')['url'] ?? null);
    }

    public function test_urls_lead_to_the_post_of_their_language(): void
    {
        $paths = Plugin::app()->container()->get(PathResolver::class);

        foreach ([$this->shared('vl-team', 'page'), $this->shared('vl-news', 'post')] as $ids) {
            foreach ($ids as $id) {
                $this->assertSame($id, $paths->postId((string) get_permalink($id)));
            }
        }

        $this->assertSame(0, $paths->postId('https://other.test/vl-team/'));
        $this->assertSame(0, $paths->postId($this->home() . '/de/vl-nothing/'));
    }

    public function test_terms_share_name_and_slug(): void
    {
        $english = $this->term('VL News');
        $german = $this->content->createTranslation('term', $english, 'de');

        $this->assertSame(['VL News', 'vl-news'], [get_term($german)->name, get_term($german)->slug]);
        $this->assertSame('de', $this->relationLanguage('term', $german));

        // Each can be saved again, and a third one stays unique.
        foreach ([$english, $german] as $id) {
            $this->assertIsArray(wp_update_term($id, 'category', ['name' => 'VL News', 'slug' => 'vl-news']));
        }
        $this->assertWPErrorCode('term_exists', wp_insert_term('VL News', 'category'));
        $this->assertWPErrorCode('duplicate_term_slug', wp_update_term($this->term('VL Other'), 'category', ['slug' => 'vl-news']));

        $post = $this->post();
        $this->content->setLanguage('post', $post, 'de');
        wp_set_post_categories($post, [$german]);

        $this->assertNull($this->visit('/de/category/vl-news/'));
        $this->assertSame($german, get_queried_object_id());
        $this->assertSame([$post], wp_list_pluck($GLOBALS['wp_query']->posts, 'ID'));
        $this->visit('/category/vl-news/');
        $this->assertSame($english, get_queried_object_id());
    }

    public function test_an_existing_term_can_be_created_in_the_default_language(): void
    {
        $german = $this->term('VL Sport');
        $this->content->setLanguage('term', $german, 'de');
        $english = $this->term('VL Sport');

        $this->assertNotSame($german, $english);
        $this->assertSame('vl-sport', get_term($english)->slug);
    }

    public function test_changing_the_language_keeps_slugs_unique(): void
    {
        $ids = $this->shared('vl-news', 'post');
        $this->content->unlink('post', $ids['de']);
        $this->content->setLanguage('post', $ids['de'], 'en');
        $this->assertSame('vl-news-2', get_post($ids['de'])->post_name);

        $english = $this->term('VL News');
        $german = $this->content->createTranslation('term', $english, 'de');
        $this->content->unlink('term', $german);
        $this->content->setLanguage('term', $german, 'en');
        $this->assertNotSame('vl-news', get_term($german)->slug);
    }

    public function test_deleting_a_language_keeps_slugs_unique(): void
    {
        $posts = $this->shared('vl-news', 'post');
        $pages = $this->shared('vl-team', 'page');
        $term = $this->content->createTranslation('term', $this->term('VL News'), 'de');
        $this->languages->delete($this->languages->findByCode('de')->id);

        $this->assertSame('vl-news-2', get_post($posts['de'])->post_name);
        $this->assertSame('vl-team-2', get_post($pages['de'])->post_name);
        $this->assertNotSame('vl-news', get_term($term)->slug);
        $this->assertSame('vl-news', get_post($posts['en'])->post_name);
    }

    /** @return array<string, int> */
    private function shared(string $slug, string $type): array
    {
        $ids = $this->translated(['en' => $slug, 'de' => $slug . '-x'], ['post_type' => $type]);
        wp_update_post(['ID' => $ids['de'], 'post_name' => $slug]);
        self::assertSame($slug, get_post($ids['de'])->post_name);

        return $ids;
    }

    private function term(string $name): int
    {
        $term = wp_insert_term($name, 'category');
        self::assertIsArray($term);

        return $term['term_id'];
    }

    private function assertWPErrorCode(string $code, mixed $value): void
    {
        self::assertInstanceOf(\WP_Error::class, $value);
        self::assertSame($code, $value->get_error_code());
    }
}
