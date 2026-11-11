<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Exceptions\DomainException;

final class ContentTranslationTest extends IntegrationTestCase
{
    public function test_translating_a_page_creates_a_linked_draft_with_its_content(): void
    {
        $content = '<!-- wp:paragraph {"note":"a \u003c b"} --><p>C:\\temp</p><!-- /wp:paragraph -->';
        $source = $this->post(['post_type' => 'page', 'post_title' => 'About', 'post_content' => $content]);

        $id = $this->content->createTranslation('post', $source, 'de');

        $post = get_post($id);
        self::assertSame('page', $post->post_type);
        self::assertSame('draft', $post->post_status);
        self::assertSame('About', $post->post_title);
        self::assertSame($content, $post->post_content, 'backslashes must survive');
        self::assertSame('de', $this->relationLanguage('post', $id));
        self::assertSame($id, $this->content->getTranslations('post', $source)['de']['objectId']);
        self::assertSame($id, $this->content->createTranslation('post', $source, 'de'), 'idempotent');
    }

    public function test_translation_uses_the_translated_parent(): void
    {
        $parent = $this->post(['post_type' => 'page']);
        $child = $this->post(['post_type' => 'page', 'post_parent' => $parent]);

        self::assertSame(0, get_post($this->content->createTranslation('post', $child, 'fr'))->post_parent);

        $parentDe = $this->content->createTranslation('post', $parent, 'de');
        self::assertSame($parentDe, get_post($this->content->createTranslation('post', $child, 'de'))->post_parent);
    }

    public function test_terms_are_translated_and_mapped_on_the_translated_post(): void
    {
        $news = wp_insert_term('VL News', 'category')['term_id'];
        $other = wp_insert_term('VL Other', 'category')['term_id'];
        $newsDe = $this->content->createTranslation('term', $news, 'de');
        $source = $this->post();
        wp_set_post_terms($source, [$news, $other], 'category');

        $id = $this->content->createTranslation('post', $source, 'de');

        self::assertSame('de', $this->relationLanguage('term', $newsDe));
        self::assertSame([$newsDe], wp_get_post_terms($id, 'category', ['fields' => 'ids']));
    }

    public function test_changing_the_language_updates_the_relation(): void
    {
        $id = $this->post();
        self::assertSame('en', $this->relationLanguage('post', $id));

        $this->content->setLanguage('post', $id, 'de');

        self::assertSame('de', $this->relationLanguage('post', $id));
        self::assertSame('de', get_post_meta($id, '_versolect_language', true));
    }

    public function test_a_group_cannot_hold_two_objects_in_one_language(): void
    {
        $source = $this->post();
        $this->content->createTranslation('post', $source, 'de');

        $this->expectException(DomainException::class);
        $this->content->setLanguage('post', $source, 'de');
    }

    public function test_unknown_languages_are_rejected(): void
    {
        $id = $this->post();
        $this->expectException(DomainException::class);
        $this->content->createTranslation('post', $id, 'xx');
    }

    public function test_linking_moves_an_existing_post_and_unlinking_separates_it(): void
    {
        $a = $this->post();
        $b = $this->post();

        $relation = $this->content->link('post', $a, $b, 'de');
        self::assertGreaterThan(0, $relation->id);
        self::assertSame($b, $this->content->getTranslations('post', $a)['de']['objectId']);

        $this->content->unlink('post', $b);
        self::assertSame(['en'], array_keys($this->content->getTranslations('post', $a)));
        self::assertSame(['de'], array_keys($this->content->getTranslations('post', $b)));
    }

    public function test_linking_different_post_types_is_rejected(): void
    {
        $a = $this->post();
        $b = $this->post(['post_type' => 'page']);
        $this->expectException(DomainException::class);
        $this->content->link('post', $a, $b, 'de');
    }

    public function test_deleting_the_original_keeps_the_group_consistent(): void
    {
        $source = $this->post();
        $id = $this->content->createTranslation('post', $source, 'de');

        wp_delete_post($source, true);
        self::assertNull($this->relationLanguage('post', $source));
        self::assertTrue($this->content->getTranslations('post', $id)['de']['isOriginal']);

        wp_delete_post($id, true);
        global $wpdb;
        self::assertSame('0', $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}versolect_translation_groups"));
    }

    public function test_deleting_a_language_releases_its_content(): void
    {
        $source = $this->post();
        $id = $this->content->createTranslation('post', $source, 'de');

        $this->languages->delete($this->languages->findByCode('de')->id);

        self::assertNull($this->relationLanguage('post', $id));
        self::assertSame('', get_post_meta($id, '_versolect_language', true));
        self::assertNotNull(get_post($id), 'the content itself stays');
    }

    public function test_untranslatable_taxonomies_are_ignored(): void
    {
        $menu = wp_insert_term('VL Menu', 'nav_menu')['term_id'];
        self::assertNull($this->relationLanguage('term', $menu));
    }
}
