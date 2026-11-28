<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

final class RestFieldsTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The fields know the languages that exist when the API starts.
        $this->restart();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $GLOBALS['wp_rest_server'] = null;
    }

    public function test_a_translation_is_created_with_one_request(): void
    {
        $this->actAs('editor');
        $english = $this->post(['post_title' => 'Team', 'post_name' => 'vl-team']);
        $response = $this->core('POST', '/wp/v2/posts', [
            'title' => 'Team', 'slug' => 'vl-team', 'status' => 'publish',
            'versolect_language' => 'de', 'versolect_translations' => ['en' => $english],
        ]);

        $this->assertSame(201, $response->get_status(), (string) wp_json_encode($response->get_data()));
        $german = $response->get_data()['id'];
        $this->assertSame('vl-team', $response->get_data()['slug'], 'the slug is free in German');
        $this->assertSame('de', $response->get_data()['versolect_language']);
        $this->assertSame(['en' => $english, 'de' => $german], (array) $response->get_data()['versolect_translations']);
        $this->assertTrue($this->content->getTranslations('post', $german)['en']['isOriginal']);

        // The next request is not affected.
        $plain = $this->core('POST', '/wp/v2/posts', ['title' => 'Next', 'status' => 'publish'])->get_data();
        $this->assertSame('en', $plain['versolect_language']);
    }

    public function test_terms(): void
    {
        $this->actAs('administrator');

        foreach (['categories' => 'category', 'tags' => 'post_tag'] as $route => $taxonomy) {
            $english = wp_insert_term('Vl Name', $taxonomy, ['slug' => 'vl-name'])['term_id'];
            $response = $this->core('POST', "/wp/v2/{$route}", [
                'name' => 'Vl Name', 'slug' => 'vl-name', 'versolect_language' => 'de', 'versolect_translations' => ['en' => $english],
            ]);
            $this->assertSame(201, $response->get_status(), (string) wp_json_encode($response->get_data()));
            $this->assertSame('vl-name', $response->get_data()['slug']);
            $this->assertSame($response->get_data()['id'], versolect_translation($english, 'de', 'term'));
        }
    }

    public function test_links_can_be_changed(): void
    {
        $this->actAs('editor');
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $new = $this->post(['post_name' => 'vl-c']);
        $change = fn (int $id, array $params): \WP_REST_Response => $this->core('POST', "/wp/v2/posts/{$id}", $params);

        $this->assertSame(200, $change($ids['en'], ['versolect_translations' => ['de' => $new]])->get_status());
        $this->assertSame($new, versolect_translation($ids['en'], 'de'), 'replaces the old one');
        $this->assertSame(['de' => $ids['de']], versolect_translations($ids['de']));
        $this->assertSame('de', $this->content->getLanguage('post', $new));

        $change($ids['en'], ['versolect_translations' => ['de' => 0]]);
        $this->assertNull(versolect_translation($ids['en'], 'de'));

        $change($ids['en'], ['versolect_translations' => ['de' => $new]]);
        $this->assertSame(422, $change($new, ['versolect_language' => 'en'])->get_status(), 'the group already has English');
        $this->assertSame(422, $change($new, ['versolect_translations' => ['fr' => $new]])->get_status());
        $this->assertSame(400, $change($new, ['versolect_language' => 'it'])->get_status());
        $this->assertSame(400, $change($new, ['versolect_translations' => ['it' => 1]])->get_status());
    }

    public function test_rights(): void
    {
        $foreign = $this->post(['post_author' => 1]);
        $hidden = $this->content->createTranslation('post', $foreign, 'de');
        $author = $this->actAs('author');
        $own = $this->post(['post_author' => $author]);

        $response = $this->core('POST', "/wp/v2/posts/{$own}", ['versolect_translations' => ['fr' => $foreign]]);
        $this->assertSame(422, $response->get_status());
        $this->assertSame('en', $this->content->getLanguage('post', $foreign));
        $this->assertSame(['en' => $foreign], (array) $this->core('GET', "/wp/v2/posts/{$foreign}")->get_data()['versolect_translations'], 'hides drafts');

        $list = fn (array $params): array => $this->request('GET', '/content', $params)->get_data()['data'];
        $this->assertSame([$own], array_column($list(['missing' => 'fr'])['items'], 'objectId'), 'authors see their own posts');
        $this->assertSame([], $list(['objectType' => 'term'])['items'], 'authors may not edit terms');
        $this->actAs('editor');
        $this->assertContains($hidden, array_column($list(['lang' => 'de'])['items'], 'objectId'));
        $this->assertSame(1, $list(['lang' => 'de', 'per_page' => 1])['total']);
        $this->assertContains((int) get_option('default_category'), array_column($list(['objectType' => 'term', 'missing' => 'de'])['items'], 'objectId'));
        $this->assertNotContains((int) get_option('default_category'), array_column($list(['objectType' => 'term', 'missing' => 'en'])['items'], 'objectId'));

        register_post_type('vl_secret', ['public' => true, 'capability_type' => 'vl_secret', 'map_meta_cap' => true]);
        $this->settings(['enabledPostTypes' => ['post', 'vl_secret']]);
        $secret = $this->post(['post_type' => 'vl_secret']);
        $this->assertNotContains($secret, array_column($list([])['items'], 'objectId'), 'a type with its own rights');
        $this->assertSame([], $list(['subtype' => 'vl_secret'])['items']);
        unregister_post_type('vl_secret');

        $this->actAs('subscriber');
        $this->assertSame(403, $this->request('GET', '/content')->get_status());
    }

    public function test_content_can_be_created_in_a_language(): void
    {
        $this->post(['post_name' => 'vl-same']);
        $id = versolect_in_language('de', fn (): int => $this->post(['post_name' => 'vl-same']));
        $this->assertSame(['de', 'vl-same'], [$this->content->getLanguage('post', $id), get_post($id)->post_name]);
        $this->assertSame('en', $this->content->getLanguage('post', $this->post()));
        $this->expectExceptionMessage('not configured');
        versolect_in_language('it', static fn (): bool => true);
    }

    private function restart(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        rest_get_server();
    }

    /** @param array<string, mixed> $params */
    private function core(string $method, string $route, array $params = []): \WP_REST_Response
    {
        $request = new \WP_REST_Request($method, $route);
        $request->set_body_params($params);

        return rest_do_request($request);
    }
}
