<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Integrations\AdvancedCustomFields;
use Versolect\Integrations\Elementor;
use Versolect\Integrations\RankMath;
use Versolect\Integrations\YoastSeo;

/**
 * ACF, Elementor, Yoast SEO and Rank Math, with stand-ins for the plugins.
 */
final class PluginAdaptersTest extends PluginTestCase
{
    public function test_fields_of_acf(): void
    {
        $this->startAcf([
            'field_1' => ['type' => 'text'],
            'field_2' => ['type' => 'number'],
            'field_3' => ['type' => 'post_object'],
            'field_4' => ['type' => 'link'],
            'field_5' => ['type' => 'text', 'versolect' => 'copy'],
            'field_6' => ['type' => 'text', 'versolect' => 'ignore'],
            'field_7' => ['type' => 'relationship'],
        ]);
        $target = $this->translated(['en' => 'vl-target', 'de' => 'vl-ziel']);
        $id = $this->post(['post_title' => 'Page']);
        $this->content->setLanguage('post', $id, 'en');
        $this->acf($id, [
            'headline' => ['field_1', 'Hello'],
            'rows_0_text' => ['field_1', 'Row'],
            'count' => ['field_2', '3'],
            'related' => ['field_3', (string) $target['en']],
            'button' => ['field_4', ['title' => 'More', 'url' => get_permalink($target['en']), 'target' => '']],
            'sku' => ['field_5', 'A-1'],
            'note' => ['field_6', 'internal'],
            'list' => ['field_7', [(string) $target['en'], '999999999']],
        ]);

        $de = $this->content->createTranslation('post', $id, 'de');
        $this->assertSame('field_1', get_post_meta($de, '_headline', true));
        $this->assertSame('Hello', get_post_meta($de, 'headline', true));
        $this->assertSame('3', get_post_meta($de, 'count', true));
        $this->assertSame((string) $target['de'], get_post_meta($de, 'related', true));
        $this->assertSame([(string) $target['de'], '999999999'], get_post_meta($de, 'list', true));
        $this->assertSame(get_permalink($target['de']), get_post_meta($de, 'button', true)['url']);
        $this->assertSame('More', get_post_meta($de, 'button', true)['title']);
        $this->assertSame('', get_post_meta($de, 'note', true));

        // Saving the original changes what is the same in all languages only.
        update_post_meta($de, 'headline', 'Hallo');
        update_post_meta($id, 'headline', 'Hello again');
        update_post_meta($id, 'sku', 'B-2');
        wp_update_post(['ID' => $id, 'post_title' => 'Page 2']);
        $this->assertSame('Hallo', get_post_meta($de, 'headline', true));
        $this->assertSame('B-2', get_post_meta($de, 'sku', true));

        $paths = apply_filters('versolect_translatable_meta', [], 'post', $id);
        $this->assertContains('headline', $paths);
        $this->assertContains('rows_0_text', $paths);
        $this->assertContains('button.title', $paths);
        $this->assertNotContains('sku', $paths);
        $this->assertNotContains('count', $paths);
    }

    public function test_blocks_locations_and_options_of_acf(): void
    {
        $this->startAcf(['field_1' => ['type' => 'text', 'name' => 'claim'], 'field_2' => ['type' => 'image']]);
        $this->assertSame(['data.title'], apply_filters('versolect_translatable_block_attributes', [], 'acf/hero', [
            'data' => ['title' => 'Hi', '_title' => 'field_1', 'image' => 4, '_image' => 'field_2'],
        ]));

        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $match = static fn (string $operator, int $value): mixed => apply_filters(
            'acf/location/match_rule',
            $operator === '!=',
            ['param' => 'page', 'operator' => $operator, 'value' => (string) $value],
            ['post_id' => $ids['de']]
        );
        $this->assertTrue($match('==', $ids['en']));
        $this->assertFalse($match('!=', $ids['en']));
        $this->assertFalse($match('==', 999999999));

        update_option('options_claim', 'We care');
        update_option('_options_claim', 'field_1');
        $this->saveString('ACF', 'options.claim', 'Wir kümmern uns');
        $load = static fn (mixed $post): mixed
            => apply_filters('acf/load_value', 'We care', $post, ['type' => 'text', 'name' => 'claim']);
        $this->assertSame('We care', $load('options'));
        $this->visit('/de/');
        $this->assertSame('Wir kümmern uns', $load('options'));
        $this->assertSame('We care', $load(12));
        $this->assertSame('We care', $load('user_3'));
        $this->assertSame('We care', $load('category_3'));
    }

    public function test_texts_of_elementor(): void
    {
        $elementor = $this->startElementor();
        $target = $this->translated(['en' => 'vl-target', 'de' => 'vl-ziel']);
        $id = $this->post(['post_title' => 'Landing', 'post_content' => 'Welcome']);
        $this->content->setLanguage('post', $id, 'en');
        $data = [[
            'id' => 'a1', 'elType' => 'container', 'settings' => [], 'elements' => [
                ['id' => 'b1', 'elType' => 'widget', 'widgetType' => 'heading', 'elements' => [], 'settings' => [
                    'title' => 'Welcome "home" \\o/', '_css_classes' => 'big', 'header_size' => 'h1',
                    'link' => ['url' => get_permalink($target['en']), 'is_external' => ''],
                ]],
                ['id' => 'b2', 'elType' => 'widget', 'widgetType' => 'list', 'elements' => [], 'settings' => [
                    'items' => [['_id' => 'x1', 'text' => 'One', 'icon' => 'star'], ['_id' => 'x2', 'text' => 'Two']],
                    'title' => 'dynamic', '__dynamic__' => ['title' => '[elementor-tag]'],
                ]],
                ['id' => 'b3', 'elType' => 'widget', 'widgetType' => 'e-heading', 'elements' => [], 'settings' => [
                    'tag' => ['$$type' => 'string', 'value' => 'h2'],
                    'title' => ['$$type' => 'html-v3', 'value' => [
                        'content' => ['$$type' => 'string', 'value' => 'Atomic'], 'children' => [['id' => 'c']],
                    ]],
                ]],
            ],
        ]];
        update_post_meta($id, '_elementor_data', wp_slash((string) wp_json_encode($data)));
        update_post_meta($id, '_elementor_edit_mode', 'builder');
        update_post_meta($id, '_elementor_css', 'cache');

        $this->assertSame([
            'b1.title' => 'Welcome "home" \\o/',
            'b2.items.x1.text' => 'One',
            'b2.items.x2.text' => 'Two',
            'b3.title' => 'Atomic',
        ], array_column(array_map(
            static fn (string $name, array $text): array => [$name, $text['text']],
            array_keys($elementor->read('post', $id)),
            $elementor->read('post', $id)
        ), 1, 0));
        $this->assertSame(['content'], $elementor->replaces('post', $id));

        $de = $this->content->createTranslation('post', $id, 'de');
        $this->assertSame('builder', get_post_meta($de, '_elementor_edit_mode', true));
        $this->assertSame('', get_post_meta($de, '_elementor_css', true));
        $copy = json_decode((string) get_post_meta($de, '_elementor_data', true), true);
        $this->assertSame('Welcome "home" \\o/', $copy[0]['elements'][0]['settings']['title']);
        $this->assertSame(get_permalink($target['de']), $copy[0]['elements'][0]['settings']['link']['url']);

        update_post_meta($de, '_elementor_css', 'cache');
        $elementor->write('post', $id, $de, ['b1.title' => 'Willkommen "daheim"', 'b2.items.x2.text' => 'Zwei', 'b3.title' => 'Atomar']);
        $new = json_decode((string) get_post_meta($de, '_elementor_data', true), true)[0]['elements'];
        $this->assertSame('Willkommen "daheim"', $new[0]['settings']['title']);
        $this->assertSame(['One', 'Zwei'], array_column($new[1]['settings']['items'], 'text'));
        $this->assertSame('Atomar', $new[2]['settings']['title']['value']['content']['value']);
        $this->assertSame([], $new[2]['settings']['title']['value']['children']);
        $this->assertSame('', get_post_meta($de, '_elementor_css', true));
        $this->assertContains($de, \Elementor\Plugin::$instance->db->saved);
        // The original stays as it was.
        $this->assertSame($data, json_decode((string) get_post_meta($id, '_elementor_data', true), true));
    }

    public function test_elementor_in_the_translation_editor(): void
    {
        $this->startElementor();
        $id = $this->post(['post_title' => 'Landing', 'post_content' => 'Copy of the texts']);
        $this->content->setLanguage('post', $id, 'en');
        update_post_meta($id, '_elementor_data', wp_slash((string) wp_json_encode([
            ['id' => 'b1', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => ['title' => 'Welcome'], 'elements' => []],
        ])));
        $de = $this->content->createTranslation('post', $id, 'de');
        $this->actAs('administrator');
        $response = $this->request('GET', '/content/texts', [
            'objectType' => 'post', 'objectId' => $id, 'lang' => 'de',
        ])->get_data();
        $json = (string) wp_json_encode($response);
        $this->assertStringContainsString('Welcome', $json);
        $this->assertStringNotContainsString('Copy of the texts', $json);
    }

    public function test_fields_of_yoast(): void
    {
        $this->standIn('yoast');
        $yoast = $this->get(YoastSeo::class);
        $this->start($yoast);
        $category = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $this->content->setLanguage('term', $category, 'en');
        \WPSEO_Taxonomy_Meta::set_values($category, 'category', [
            'wpseo_title' => 'News title', 'wpseo_canonical' => 'https://a.example/', 'wpseo_noindex' => 'noindex',
        ]);
        $this->assertSame('News title', $yoast->read('term', $category)['wpseo_title']['text']);

        $german = $this->content->createTranslation('term', $category, 'de');
        $values = get_option('wpseo_taxonomy_meta')['category'][$german];
        $this->assertSame('noindex', $values['wpseo_noindex']);
        $this->assertArrayNotHasKey('wpseo_canonical', $values);
        $yoast->write('term', $category, $german, ['wpseo_title' => 'Neuigkeiten']);
        $values = get_option('wpseo_taxonomy_meta')['category'];
        $this->assertSame(['Neuigkeiten', 'noindex'], [$values[$german]['wpseo_title'], $values[$german]['wpseo_noindex']]);
        $this->assertSame('News title', $values[$category]['wpseo_title']);

        $id = $this->post(['post_title' => 'A', 'post_category' => [$category]]);
        $this->content->setLanguage('post', $id, 'en');

        foreach (['title' => 'T', 'canonical' => 'https://a.example/', 'linkdex' => '70', 'primary_category' => (string) $category] as $key => $value) {
            update_post_meta($id, "_yoast_wpseo_{$key}", $value);
        }

        $de = $this->content->createTranslation('post', $id, 'de');
        $this->assertSame(['T', '', '', (string) $german], array_map(
            static fn (string $key): string => (string) get_post_meta($de, "_yoast_wpseo_{$key}", true),
            ['title', 'canonical', 'linkdex', 'primary_category']
        ));
    }

    public function test_addresses_and_sitemaps_of_yoast(): void
    {
        $this->standIn('yoast');
        $this->start($this->get(YoastSeo::class));
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $this->visit('/de/vl-b/');
        $page = static fn (string $type, int $id, string $url): object => (object) [
            'model' => (object) ['object_type' => $type, 'object_id' => $id, 'permalink' => $url],
        ];
        $canonical = static fn (string $url, object $page): string => apply_filters('wpseo_canonical', $url, $page);
        $old = $this->home() . '/vl-b/';
        $this->assertSame($this->home() . '/de/vl-b/', $canonical($old, $page('post', $ids['de'], $old)));
        $this->assertSame($this->home() . '/de/', $canonical($this->home() . '/', $page('home-page', 0, $this->home() . '/')));
        $this->assertSame('https://a.example/', $canonical('https://a.example/', $page('post', $ids['de'], $old)));

        $this->expectOutputString('<meta property="og:locale:alternate" content="en_US">' . "\n");
        do_action('wpseo_head');

        if (get_option('show_on_front') === 'posts') {
            $links = apply_filters('wpseo_sitemap_post_type_first_links', [], 'page');
            $this->assertSame([$this->home() . '/de/', $this->home() . '/fr/'], array_column($links, 'loc'));
        }

        // One sitemap for all languages, unless each has its own domain.
        $this->assertSame('', trim(apply_filters('wpseo_posts_where', false, 'post')));
    }

    public function test_sitemaps_with_a_domain_per_language(): void
    {
        global $wpdb;

        $this->standIn('yoast');
        $this->start($this->get(YoastSeo::class));
        $this->start($this->get(RankMath::class));
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $this->settings(['urlMode' => 'domain', 'domainMap' => ['de' => 'https://vl-de.test/', 'fr' => 'https://vl-fr.test/']]);
        $this->visit('/sitemap_index.xml', 'vl-de.test');

        $yoast = $wpdb->get_col("SELECT {$wpdb->posts}.ID FROM {$wpdb->posts} "
            . apply_filters('wpseo_posts_join', false, 'post')
            . " WHERE {$wpdb->posts}.post_name IN ('vl-a', 'vl-b') " . apply_filters('wpseo_posts_where', false, 'post'));
        $this->assertSame([(string) $ids['de']], $yoast);
        // Types without languages are the same on every domain.
        $this->settings(['enabledPostTypes' => ['page']]);
        $this->assertCount(2, $wpdb->get_col("SELECT {$wpdb->posts}.ID FROM {$wpdb->posts} "
            . apply_filters('wpseo_posts_join', false, 'post')
            . " WHERE {$wpdb->posts}.post_name IN ('vl-a', 'vl-b') " . apply_filters('wpseo_posts_where', false, 'post')));
        $this->settings(['enabledPostTypes' => ['post', 'page']]);

        $rankMath = $wpdb->get_col("SELECT DISTINCT p.ID FROM {$wpdb->posts} as p "
            . apply_filters('rank_math/sitemap/get_posts/join', '', 'post')
            . " WHERE p.post_name IN ('vl-a', 'vl-b') " . apply_filters('rank_math/sitemap/get_posts/where', '', 'post'));
        $this->assertSame([(string) $ids['de']], $rankMath);
        $this->assertFalse(apply_filters('rank_math/sitemap/enable_caching', true));
    }

    public function test_fields_of_rank_math(): void
    {
        $this->start($this->get(RankMath::class));
        $category = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $this->content->setLanguage('term', $category, 'en');
        update_term_meta($category, 'rank_math_title', 'News');
        update_term_meta($category, 'rank_math_canonical_url', 'https://a.example/');
        $german = $this->content->createTranslation('term', $category, 'de');
        $this->assertSame('News', get_term_meta($german, 'rank_math_title', true));
        $this->assertSame('', get_term_meta($german, 'rank_math_canonical_url', true));

        $id = $this->post(['post_category' => [$category]]);
        $this->content->setLanguage('post', $id, 'en');
        update_post_meta($id, 'rank_math_primary_category', (string) $category);
        update_post_meta($id, 'rank_math_seo_score', '80');
        $de = $this->content->createTranslation('post', $id, 'de');
        $this->assertSame((string) $german, get_post_meta($de, 'rank_math_primary_category', true));
        $this->assertSame('', get_post_meta($de, 'rank_math_seo_score', true));
    }

    /** @param array<string, array<string, mixed>> $fields */
    private function startAcf(array $fields): void
    {
        $this->standIn('acf');
        $GLOBALS['vl_test_acf'] = $fields;
        $this->start($this->get(AdvancedCustomFields::class));
    }

    /** @param array<string, array{string, mixed}> $values */
    private function acf(int $id, array $values): void
    {
        foreach ($values as $name => [$key, $value]) {
            update_post_meta($id, $name, $value);
            update_post_meta($id, "_{$name}", $key);
        }
    }

    private function startElementor(): Elementor
    {
        $this->standIn('elementor');
        $plugin = new \Elementor\Plugin();
        $plugin->db = new \Elementor\DB();
        $plugin->widgets_manager = new \Elementor\Widgets_Manager();
        $plugin->widgets_manager->types = [
            'heading' => new \Elementor\Widget_Base([
                'title' => ['name' => 'title', 'type' => 'textarea', 'label' => 'Title', 'tab' => 'content'],
                '_css_classes' => ['name' => '_css_classes', 'type' => 'text', 'tab' => 'advanced'],
                'header_size' => ['name' => 'header_size', 'type' => 'select', 'tab' => 'content'],
            ]),
            'list' => new \Elementor\Widget_Base([
                'title' => ['name' => 'title', 'type' => 'text', 'tab' => 'content'],
                'items' => ['name' => 'items', 'type' => 'repeater', 'tab' => 'content', 'fields' => [
                    'text' => ['name' => 'text', 'type' => 'text', 'label' => 'Text'],
                    'icon' => ['name' => 'icon', 'type' => 'icons'],
                ]],
            ]),
        ];
        \Elementor\Plugin::$instance = $plugin;
        $elementor = $this->get(Elementor::class);
        $this->start($elementor);

        return $elementor;
    }
}
