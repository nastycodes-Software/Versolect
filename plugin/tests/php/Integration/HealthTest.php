<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

final class HealthTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        global $wpdb;

        // The site's own content is not what these tests are about.
        $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_versolect_language'");
        $wpdb->query("DELETE FROM {$wpdb->termmeta} WHERE meta_key = '_versolect_language'");
        update_option('show_on_front', 'posts');
        $this->actAs('administrator');
        $this->assertSame([], $this->problems());
    }

    public function test_orphans(): void
    {
        global $wpdb;
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $wpdb->delete($wpdb->posts, ['ID' => $ids['en']]);
        $wpdb->insert("{$wpdb->prefix}versolect_translation_groups", ['uuid' => wp_generate_uuid4(), 'source_lang' => 'en']);
        $this->assertSame(['orphans' => 2], $this->problems());
        $this->assertSame(2, $this->repair('orphans'));
        $this->assertTrue($this->content->getTranslations('post', $ids['de'])['de']['isOriginal'], 'the other one took over');
    }

    public function test_unknown_language(): void
    {
        global $wpdb;
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $wpdb->update("{$wpdb->prefix}versolect_translation_relations", ['language_code' => 'it'], ['object_id' => $ids['de']]);
        update_post_meta($ids['de'], '_versolect_language', 'it');
        $imported = $this->post();
        $this->content->forget('post', $imported);
        update_post_meta($imported, '_versolect_language', 'es');
        wp_cache_flush();

        $this->assertSame(['unknown-language' => 2], $this->problems());
        // An unknown language must not stop anybody from saving.
        wp_update_post(['ID' => $imported, 'post_title' => 'Changed']);
        $this->assertSame('en', $this->relationLanguage('post', $imported));
        $this->assertSame(1, $this->repair('unknown-language'));
        $this->assertSame('', get_post_meta($ids['de'], '_versolect_language', true));
    }

    public function test_different_language(): void
    {
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        update_post_meta($ids['de'], '_versolect_language', 'fr');
        $imported = $this->post();
        $this->content->forget('post', $imported);
        update_post_meta($imported, '_versolect_language', 'fr');

        $this->assertSame(['different-language' => 2], $this->problems());
        $this->assertSame(2, $this->repair('different-language'));
        $this->assertSame('de', get_post_meta($ids['de'], '_versolect_language', true));
        $this->assertSame('fr', $this->relationLanguage('post', $imported));
    }

    public function test_originals(): void
    {
        global $wpdb;
        $table = "{$wpdb->prefix}versolect_translation_relations";
        $none = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $wpdb->update($table, ['is_original' => 0], ['object_id' => $none['en']]);
        $both = $this->translated(['en' => 'vl-c', 'de' => 'vl-d']);
        $wpdb->update($table, ['is_original' => 1], ['object_id' => $both['de']]);
        $lost = $this->translated(['en' => 'vl-e', 'de' => 'vl-f']);
        $group = (int) $wpdb->get_var("SELECT group_id FROM {$table} WHERE object_id = {$lost['en']}");
        $wpdb->delete("{$wpdb->prefix}versolect_translation_groups", ['id' => $group]);
        wp_cache_flush();

        $this->assertSame(['originals' => 3], $this->problems());
        $this->assertSame(3, $this->repair('originals'));

        foreach ([$none, $both, $lost] as $ids) {
            $this->assertSame($ids['en'], $this->content->originalId('post', $ids['de']));
        }
    }

    public function test_same_slug(): void
    {
        global $wpdb;
        $this->translated(['en' => 'vl-team', 'de' => 'vl-team']);
        $this->assertSame([], $this->problems(), 'different languages may share it');
        $second = $this->post(['post_name' => 'vl-other']);
        $parent = $this->post(['post_type' => 'page', 'post_name' => 'vl-parent']);
        $page = $this->post(['post_type' => 'page', 'post_name' => 'vl-team']);
        $child = $this->post(['post_type' => 'page', 'post_name' => 'vl-x', 'post_parent' => $parent]);
        $term = wp_insert_term('Vl news', 'category')['term_id'];
        $twin = wp_insert_term('Vl more', 'category')['term_id'];
        $wpdb->update($wpdb->posts, ['post_name' => 'vl-team'], ['ID' => $second]);
        $wpdb->update($wpdb->posts, ['post_name' => 'vl-team'], ['ID' => $child]);
        $wpdb->update($wpdb->terms, ['slug' => 'vl-news'], ['term_id' => $twin]);
        wp_cache_flush();

        $this->assertSame(['same-slug' => 2], $this->problems());
        $items = $this->request('GET', '/health')->get_data()['data'][0]['items'];
        $this->assertSame([['post', $second], ['term', $twin]], array_map(
            static fn (array $item): array => [$item['objectType'], $item['objectId']],
            $items
        ));
        $this->assertStringContainsString("post={$second}", $items[0]['editUrl']);
        $this->assertSame(2, $this->repair('same-slug'));
        $this->assertMatchesRegularExpression('/^vl-team-\d$/', get_post($second)->post_name);
        $this->assertSame(['vl-team', 'vl-team'], [get_post($page)->post_name, get_post($child)->post_name]);
        $this->assertNotSame('vl-news', get_term($twin)->slug);
        $this->assertSame('vl-news', get_term($term)->slug);
    }

    public function test_language_address(): void
    {
        $page = $this->post(['post_type' => 'page', 'post_name' => 'de']);
        $this->content->setLanguage('post', $this->post(['post_type' => 'page', 'post_name' => 'fr']), 'de');
        $this->assertSame(['language-address' => 1], $this->problems());
        $this->assertSame($page, $this->request('GET', '/health')->get_data()['data'][0]['items'][0]['objectId']);
        $this->assertSame(422, $this->request('POST', '/health/repair', ['id' => 'language-address'])->get_status());
        $this->settings(['hideDefaultPrefix' => false]);
        $this->assertSame([], $this->problems());
    }

    public function test_domains_and_codes(): void
    {
        $this->settings(['urlMode' => 'domain', 'domainMap' => ['de' => 'site.test']]);
        $this->assertSame(['domains' => 1], $this->problems(), 'French has none');
        $this->settings(['domainMap' => ['de' => 'site.test', 'fr' => 'site.test']]);
        $this->assertSame(['domains' => 1], $this->problems());
        $this->settings(['domainMap' => ['de' => 'de.test', 'fr' => 'fr.test']]);
        $this->assertSame([], $this->problems());

        foreach (['pt-br', 'zh-hans', 'en-uk', 'de-formal', 'ast'] as $code) {
            $this->languages->create(['code' => $code, 'locale' => 'xx', 'nativeName' => $code]);
        }

        $this->settings(['urlMode' => 'prefix']);
        $this->assertSame(['hreflang' => 3], $this->problems());
        $this->assertSame(['en-uk', 'de-formal', 'ast'], array_column($this->request('GET', '/health')->get_data()['data'][0]['items'], 'detail'));
    }

    public function test_front_page(): void
    {
        $front = $this->translated(['en' => 'vl-front', 'de' => 'vl-start'], ['post_type' => 'page']);
        update_option('show_on_front', 'page');
        update_option('page_on_front', $front['en']);
        update_option('page_for_posts', 0);
        $this->assertSame(['front-page' => 1], $this->problems());
        $this->assertSame('fr', $this->request('GET', '/health')->get_data()['data'][0]['items'][0]['lang']);
        wp_update_post(['ID' => $front['de'], 'post_status' => 'draft']);
        $this->assertSame(['front-page' => 2], $this->problems());
    }

    public function test_rights_and_site_health(): void
    {
        $test = apply_filters('site_status_tests', ['direct' => []])['direct']['versolect_translations']['test'];
        $this->assertSame('good', $test()['status']);
        $this->post(['post_type' => 'page', 'post_name' => 'de']);
        $this->assertSame('recommended', $test()['status']);
        $this->assertStringContainsString('page=versolect#/health', $test()['actions']);

        $this->actAs('editor');
        $this->assertSame(403, $this->request('GET', '/health')->get_status());
        $this->assertSame(403, $this->request('POST', '/health/repair', ['id' => 'orphans'])->get_status());
    }

    /** @return array<string, int> */
    private function problems(): array
    {
        $response = $this->request('GET', '/health');
        $this->assertSame(200, $response->get_status());

        return array_column($response->get_data()['data'], 'count', 'id');
    }

    private function repair(string $id): int
    {
        $data = $this->request('POST', '/health/repair', ['id' => $id])->get_data()['data'];
        $this->assertNotContains($id, array_column($data['problems'], 'id'));

        return $data['repaired'];
    }
}
