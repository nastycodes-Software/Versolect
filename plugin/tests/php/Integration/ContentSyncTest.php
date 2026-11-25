<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Domains\Media\Contracts\MediaManagerInterface;
use Versolect\Domains\Settings\Entities\Settings;

final class ContentSyncTest extends IntegrationTestCase
{
    public function test_custom_fields_stay_identical(): void
    {
        $this->settings(['sync' => ['meta']]);
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);

        update_post_meta($ids['en'], 'price', '5');
        update_post_meta($ids['de'], 'path', wp_slash(['C:\\temp', "It's"]));
        add_post_meta($ids['en'], 'color', 'red');
        add_post_meta($ids['en'], 'color', 'blue');
        update_post_meta($ids['en'], '_private', 'x');
        update_post_meta($ids['en'], 'footnotes', '[]');

        $this->assertSame('5', get_post_meta($ids['de'], 'price', true));
        $this->assertSame(['C:\\temp', "It's"], get_post_meta($ids['en'], 'path', true));
        $this->assertSame(['red', 'blue'], get_post_meta($ids['de'], 'color'));
        $this->assertSame('', get_post_meta($ids['de'], '_private', true));
        $this->assertSame('', get_post_meta($ids['de'], 'footnotes', true));

        delete_post_meta($ids['de'], 'color', 'red');
        $this->assertSame(['blue'], get_post_meta($ids['en'], 'color'));
        delete_post_meta($ids['de'], 'color');
        $this->assertSame([], get_post_meta($ids['en'], 'color'));
        $this->assertSame('en', get_post_meta($ids['en'], '_versolect_language', true));
    }

    public function test_unsaved_posts_cannot_be_translated(): void
    {
        $this->actAs('editor');
        $draft = $this->post(['post_status' => 'auto-draft', 'post_title' => 'Auto Draft']);
        $response = $this->request('POST', '/content/translate', ['objectId' => $draft, 'targetLang' => 'de']);

        $this->assertSame(422, $response->get_status());
        $this->assertSame([], $this->content->getTranslations('post', $draft));
        $this->assertSame([], get_posts(['post_status' => 'draft', 'title' => 'Auto Draft', 'fields' => 'ids', 'lang' => '']));
    }

    public function test_deleting_an_original_leaves_its_translations_complete(): void
    {
        $this->settings(['sync' => Settings::SYNC_FIELDS]);
        $term = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $german = $this->content->createTranslation('term', $term, 'de');
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        wp_set_post_categories($ids['en'], [$term]);
        update_post_meta($ids['en'], 'price', '5');
        $this->assertSame([$german], wp_get_post_categories($ids['de']));

        wp_delete_term($term, 'category');
        $this->assertSame([$german], wp_get_post_categories($ids['de']));

        wp_trash_post($ids['en']);
        $this->assertSame('publish', get_post_status($ids['de']));
        wp_delete_post($ids['en'], true);
        $this->assertSame('5', get_post_meta($ids['de'], 'price', true));
        $this->assertSame([$german], wp_get_post_categories($ids['de']));
    }

    public function test_terms_are_translated_and_unmatched_ones_kept(): void
    {
        $news = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $germanNews = $this->content->createTranslation('term', $news, 'de');
        $germanOnly = (int) wp_insert_term('Vl Nur Deutsch', 'category')['term_id'];
        $this->content->setLanguage('term', $germanOnly, 'de');
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);

        wp_set_post_categories($ids['de'], [$germanOnly]);
        wp_set_post_categories($ids['en'], [$news]);
        $this->assertEqualsCanonicalizing([$germanNews, $germanOnly], wp_get_post_categories($ids['de']));
        $this->assertSame([$news], wp_get_post_categories($ids['en']));

        // A term in the wrong language is replaced by the right one.
        wp_set_post_categories($ids['de'], [$news]);
        $this->assertSame([$germanNews], wp_get_post_categories($ids['de']));

        $post = $this->post(['post_category' => [$news]]);
        $this->content->setLanguage('post', $post, 'de');
        $this->assertSame([$germanNews], wp_get_post_categories($post));
    }

    public function test_saving_in_the_editor(): void
    {
        $this->settings(['sync' => Settings::SYNC_FIELDS]);
        $this->actAs('administrator');
        $parents = $this->translated(['en' => 'vl-parent', 'de' => 'vl-eltern'], ['post_type' => 'page']);
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b'], ['post_type' => 'page']);
        $posts = $this->translated(['en' => 'vl-c', 'de' => 'vl-d']);
        $image = $this->image();
        $author = $this->actAs('editor');

        $this->save("/wp/v2/pages/{$ids['en']}", [
            'title' => 'Changed',
            'parent' => $parents['en'],
            'menu_order' => 4,
            'comment_status' => 'closed',
            'author' => $author,
            'featured_media' => $image,
            'date' => '2024-05-06T07:08:09',
        ]);
        $this->save("/wp/v2/posts/{$posts['en']}", ['sticky' => true, 'format' => 'aside']);

        $page = get_post($ids['de']);
        $this->assertSame(
            ['vl-b', $parents['de'], 4, 'closed', (string) $author, '2024-05-06 07:08:09'],
            [$page->post_title, $page->post_parent, $page->menu_order, $page->comment_status, $page->post_author, $page->post_date]
        );
        $this->assertSame($image, get_post_thumbnail_id($ids['de']));
        $this->assertTrue(is_sticky($posts['de']));
        $this->assertSame('aside', get_post_format($posts['de']));

        $this->save("/wp/v2/posts/{$posts['de']}", ['sticky' => false]);
        $this->assertFalse(is_sticky($posts['en']));
    }

    public function test_nothing_is_changed_without_permission(): void
    {
        $this->settings(['sync' => ['meta', 'order']]);
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $author = $this->actAs('author');
        wp_update_post(['ID' => $ids['en'], 'post_author' => $author, 'menu_order' => 3]);
        update_post_meta($ids['en'], 'price', '5');

        $this->assertSame('', get_post_meta($ids['de'], 'price', true));
        $this->assertSame(0, get_post($ids['de'])->menu_order);
    }

    public function test_text_of_translations_is_not_filtered_again(): void
    {
        $this->settings(['sync' => ['order']]);
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b'], ['post_content' => '<iframe src="https://a.test"></iframe> \\d']);
        $this->actAs('editor');
        get_user_by('id', get_current_user_id())->add_cap('unfiltered_html', false);
        wp_set_current_user(get_current_user_id());
        kses_init_filters();
        wp_update_post(['ID' => $ids['en'], 'menu_order' => 3]);

        $this->assertStringNotContainsString('<iframe', get_post($ids['en'])->post_content);
        $this->assertSame(3, get_post($ids['de'])->menu_order);
        $this->assertSame('<iframe src="https://a.test"></iframe> \\d', get_post($ids['de'])->post_content);
        $this->assertNotFalse(has_filter('content_save_pre', 'wp_filter_post_kses'));
    }

    public function test_mirroring_over_rest(): void
    {
        $original = $this->post(['post_title' => 'Terms', 'post_content' => 'One', 'post_name' => 'vl-terms']);
        $this->actAs('administrator');
        $copy = $this->request('POST', '/content/translate', [
            'objectId' => $original, 'targetLang' => 'de', 'copyContent' => false,
        ])->get_data()['data']['objectId'];
        $this->assertSame('', get_post($copy)->post_content);

        $this->assertSame(200, $this->request('POST', '/content/mirror', ['objectId' => $copy, 'mirror' => true])->get_status());
        $this->assertTrue($this->content->getTranslations('post', $original)['de']['isMirror']);
        $this->assertSame(['One', 'publish', 'vl-terms'], [
            get_post($copy)->post_content, get_post($copy)->post_status, get_post($copy)->post_name,
        ]);

        wp_update_post(['ID' => $copy, 'post_content' => 'Two']);
        update_post_meta($original, '_builder', 'data');
        $this->assertSame('Two', get_post($original)->post_content);
        $this->assertSame('data', get_post_meta($copy, '_builder', true));

        $this->assertSame(422, $this->request('POST', '/content/mirror', ['objectId' => $original, 'mirror' => true])->get_status());
        $this->actAs('subscriber');
        $this->assertSame(403, $this->request('POST', '/content/mirror', ['objectId' => $copy, 'mirror' => false])->get_status());
    }

    public function test_mirroring_does_not_publish_without_permission(): void
    {
        $contributor = $this->actAs('contributor');
        $draft = $this->post(['post_status' => 'draft']);
        $copy = $this->content->createTranslation('post', $draft, 'de');
        wp_set_current_user(0);
        wp_publish_post($draft);
        wp_set_current_user($contributor);

        $this->assertSame(403, $this->request('POST', '/content/mirror', ['objectId' => $copy, 'mirror' => true])->get_status());
        $this->assertSame('draft', get_post_status($copy));
    }

    public function test_links_and_blocks_lead_to_translations(): void
    {
        $pages = $this->translated(['en' => 'vl-contact', 'de' => 'vl-kontakt'], ['post_type' => 'page']);
        $draft = $this->post(['post_type' => 'page', 'post_name' => 'vl-legal']);
        $this->content->createTranslation('post', $draft, 'de');
        $term = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $german = $this->content->createTranslation('term', $term, 'de');
        $image = $this->image();
        $home = $this->home();

        $source = $this->post(['post_content' => implode("\n\n", [
            '<!-- wp:paragraph -->',
            "<p><a href=\"{$home}/vl-contact/?a=1#form\">1</a> <a href=\"/vl-contact/\">2</a>"
                . " <a href=\"x\" data-type=\"page\" data-id=\"{$pages['en']}\">3</a>"
                . " <a href=\"{$home}/vl-legal/\">4</a> <a href=\"https://other.test/vl-contact/\">5</a> \\d</p>",
            '<!-- /wp:paragraph -->',
            "<!-- wp:image {\"id\":{$image}} -->",
            "<figure class=\"wp-block-image\"><img src=\"a.png\" alt=\"Lamp\" class=\"wp-image-{$image}\"/>"
                . '<figcaption class="wp-element-caption">A lamp</figcaption></figure>',
            '<!-- /wp:image -->',
            "<!-- wp:query {\"query\":{\"postType\":\"post\",\"taxQuery\":{\"include\":{\"category\":[{$term}]}}}} -->",
            '<!-- /wp:query -->',
        ])]);
        $copy = get_post($this->content->createTranslation('post', $source, 'de'))->post_content;

        $this->assertStringContainsString("{$home}/de/vl-kontakt/?a=1#form\">1</a>", $copy);
        $this->assertStringContainsString("<a href=\"{$home}/de/vl-kontakt/\">2</a>", $copy);
        $this->assertStringContainsString("href=\"{$home}/de/vl-kontakt/\" data-type=\"page\" data-id=\"{$pages['de']}\"", $copy);
        $this->assertStringContainsString("<a href=\"{$home}/vl-legal/\">4</a>", $copy, 'not published yet');
        $this->assertStringContainsString('<a href="https://other.test/vl-contact/">5</a> \\d</p>', $copy);
        $this->assertStringContainsString('alt="Lampe"', $copy);
        $this->assertStringContainsString('>Eine Lampe</figcaption>', $copy);
        $this->assertStringContainsString("\"category\":[{$german}]", $copy);
    }

    public function test_text_without_references_is_copied_exactly(): void
    {
        $text = "<!-- wp:html -->\n<p a='1' >\\\"x\\\" &amp; <br></p>\n<!-- /wp:html -->\n\n<!-- wp:block {\"ref\":999999} /-->";
        $copy = $this->content->createTranslation('post', $this->post(['post_content' => $text]), 'de');

        $this->assertSame($text, get_post($copy)->post_content);
    }

    /** @param array<string, mixed> $params */
    private function save(string $route, array $params): void
    {
        $request = new \WP_REST_Request('POST', $route);
        $request->set_body_params($params);
        self::assertSame(200, rest_do_request($request)->get_status());
    }

    private function image(): int
    {
        $id = wp_insert_attachment(['post_title' => 'Lamp', 'post_excerpt' => 'A lamp', 'post_mime_type' => 'image/png'], 'vl-lamp.png');
        update_post_meta($id, '_wp_attachment_image_alt', 'Lamp');
        Plugin::app()->container()->get(MediaManagerInterface::class)
            ->save($id, 'de', ['alt' => 'Lampe', 'caption' => 'Eine Lampe']);

        return $id;
    }
}
