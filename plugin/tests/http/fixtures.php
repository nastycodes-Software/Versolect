<?php

/**
 * Test content for bin/test-http.sh. Run by WP-CLI: up | down | mode <mode> |
 * queue | queued.
 *
 * Somebody may be using the site at the same time, so "down" removes only what
 * "up" created and keeps settings that were changed in between.
 */

declare(strict_types=1);

use Versolect\Core\Plugin;
use Versolect\Domains\Jobs\Contracts\JobQueueInterface;
use Versolect\Domains\Jobs\Handlers\TranslateHandler;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Domains\Translation\Services\ContentTranslationService;

const VERSOLECT_HTTP_MARK = '_vl_http_test';
const VERSOLECT_HTTP_STATE = 'versolect_http_test';

global $wpdb;
$container = Plugin::app()->container();
$languages = $container->get(LanguageManager::class);
$content = $container->get(ContentTranslationService::class);
$strings = $container->get(StringManager::class);
$titleKey = static fn (): string => array_column($strings->all(), 'key', 'name')['blogname'];

switch ($args[0] ?? '') {
    case 'up':
        if ($languages->all() !== [] || get_option(VERSOLECT_HTTP_STATE) !== false) {
            WP_CLI::error('This site already has languages. The HTTP tests need a site without any.');
        }

        $settings = get_option('versolect_settings');
        $created = [
            $languages->create(['code' => 'en', 'locale' => 'en_US', 'nativeName' => 'English'])->id,
            $languages->create(['code' => 'de', 'locale' => 'de_DE', 'nativeName' => 'Deutsch'])->id,
            $languages->create(['code' => 'ar', 'locale' => 'ar', 'nativeName' => 'العربية', 'isRtl' => true])->id,
        ];
        $term = (int) wp_insert_term('VL HTTP Topic', 'category', ['slug' => 'vl-http-topic'])['term_id'];
        $terms = [$term, $content->createTranslation('term', $term, 'de')];
        update_option(VERSOLECT_HTTP_STATE, [
            'languages' => $created,
            'terms' => $terms,
            'stringLanguages' => get_option('versolect_string_languages'),
            'before' => $settings,
            'ours' => $settings,
        ], false);
        $posts = [
            ['en', 'page', 'vl-http-about', 'About'],
            ['de', 'page', 'vl-http-ueber', 'Über uns'],
            ['en', 'post', 'vl-http-news', 'News'],
            ['de', 'post', 'vl-http-neues', 'Neues'],
        ];
        $ids = [];

        foreach ($posts as [$code, $type, $slug, $title]) {
            $id = wp_insert_post([
                'post_type' => $type,
                'post_name' => $slug,
                'post_title' => $title,
                'post_status' => 'publish',
                'post_content' => '<!-- wp:shortcode -->[versolect_switcher]<!-- /wp:shortcode -->',
                'meta_input' => [VERSOLECT_HTTP_MARK => 1],
            ]);
            $content->setLanguage('post', $id, $code);
            $ids[$type][$code] = $id;
        }

        $content->link('post', $ids['page']['en'], $ids['page']['de'], 'de');
        $content->link('post', $ids['post']['en'], $ids['post']['de'], 'de');
        wp_set_post_categories($ids['post']['de'], [$terms[1]]);

        $strings->save($titleKey(), 'de', 'VL HTTP Titel');

        // One address and one menu for two languages.
        $team = wp_insert_post([
            'post_type' => 'page',
            'post_name' => 'vl-http-team',
            'post_title' => 'Team EN',
            'post_status' => 'publish',
            'post_content' => '<!-- wp:navigation --><!-- wp:navigation-link {"label":"About us","type":"page","kind":"post-type",'
                . '"url":"' . get_permalink($ids['page']['en']) . '","id":' . $ids['page']['en'] . '} /--><!-- /wp:navigation -->',
            'meta_input' => [VERSOLECT_HTTP_MARK => 1],
        ]);
        $german = $content->createTranslation('post', $team, 'de');
        wp_update_post(['ID' => $german, 'post_title' => 'Team DE', 'post_name' => 'vl-http-team', 'post_status' => 'publish']);
        break;

    case 'mode':
        $container->get(SettingsManager::class)->update([
            'urlMode' => $args[1],
            'domainMap' => ['de' => 'vl-http-beispiel.test'],
            'hideDefaultPrefix' => ($args[2] ?? 'hide') === 'hide',
            'detectBrowserLanguage' => true,
            'slugs' => ['term:category' => ['de' => 'vl-http-thema']],
        ]);
        update_option(VERSOLECT_HTTP_STATE, ['ours' => get_option('versolect_settings')] + get_option(VERSOLECT_HTTP_STATE), false);
        break;

    case 'queue':
        $team = get_page_by_path('vl-http-team');
        $container->get(Scheduler::class)->push(TranslateHandler::type(), [
            ['objectType' => 'post', 'objectId' => $team->ID, 'languages' => ['ar']],
        ]);
        break;

    case 'queued':
        $translations = $content->getTranslations('post', get_page_by_path('vl-http-team')->ID);
        echo array_sum($container->get(JobQueueInterface::class)->counts()), ' jobs, ', implode(' ', array_keys($translations));
        break;

    case 'down':
        $state = get_option(VERSOLECT_HTTP_STATE);

        if ($state === false) {
            // Nothing was created.
            break;
        }

        $strings->save($titleKey(), 'de', '');

        foreach (get_posts(['post_type' => 'any', 'post_status' => 'any', 'meta_key' => VERSOLECT_HTTP_MARK, 'numberposts' => -1, 'fields' => 'ids']) as $id) {
            wp_delete_post($id, true);
        }

        update_option('versolect_string_languages', $state['stringLanguages']);

        foreach ($state['terms'] as $id) {
            wp_delete_term($id, 'category');
        }

        foreach ($state['languages'] as $id) {
            $wpdb->delete($wpdb->prefix . 'versolect_languages', ['id' => $id]);
        }

        if (get_option('versolect_settings') === $state['ours']) {
            $state['before'] === false
                ? delete_option('versolect_settings')
                : update_option('versolect_settings', $state['before']);
        }

        delete_option(VERSOLECT_HTTP_STATE);
        // WordPress rebuilds this cache when it needs it.
        delete_option('category_children');
        wp_cache_flush();
        break;
}
