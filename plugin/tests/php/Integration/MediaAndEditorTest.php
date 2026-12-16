<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Domains\Media\Contracts\MediaManagerInterface;

final class MediaAndEditorTest extends IntegrationTestCase
{
    public function test_media_texts_are_stored_per_language(): void
    {
        $this->actAs('administrator');
        $id = wp_insert_attachment(['post_title' => 'Photo', 'post_mime_type' => 'image/png']);

        $this->request('POST', "/media/{$id}/translations", ['lang' => 'de', 'alt' => 'Ein <b>Foto</b>']);

        $this->assertSame('Ein Foto', $this->request('GET', "/media/{$id}/translations", ['lang' => 'de'])->get_data()['data']['alt']);
        $this->assertSame('', $this->request('GET', "/media/{$id}/translations", ['lang' => 'fr'])->get_data()['data']['alt']);
    }

    public function test_language_column_exists_for_posts_and_pages(): void
    {
        foreach (['post', 'page'] as $type) {
            $columns = apply_filters("manage_{$type}_posts_columns", ['title' => 'Title', 'date' => 'Date']);
            $this->assertSame(['title', 'versolect_language', 'date'], array_keys($columns));
        }

        $id = $this->post();
        $this->content->setLanguage('post', $id, 'de');
        ob_start();
        do_action('manage_post_posts_custom_column', 'versolect_language', $id);
        $this->assertSame('Deutsch', ob_get_clean());
    }

    public function test_block_binding_renders_the_language_name(): void
    {
        $id = $this->post();
        $this->content->setLanguage('post', $id, 'fr');
        $GLOBALS['post'] = get_post($id);

        $html = do_blocks('<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"versolect/language"}}}} --><p>x</p><!-- /wp:paragraph -->');

        $this->assertStringContainsString('>Français</p>', $html);
    }

    public function test_media_texts_appear_in_the_language_of_the_page(): void
    {
        $id = $this->image();
        $this->translated(['de' => 'vl-lampen']);
        $image = "<img src=\"a.png\" alt=\"Lamp\" class=\"wp-image-{$id}\">";
        $texts = fn (): array => [
            get_post_meta($id, '_wp_attachment_image_alt', true),
            wp_get_attachment_caption($id),
            get_the_title($id),
            str_contains(wp_filter_content_tags($image), 'alt="Lampe"'),
            str_contains(wp_filter_content_tags(str_replace('Lamp"', 'My own"', $image)), 'alt="My own"'),
            get_posts(['post_type' => 'attachment', 'include' => [$id]])[0]->post_excerpt,
        ];

        $this->visit('/de/vl-lampen/');
        $this->assertSame(['Lampe', 'Eine "Lampe" \\d', 'Lampe &amp; Licht', true, true, 'Eine "Lampe" \\d'], $texts());
        $this->visit('/');
        $this->assertSame(['Lamp', 'A lamp', 'Lamp', false, true, 'A lamp'], $texts());
        $this->visit('/fr/');
        $this->assertSame('Lamp', $texts()[0], 'falls back to the original');
    }

    public function test_media_fields_in_the_library(): void
    {
        $this->actAs('administrator');
        $id = $this->image();
        $fields = apply_filters('attachment_fields_to_edit', [], get_post($id));

        $this->assertCount(8, $fields);
        $this->assertSame('Eine "Lampe" \\d', $fields['versolect_de_caption']['value']);

        apply_filters('attachment_fields_to_save', ['ID' => $id], wp_slash([
            'versolect_de_alt' => '<b>Neu</b>',
            'versolect_de_caption' => 'C:\\x <em>a</em><script>1</script>',
            'versolect_fr_title' => 'Lampe FR',
        ]));
        $fields = apply_filters('attachment_fields_to_edit', [], get_post($id));
        $this->assertSame(
            ['Neu', 'C:\\x <em>a</em>', 'Lampe & Licht', 'Lampe FR'],
            array_map(
                static fn (string $key): string => $fields[$key]['value'],
                ['versolect_de_alt', 'versolect_de_caption', 'versolect_de_title', 'versolect_fr_title']
            )
        );
        $this->assertSame('Lamp', get_post($id)->post_title);
    }

    private function image(): int
    {
        $id = wp_insert_attachment(['post_title' => 'Lamp', 'post_excerpt' => 'A lamp', 'post_mime_type' => 'image/png'], 'vl-lamp.png');
        update_post_meta($id, '_wp_attachment_image_alt', 'Lamp');
        Plugin::app()->container()->get(MediaManagerInterface::class)
            ->save($id, 'de', ['alt' => 'Lampe', 'title' => 'Lampe & Licht', 'caption' => 'Eine "Lampe" \\d']);

        return $id;
    }
}
