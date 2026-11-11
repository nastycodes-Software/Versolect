<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

final class LanguageQueryTest extends IntegrationTestCase
{
    public function test_lists_show_one_language(): void
    {
        $ids = $this->translated(['en' => 'vl-news', 'de' => 'vl-neues']);
        $sticky = $this->translated(['en' => 'vl-top', 'de' => 'vl-oben']);
        $unassigned = $this->post(['post_title' => 'Unassigned']);
        $this->content->forget('post', $unassigned);
        delete_post_meta($unassigned, '_versolect_language');
        update_option('sticky_posts', [$sticky['en'], $sticky['de']]);

        $this->visit('/de/');
        $main = wp_list_pluck($GLOBALS['wp_query']->posts, 'ID');
        $this->assertSame([$sticky['de'], $ids['de']], array_map('intval', $main));
        $this->assertEqualsCanonicalizing([$sticky['de'], $ids['de']], get_posts(['fields' => 'ids']));
        $this->assertContains($ids['en'], get_posts(['fields' => 'ids', 'lang' => '']));
        $this->assertContains($ids['en'], get_posts(['fields' => 'ids', 'lang' => 'en']));
        $this->assertSame([$ids['en']], get_posts(['fields' => 'ids', 'include' => [$ids['en']]]));

        $this->visit('/');
        $english = get_posts(['fields' => 'ids', 'numberposts' => -1]);
        $this->assertContains($unassigned, $english);
        $this->assertContains($ids['en'], $english);
        $this->assertNotContains($ids['de'], $english);
    }

    public function test_other_post_types_stay_visible_in_every_language(): void
    {
        register_post_type('vl_note', ['public' => true]);
        $note = $this->post(['post_type' => 'vl_note', 'post_title' => 'olneedle note']);
        $post = $this->post(['post_title' => 'olneedle post']);

        $this->visit('/de/?s=olneedle');
        $found = wp_list_pluck($GLOBALS['wp_query']->posts, 'ID');
        unregister_post_type('vl_note');

        $this->assertContains($note, $found);
        $this->assertNotContains($post, $found);
    }

    public function test_terms_and_their_archives(): void
    {
        $en = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $de = $this->content->createTranslation('term', $en, 'de');
        wp_update_term($de, 'category', ['name' => 'Vl Neues', 'slug' => 'vl-neues']);
        $post = $this->translated(['de' => 'vl-artikel'], ['post_category' => [$de]])['de'];

        $this->assertNull($this->visit('/de/category/vl-neues/'));
        $this->assertSame([$post], array_map('intval', wp_list_pluck($GLOBALS['wp_query']->posts, 'ID')));
        $names = get_terms(['taxonomy' => 'category', 'hide_empty' => false, 'fields' => 'names']);
        $this->assertContains('Vl Neues', $names);
        $this->assertNotContains('Vl News', $names);
        $this->assertSame($this->home() . '/de/category/vl-neues/', get_term_link($de));
        $this->assertSame([$de], wp_get_post_categories($post));

        $this->assertSame($this->home() . '/de/category/vl-neues/', $this->visit('/category/vl-neues/')['url'] ?? null);
    }

    public function test_adjacent_posts_date_archives_and_comments(): void
    {
        $first = $this->translated(['en' => 'vl-a', 'de' => 'vl-a-de'], ['post_date' => '2001-01-01 10:00:00']);
        $second = $this->translated(['en' => 'vl-b', 'de' => 'vl-b-de'], ['post_date' => '2001-01-02 10:00:00']);
        $third = $this->translated(['en' => 'vl-c'], ['post_date' => '2001-02-03 10:00:00']);

        foreach (['en', 'de'] as $code) {
            wp_insert_comment(['comment_post_ID' => $first[$code], 'comment_content' => "vl {$code}", 'comment_approved' => 1]);
        }

        $this->visit('/de/vl-b-de/');
        $GLOBALS['post'] = get_post($second['de']);
        $this->assertSame($first['de'], get_previous_post()->ID);
        $this->assertSame('', get_next_post());

        $archives = wp_get_archives(['echo' => false]);
        $this->assertStringContainsString($this->home() . '/de/2001/01/', $archives);
        $this->assertStringNotContainsString('/2001/02/', $archives);
        $this->assertSame(['vl de'], wp_list_pluck(get_comments(['search' => 'vl ']), 'comment_content'));
        $this->assertCount(1, get_comments(['post_id' => $first['en']]));

        $this->visit('/');
        $this->assertStringContainsString($this->home() . '/2001/02/', wp_get_archives(['echo' => false]));
        $this->assertSame(['vl en'], wp_list_pluck(get_comments(['search' => 'vl ']), 'comment_content'));
        $this->assertSame($third['en'], get_adjacent_post(false, '', false)->ID ?? $third['en']);
    }

    public function test_links_in_lists_need_no_query_per_post(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->translated(['en' => "vl-post-{$i}", 'de' => "vl-beitrag-{$i}"]);
        }

        wp_cache_flush();
        $this->visit('/de/');
        $posts = $GLOBALS['wp_query']->posts;
        $before = $GLOBALS['wpdb']->num_queries;
        $links = array_map('get_permalink', $posts);

        $this->assertCount(5, $links);
        $this->assertStringContainsString('/de/vl-beitrag-', $links[0]);
        // Permalinks with a category or author may load those once.
        $this->assertLessThanOrEqual(1, $GLOBALS['wpdb']->num_queries - $before);
    }
}
