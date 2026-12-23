<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Content\NewContentScreens;
use Versolect\Core\Plugin;
use Versolect\Domains\Translation\Services\NewContentLanguage;

final class AdminScreenTest extends IntegrationTestCase
{
    private NewContentScreens $screens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->screens = Plugin::app()->container()->get(NewContentScreens::class);
    }

    protected function tearDown(): void
    {
        $_POST = [];
        unset($GLOBALS['pagenow'], $GLOBALS['post'], $_SERVER['HTTP_REFERER']);
        $GLOBALS['wp_current_filter'] = [];
        parent::tearDown();
    }

    public function test_coverage_counts_content_nobody_has_translated(): void
    {
        global $wpdb;
        $this->settings(['enabledPostTypes' => ['page'], 'enabledTaxonomies' => []]);
        $before = $this->report();
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b'], ['post_type' => 'page']);
        $new = $this->post(['post_type' => 'page', 'post_title' => 'Vl old']);
        // As it was before Versolect was installed.
        $wpdb->delete("{$wpdb->prefix}versolect_translation_relations", ['object_id' => $new]);
        delete_post_meta($new, '_versolect_language');
        wp_cache_flush();

        $after = $this->report();
        $this->assertSame(2, $after['types'][0]['total'] - $before['types'][0]['total']);
        $this->assertSame(2, $after['types'][0]['translated']['en'] - $before['types'][0]['translated']['en']);
        $this->assertSame(1, $after['types'][0]['translated']['de']);
        $this->assertSame(0, $after['types'][0]['outdated']['de']);
        $this->assertSame(intdiv(100, $after['groups']), $after['coverage'][1]['percent']);

        // The original changes later.
        $wpdb->update($wpdb->posts, ['post_modified_gmt' => '2099-01-01 00:00:00'], ['ID' => $ids['en']]);
        $this->assertSame(1, $this->report()['types'][0]['outdated']['de']);
        $this->actAs('editor');
        $find = fn (array $filter): array => $this->request('GET', '/content', $filter + ['originals' => true])->get_data()['data']['items'];
        $this->assertSame([[$ids['en'], ['de']]], array_map(
            static fn (array $item): array => [$item['objectId'], $item['outdated']],
            $find(['outdated' => 'de'])
        ));
        $this->assertSame([], $find(['outdated' => 'fr']));
        $this->assertSame([], $find(['drafts' => 'de']));

        // A copy of the original is no translation yet, and not outdated either.
        $this->content->createTranslation('post', $new, 'de');
        $type = $this->report()['types'][0];
        $this->assertSame([1, 1, 1], [$type['translated']['de'], $type['drafts']['de'], $type['outdated']['de']]);
        $this->assertSame([[$new, ['de'], []]], array_map(
            static fn (array $item): array => [$item['objectId'], $item['drafts'], $item['outdated']],
            $find(['drafts' => 'de'])
        ));

        $this->assertNotContains($ids['de'], array_column($find([]), 'objectId'), 'only originals');
        $this->assertContains($new, array_column($find([]), 'objectId'));

        wp_trash_post($ids['de']);
        $this->assertSame([0, 0], [$this->report()['types'][0]['translated']['de'], $this->report()['types'][0]['outdated']['de']]);
        $this->assertSame([], $find(['outdated' => 'de']));
    }

    public function test_new_posts_start_in_the_chosen_language(): void
    {
        $_GET['versolect_lang'] = 'de';
        $this->screens->start();
        $draft = $this->post(['post_status' => 'auto-draft', 'post_title' => 'Auto Draft']);
        Plugin::app()->container()->get(NewContentLanguage::class)->pop();

        $this->assertNull($this->relationLanguage('post', $draft), 'nothing in the statistics yet');
        $this->assertSame('de', $this->content->getLanguage('post', $draft));
        wp_update_post(['ID' => $draft, 'post_status' => 'publish', 'post_title' => 'Neu']);
        $this->assertSame('de', $this->relationLanguage('post', $draft));

        $GLOBALS['pagenow'] = 'edit.php';
        $this->assertStringContainsString('versolect_lang=de', admin_url('post-new.php?post_type=page'));
        $_GET['versolect_lang'] = 'xx';
        $this->assertStringNotContainsString('versolect_lang', admin_url('post-new.php'));
    }

    public function test_boxes_for_terms_follow_the_post(): void
    {
        $english = wp_insert_term('Vl EN', 'category')['term_id'];
        $_POST['versolect_language'] = 'de';
        $this->screens->start();
        $german = wp_insert_term('Vl DE', 'category')['term_id'];
        Plugin::app()->container()->get(NewContentLanguage::class)->pop();
        $this->assertSame('de', $this->relationLanguage('term', $german));

        $post = $this->post();
        $this->content->setLanguage('post', $post, 'de');
        $names = static fn (array $args = []): array
            => get_terms(['taxonomy' => 'category', 'hide_empty' => false, 'fields' => 'ids'] + $args);
        $this->assertContains($english, $names());

        $GLOBALS['pagenow'] = 'post.php';
        $GLOBALS['post'] = get_post($post);
        $this->assertContains($german, $names());
        $this->assertNotContains($english, $names());
        $this->assertSame([$english], $names(['include' => [$english]]), 'terms the post has stay visible');

        // Suggestions for tags come with a request of their own.
        $GLOBALS['pagenow'] = 'admin-ajax.php';
        unset($GLOBALS['post']);
        $suggest = function (string $page) use ($names): array {
            $_SERVER['HTTP_REFERER'] = admin_url($page);
            $GLOBALS['wp_current_filter'][] = 'wp_ajax_ajax-tag-search';
            $found = $names(['name__like' => 'Vl ']);
            array_pop($GLOBALS['wp_current_filter']);

            return $found;
        };
        $this->assertSame([$german], $suggest("post.php?post={$post}&action=edit"));
        $this->assertSame([$german], $suggest('post-new.php?versolect_lang=de'));
        $this->assertSame([$english], $suggest('post-new.php'));
        $this->assertEqualsCanonicalizing([$english, $german], $suggest('edit.php'));

        ob_start();
        $this->screens->field();
        $this->assertStringContainsString('<option value="de">Deutsch</option>', (string) ob_get_clean());
    }

    public function test_only_administrators_see_the_versions_of_the_server(): void
    {
        $config = function (string $role): string {
            $this->actAs($role);
            unset($GLOBALS['wp_scripts']);
            set_current_screen('toplevel_page_versolect');
            do_action('admin_enqueue_scripts', 'toplevel_page_versolect');
            unset($GLOBALS['current_screen']);

            return implode('', wp_scripts()->get_data('versolect-admin', 'before') ?: []);
        };

        $this->assertStringContainsString('"php":"' . PHP_VERSION . '"', $config('administrator'));
        $editor = $config('editor');
        $this->assertStringContainsString('"version":"' . Plugin::version() . '"', $editor);
        $this->assertStringNotContainsString(PHP_VERSION, $editor);
    }

    public function test_setup(): void
    {
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->prefix}versolect_languages");
        wp_cache_flush();
        $languages = [
            'de_AT' => ['language' => 'de_AT', 'english_name' => 'German (Austria)', 'native_name' => 'Deutsch (Österreich)', 'iso' => [1 => 'de']],
            'ary' => ['language' => 'ary', 'english_name' => 'Moroccan Arabic', 'native_name' => 'العربية المغربية', 'iso' => [1 => 'ar', 3 => 'ary']],
        ];
        // Instead of a request to wordpress.org.
        add_filter('pre_site_transient_available_translations', $fake = static fn (): array => $languages);

        $this->actAs('editor');
        $this->assertSame(403, $this->request('GET', '/catalog')->get_status());
        $this->assertSame(403, $this->request('POST', '/setup', ['locales' => ['de_DE']])->get_status());

        $this->actAs('administrator');
        $catalog = array_column($this->request('GET', '/catalog')->get_data()['data']['languages'], null, 'locale');
        $this->assertSame(['de-at', '🇦🇹', false], [$catalog['de_AT']['code'], $catalog['de_AT']['flag'], $catalog['de_AT']['isRtl']]);
        $this->assertSame(['ary', '', true], [$catalog['ary']['code'], $catalog['ary']['flag'], $catalog['ary']['isRtl']]);
        $this->assertTrue($catalog['en_US']['hasPack']);
        $this->assertSame(array_unique(array_column($catalog, 'code')), array_column($catalog, 'code'));

        $this->assertSame(422, $this->request('POST', '/setup', ['locales' => ['xx_XX']])->get_status());
        $setup = ['locales' => ['de_AT', 'en_US'], 'urlMode' => 'query', 'postTypes' => ['page']];

        for ($i = 0; $i < 2; $i++) {
            $this->assertSame(['de-at', 'en'], $this->request('POST', '/setup', $setup)->get_data()['data']['languages']);
        }

        $all = $this->request('GET', '/languages')->get_data()['data'];
        $this->assertSame([['de-at', true], ['en', false]], array_map(
            static fn (array $language): array => [$language['code'], $language['isDefault']],
            $all
        ));
        $settings = $this->request('GET', '/settings')->get_data()['data'];
        $this->assertSame(['query', ['page']], [$settings['urlMode'], $settings['enabledPostTypes']]);
        $this->assertSame(200, $this->request('POST', '/languages/en/pack')->get_status(), 'always there');
        remove_filter('pre_site_transient_available_translations', $fake);
    }

    /** @return array<string, mixed> */
    private function report(): array
    {
        $this->actAs('editor');

        return $this->request('GET', '/content/statistics')->get_data()['data'];
    }
}
