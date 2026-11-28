<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringManager;

/**
 * Upper limits for database queries, so features do not slow pages down unnoticed.
 */
final class PerformanceTest extends IntegrationTestCase
{
    public function test_pages_need_no_extra_query_to_be_found(): void
    {
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b'], ['post_type' => 'page']);
        $queries = $this->queries(fn () => $this->visit('/de/vl-b/'));
        $this->assertSame($ids['de'], get_queried_object_id());

        $filters = $GLOBALS['wp_filter']['request'];
        unset($GLOBALS['wp_filter']['request']);
        $without = $this->queries(fn () => $this->visit('/de/vl-b/'));
        $GLOBALS['wp_filter']['request'] = $filters;
        $this->assertSame($without, $queries);
    }

    public function test_translated_menu_links_cost_the_same_for_any_number(): void
    {
        $blocks = '';
        $extra = [];

        for ($i = 0; $i < 6; $i++) {
            $page = $this->translated(['en' => "vl-e{$i}", 'de' => "vl-d{$i}"], ['post_type' => 'page'])['en'];
            $blocks .= '<!-- wp:navigation-link {"label":"x","type":"page","kind":"post-type","url":"/x","id":' . $page . '} /-->';
            $render = static fn (): string => do_blocks("<!-- wp:navigation -->{$blocks}<!-- /wp:navigation -->");

            $this->visit('/de/');
            $with = $this->queries($render);
            add_filter('versolect_is_frontend', '__return_false', 99);
            Plugin::app()->container()->get(Router::class)->reset();
            $extra[] = $with - $this->queries($render);
            remove_filter('versolect_is_frontend', '__return_false', 99);
        }

        $this->assertSame($extra[0], $extra[5], implode(' ', $extra));
        $this->assertLessThanOrEqual(5, $extra[5]);
    }

    public function test_translations_in_rest_lists_cost_the_same_for_any_number(): void
    {
        $this->actAs('administrator');
        $GLOBALS['wp_rest_server'] = null;
        rest_get_server();

        for ($i = 0; $i < 5; $i++) {
            $this->translated(['en' => "vl-e{$i}", 'de' => "vl-d{$i}"]);
            wp_insert_term("Vl {$i}", 'category');
        }

        foreach (['posts', 'categories'] as $route) {
            $list = function (string $fields) use ($route): int {
                wp_cache_flush();
                $request = new \WP_REST_Request('GET', "/wp/v2/{$route}");
                $request->set_param('_fields', $fields);

                return $this->queries(function () use ($request, $fields): void {
                    $items = rest_do_request($request)->get_data();
                    $this->assertGreaterThanOrEqual(5, count($items));
                    $this->assertSame(explode(',', $fields), array_keys($items[0]));
                });
            };
            // The translations of the whole list, and the meta of all terms,
            // which WordPress only loads when somebody needs it.
            $this->assertLessThanOrEqual(
                $list('id') + ($route === 'posts' ? 1 : 2),
                $list('id,versolect_language,versolect_translations'),
                $route
            );
        }

        $GLOBALS['wp_rest_server'] = null;
    }

    public function test_translated_strings_need_one_query_and_none_without_translations(): void
    {
        $read = static fn (): array => [get_bloginfo('name'), get_option('time_format'), get_option('date_format')];
        $visit = function (string $path) use ($read): void {
            $this->visit($path);
            // The router asks for the languages once per request.
            $read();
        };
        $visit('/de/');
        $without = $this->queries($read);
        $this->assertSame(1, $without, 'all options at once');

        $strings = Plugin::app()->container()->get(StringManager::class);
        $strings->save(TranslatableString::key('WordPress', 'blogname'), 'de', 'Seite');
        $strings->save(TranslatableString::key('WordPress', 'date_format'), 'de', 'j. F Y');
        $this->assertSame($without + 1, $this->queries($read));
        $visit('/fr/');
        $this->assertSame($without, $this->queries($read));
    }

    /** Queries with an empty object cache. */
    private function queries(callable $action): int
    {
        wp_cache_flush();
        $before = $GLOBALS['wpdb']->num_queries;
        $action();

        return $GLOBALS['wpdb']->num_queries - $before;
    }
}
