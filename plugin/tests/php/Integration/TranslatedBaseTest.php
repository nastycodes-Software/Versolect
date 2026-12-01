<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

final class TranslatedBaseTest extends IntegrationTestCase
{
    /** @var array<string, string> */
    private array $rules = [];

    protected function setUp(): void
    {
        parent::setUp();
        // WordPress keeps generated rules in here for the rest of the process.
        $this->rules = $GLOBALS['wp_rewrite']->extra_rules_top;
        register_post_type('vl_lamp', ['public' => true, 'has_archive' => true, 'rewrite' => ['slug' => 'lamps']]);
        flush_rewrite_rules(false);
        $this->settings([
            'enabledPostTypes' => ['post', 'page', 'vl_lamp'],
            'slugs' => [
                'post:vl_lamp' => ['de' => 'leuchten', 'en' => 'ignored'],
                'term:category' => ['de' => 'thema'],
                'author' => ['de' => 'autor'],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        unregister_post_type('vl_lamp');
        parent::tearDown();
        $GLOBALS['wp_rewrite']->init();
        $GLOBALS['wp_rewrite']->extra_rules_top = $this->rules;
    }

    public function test_urls_of_a_post_type(): void
    {
        $ids = $this->translated(['en' => 'vl-desk', 'de' => 'vl-tisch', 'fr' => 'vl-bureau'], ['post_type' => 'vl_lamp']);

        $this->assertSame($this->home() . '/lamps/vl-desk/', get_permalink($ids['en']));
        $this->assertSame($this->home() . '/de/leuchten/vl-tisch/', get_permalink($ids['de']));
        $this->assertSame($this->home() . '/fr/lamps/vl-bureau/', get_permalink($ids['fr']));

        $this->assertNull($this->visit('/de/leuchten/vl-tisch/'));
        $this->assertSame($ids['de'], get_queried_object_id());
        $this->assertSame($this->home() . '/lamps/vl-desk/', versolect_alternates()['en']);
        $this->assertSame('/de/leuchten/vl-tisch/', $_SERVER['REQUEST_URI']);
        $this->assertNull(redirect_canonical($this->home() . '/de/leuchten/vl-tisch/', false));

        // The address WordPress would use is not a second one.
        $this->assertSame(
            ['url' => $this->home() . '/de/leuchten/vl-tisch/', 'status' => 301],
            $this->visit('/de/lamps/vl-tisch/')
        );
    }

    public function test_archives(): void
    {
        $this->translated(['en' => 'vl-desk', 'de' => 'vl-tisch'], ['post_type' => 'vl_lamp']);

        $this->assertNull($this->visit('/de/leuchten/'));
        $this->assertTrue(is_post_type_archive('vl_lamp'));
        $this->assertSame($this->home() . '/de/leuchten/', get_post_type_archive_link('vl_lamp'));
        $this->assertSame(
            ['en' => $this->home() . '/lamps/', 'de' => $this->home() . '/de/leuchten/'],
            versolect_alternates()
        );
        $this->assertNull($this->visit('/de/leuchten/page/2/'));
        $this->assertSame(2, get_query_var('paged'));
    }

    public function test_archives_with_a_slug_of_their_own(): void
    {
        register_post_type('vl_lamp', ['public' => true, 'has_archive' => 'all-lamps', 'rewrite' => ['slug' => 'lamps']]);
        flush_rewrite_rules(false);
        $slugs = ['post:vl_lamp' => ['de' => 'leuchten'], 'archive:vl_lamp' => ['de' => 'alle-leuchten']];
        $this->settings(['slugs' => $slugs]);
        $ids = $this->translated(['en' => 'vl-desk', 'de' => 'vl-tisch'], ['post_type' => 'vl_lamp']);

        $this->assertNull($this->visit('/de/alle-leuchten/'));
        $this->assertTrue(is_post_type_archive('vl_lamp'));
        $this->assertSame(
            ['en' => $this->home() . '/all-lamps/', 'de' => $this->home() . '/de/alle-leuchten/'],
            versolect_alternates()
        );
        $this->assertNull($this->visit('/de/alle-leuchten/page/2/'));
        $this->assertSame(2, get_query_var('paged'));
        $this->assertSame(
            ['url' => $this->home() . '/de/alle-leuchten/', 'status' => 301],
            $this->visit('/de/all-lamps/')
        );
        $this->assertSame($this->home() . '/de/leuchten/vl-tisch/', get_permalink($ids['de']));

        $this->actAs('administrator');
        $archive = fn (): ?string => array_column(
            $this->request('GET', '/post-types')->get_data()['data'],
            'archiveBase',
            'slug'
        )['vl_lamp'];
        register_post_type('vl_lamp', [
            'public' => true, 'show_in_rest' => true, 'has_archive' => 'all-lamps', 'rewrite' => ['slug' => 'lamps'],
        ]);
        $this->assertSame('all-lamps', $archive());
        // As the shop of WooCommerce: its page has translations of its own.
        $this->post(['post_type' => 'page', 'post_name' => 'all-lamps']);
        $this->assertNull($archive());
    }

    public function test_terms_and_authors_in_every_url_mode(): void
    {
        $term = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $german = $this->content->createTranslation('term', $term, 'de');
        $author = $this->actAs('author');
        $name = get_userdata($author)->user_nicename;
        $this->translated(['de' => 'vl-artikel'], ['post_category' => [$german], 'post_author' => $author]);
        wp_set_current_user(0);

        $this->assertNull($this->visit("/de/thema/vl-news/"));
        $this->assertSame($german, get_queried_object_id());
        $this->assertNull($this->visit("/de/autor/{$name}/"));
        $this->assertTrue(is_author());
        $this->assertSame($this->home() . "/de/autor/{$name}/", get_author_posts_url($author));

        $this->settings(['urlMode' => 'query']);
        $this->assertNull($this->visit('/thema/vl-news/?lang=de'));
        $this->assertSame($german, get_queried_object_id());

        $this->settings(['urlMode' => 'domain', 'domainMap' => ['de' => 'vl-beispiel.test']]);
        $this->assertNull($this->visit('/thema/vl-news/', 'vl-beispiel.test'));
        $this->assertSame($german, get_queried_object_id());
        $this->assertSame('http://vl-beispiel.test/thema/vl-news/', get_term_link($german));
    }

    public function test_rest_rejects_invalid_slugs(): void
    {
        $this->actAs('administrator');
        $slugs = static fn (string $slug): array => ['slugs' => ['post:vl_lamp' => ['de' => $slug]]];

        $this->assertSame(400, $this->request('PATCH', '/settings', $slugs('a b'))->get_status());
        $response = $this->request('PATCH', '/settings', $slugs('büro/lampen'));
        $this->assertSame('büro/lampen', $response->get_data()['data']['slugs']['post:vl_lamp']['de']);
    }

    public function test_types_for_the_settings(): void
    {
        $this->actAs('administrator');
        $types = array_column($this->request('GET', '/post-types')->get_data()['data'], 'base', 'slug');
        $this->assertSame(['post' => null, 'page' => null, 'wp_block' => null, 'wp_navigation' => null], array_intersect_key(
            $types,
            array_flip(['post', 'page', 'wp_block', 'wp_navigation', 'attachment'])
        ));
        $taxonomies = array_column($this->request('GET', '/taxonomies')->get_data()['data'], 'base', 'slug');
        $this->assertSame('category', $taxonomies['category']);
        $this->actAs('editor');
        $this->assertSame(403, $this->request('GET', '/taxonomies')->get_status());
    }
}
