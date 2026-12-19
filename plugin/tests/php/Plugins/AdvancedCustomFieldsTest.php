<?php

declare(strict_types=1);

namespace Versolect\Tests\Plugins;

use Versolect\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\RequiresFunction;

/**
 * Fields of the real ACF, written and read with its own functions. Repeaters,
 * flexible content and options pages need ACF PRO and are tested with a
 * stand-in only.
 */
#[RequiresFunction('acf')]
final class AdvancedCustomFieldsTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $field = static fn (string $name, string $type, array $more = []): array => $more + [
            'key' => "field_vl_{$name}", 'name' => $name, 'label' => ucfirst($name), 'type' => $type,
        ];
        acf_add_local_field_group([
            'key' => 'group_vl',
            'title' => 'Versolect',
            'location' => [[['param' => 'post_type', 'operator' => '==', 'value' => 'post']]],
            'fields' => [
                $field('claim', 'text'),
                $field('sku', 'text', ['versolect' => 'copy']),
                $field('note', 'text', ['versolect' => 'ignore']),
                $field('count', 'number'),
                $field('teaser', 'post_object', ['return_format' => 'id']),
                $field('related', 'relationship', ['return_format' => 'id']),
                $field('topic', 'taxonomy', ['taxonomy' => 'category', 'field_type' => 'select', 'return_format' => 'id']),
                $field('button', 'link'),
                $field('body', 'wysiwyg'),
                $field('hero', 'group', ['sub_fields' => [$field('headline', 'text'), $field('target', 'post_object', ['return_format' => 'id'])]]),
            ],
        ]);
    }

    protected function tearDown(): void
    {
        acf_remove_local_field_group('group_vl');
        parent::tearDown();
    }

    public function test_fields_lead_to_translations(): void
    {
        $target = $this->translated(['en' => 'vl-target', 'de' => 'vl-ziel']);
        $topic = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $this->content->setLanguage('term', $topic, 'en');
        $thema = $this->content->createTranslation('term', $topic, 'de');
        $id = $this->post(['post_title' => 'Page']);
        $this->content->setLanguage('post', $id, 'en');

        foreach (
            [
                'claim' => 'We "care" \\o/', 'sku' => 'A-1', 'note' => 'internal', 'count' => 3, 'teaser' => $target['en'],
                'related' => [$target['en']], 'topic' => $topic,
                'button' => ['title' => 'More', 'url' => get_permalink($target['en']), 'target' => ''],
                'body' => '<p>See <a href="' . get_permalink($target['en']) . '">this</a></p>',
                'hero' => ['headline' => 'Hello', 'target' => $target['en']],
            ] as $name => $value
        ) {
            update_field("field_vl_{$name}", is_string($value) ? wp_slash($value) : $value, $id);
        }

        $de = $this->content->createTranslation('post', $id, 'de');
        $this->assertSame('We "care" \\o/', get_field('claim', $de));
        $this->assertSame('A-1', get_field('sku', $de));
        $this->assertEmpty(get_field('note', $de));
        $this->assertEquals(3, get_field('count', $de));
        $this->assertSame($target['de'], get_field('teaser', $de));
        $this->assertSame([$target['de']], get_field('related', $de));
        $this->assertSame($thema, get_field('topic', $de));
        $this->assertSame(get_permalink($target['de']), get_field('button', $de)['url']);
        $this->assertStringContainsString((string) get_permalink($target['de']), get_field('body', $de));
        $this->assertSame(['headline' => 'Hello', 'target' => $target['de']], get_field('hero', $de));

        // What is translated stays, what is shared follows.
        update_field('field_vl_claim', 'Wir kümmern uns', $de);
        update_field('field_vl_sku', 'B-2', $id);
        update_field('field_vl_claim', 'We care more', $id);
        wp_update_post(['ID' => $id, 'post_title' => 'Page 2']);
        acf_flush_value_cache($de, 'sku');
        $this->assertSame(['Wir kümmern uns', 'B-2'], [get_field('claim', $de), get_field('sku', $de)]);
    }

    public function test_texts_can_be_translated_side_by_side(): void
    {
        $id = $this->post(['post_title' => 'Page']);
        $this->content->setLanguage('post', $id, 'en');
        update_field('field_vl_claim', 'We care', $id);
        update_field('field_vl_hero', ['headline' => 'Big words', 'target' => ''], $id);
        update_field('field_vl_count', 77, $id);
        $this->content->createTranslation('post', $id, 'de');
        $this->actAs('administrator');
        $json = (string) wp_json_encode($this->request('GET', '/content/texts', [
            'objectType' => 'post', 'objectId' => $id, 'lang' => 'de',
        ])->get_data());
        $this->assertStringContainsString('We care', $json);
        $this->assertStringContainsString('Big words', $json);
        $this->assertStringNotContainsString('"77"', $json);
    }

    public function test_a_field_group_for_a_page_is_for_its_translations_too(): void
    {
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b'], ['post_type' => 'page']);
        acf_add_local_field_group([
            'key' => 'group_vl_page', 'title' => 'One page', 'fields' => [],
            'location' => [[['param' => 'page', 'operator' => '==', 'value' => (string) $ids['en']]]],
        ]);
        $keys = array_column(acf_get_field_groups(['post_id' => $ids['de'], 'post_type' => 'page']), 'key');
        acf_remove_local_field_group('group_vl_page');
        $this->assertContains('group_vl_page', $keys);
    }

    public function test_the_setting_of_a_field_is_shown(): void
    {
        ob_start();
        do_action('acf/render_field_settings', acf_get_field('field_vl_claim'));
        do_action('acf/render_field_settings/type=text', acf_get_field('field_vl_claim'));
        $this->assertStringContainsString('versolect', (string) ob_get_clean());
    }
}
