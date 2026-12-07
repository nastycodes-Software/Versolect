<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

final class BulkTranslateTest extends IntegrationTestCase
{
    public function test_missing_translations_of_posts_and_terms(): void
    {
        $this->actAs('editor');
        $actions = apply_filters('bulk_actions-edit-post', ['trash' => 'Trash']);
        $group = end($actions);
        $this->assertSame(
            ['versolect_translate_all', 'versolect_translate_en', 'versolect_translate_de', 'versolect_translate_fr'],
            array_keys($group)
        );

        $post = $this->post();
        $this->content->createTranslation('post', $post, 'de');
        $trashed = $this->post();
        wp_trash_post($trashed);
        $url = apply_filters('handle_bulk_actions-edit-post', 'edit.php', 'versolect_translate_all', [(string) $post, $trashed, 0]);
        $this->assertSame('edit.php?versolect_translated=1', $url);
        $this->assertSame(['en', 'de', 'fr'], array_keys($this->content->getTranslations('post', $post)));

        $term = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $url = apply_filters('handle_bulk_actions-edit-category', 'x', 'versolect_translate_de', [$term]);
        $this->assertSame('x?versolect_translated=1', $url);
        $this->assertSame('x', apply_filters('handle_bulk_actions-edit-category', 'x', 'delete', [$term]));
        $this->assertSame('x?versolect_translated=0', apply_filters('handle_bulk_actions-edit-category', 'x', 'versolect_translate_xx', [$term]));
    }

    public function test_only_what_the_user_may_edit(): void
    {
        $foreign = $this->post();
        $this->actAs('author');
        $url = apply_filters('handle_bulk_actions-edit-post', 'edit.php', 'versolect_translate_all', [$foreign]);

        $this->assertSame('edit.php?versolect_translated=0', $url);
        $this->assertCount(0, array_diff_key($this->content->getTranslations('post', $foreign), ['en' => 1]));
    }

    public function test_administrators_can_export_a_selection(): void
    {
        $this->actAs('editor');
        $this->assertArrayNotHasKey('versolect_export', apply_filters('bulk_actions-edit-category', []));
        $this->actAs('administrator');
        $this->assertArrayHasKey('versolect_export', apply_filters('bulk_actions-edit-category', []));
        $this->assertSame(
            admin_url('admin.php?page=versolect&export=term:3,4'),
            apply_filters('handle_bulk_actions-edit-category', 'edit-tags.php', 'versolect_export', ['3', '4'])
        );
    }
}
