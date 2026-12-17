<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

final class RestPermissionTest extends IntegrationTestCase
{
    /** @return iterable<string, array{string, string, array<string, mixed>}> */
    public static function adminRoutes(): iterable
    {
        yield 'read settings' => ['GET', '/settings', []];
        yield 'write settings' => ['PATCH', '/settings', ['urlMode' => 'domain']];
        yield 'create language' => ['POST', '/languages', ['code' => 'es', 'locale' => 'es_ES', 'nativeName' => 'Español']];
        yield 'update language' => ['PATCH', '/languages/de', ['nativeName' => 'X']];
        yield 'delete language' => ['DELETE', '/languages/de', []];
        yield 'default language' => ['POST', '/languages/default', ['code' => 'de']];
        yield 'reorder' => ['POST', '/languages/reorder', ['order' => ['de' => 0]]];
    }

    /** @param array<string, mixed> $params */
    #[DataProvider('adminRoutes')]
    public function test_only_administrators_manage_the_platform(string $method, string $route, array $params): void
    {
        // A valid nonce must never replace the capability.
        $_REQUEST['_wpnonce'] = wp_create_nonce('wp_rest');
        try {
            self::assertSame(401, $this->request($method, $route, $params)->get_status());
            foreach (['subscriber', 'editor'] as $role) {
                $this->actAs($role);
                $_REQUEST['_wpnonce'] = wp_create_nonce('wp_rest');
                self::assertSame(403, $this->request($method, $route, $params)->get_status(), $role);
            }
        } finally {
            unset($_REQUEST['_wpnonce']);
        }

        $this->actAs('administrator');
        self::assertLessThan(300, $this->request($method, $route, $params)->get_status());
    }

    public function test_authors_can_only_translate_their_own_posts(): void
    {
        $foreign = $this->post();
        $author = $this->actAs('author');
        $own = $this->post(['post_author' => $author]);

        $body = static fn (int $id): array => ['objectType' => 'post', 'objectId' => $id, 'targetLang' => 'de'];
        self::assertSame(403, $this->request('POST', '/content/translate', $body($foreign))->get_status());
        self::assertSame(201, $this->request('POST', '/content/translate', $body($own))->get_status());

        $bulk = $this->request('POST', '/content/bulk-translate', [
            'objectType' => 'post', 'objectIds' => [$foreign, $own], 'targetLangs' => ['fr'],
        ])->get_data()['data'];
        self::assertArrayHasKey('error', $bulk[0]);
        self::assertArrayHasKey('newId', $bulk[1]);
    }

    public function test_media_metadata_requires_access_to_the_attachment(): void
    {
        $id = wp_insert_attachment(['post_title' => 'x', 'post_mime_type' => 'image/png', 'post_status' => 'inherit']);
        $this->actAs('subscriber');
        self::assertSame(403, $this->request('POST', "/media/$id/translations", ['lang' => 'de', 'alt' => 'x'])->get_status());

        $this->actAs('administrator');
        $response = $this->request('POST', "/media/$id/translations", ['lang' => 'de', 'alt' => 'Bild <script>x</script>']);
        self::assertSame('Bild', $response->get_data()['data']['alt']);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->actAs('administrator');

        self::assertSame(400, $this->request('PATCH', '/settings', ['urlMode' => 'HACKED'])->get_status());
        self::assertSame(400, $this->request('POST', '/languages', ['code' => '../x', 'locale' => 'x', 'nativeName' => 'x'])->get_status());
        self::assertSame(422, $this->request('DELETE', '/languages/en')->get_status(), 'default language');
        self::assertSame(404, $this->request('DELETE', '/languages/xx')->get_status());
        self::assertSame(422, $this->request('PATCH', '/languages/de', ['fallbackCode' => 'xx'])->get_status());
    }

    public function test_fallback_language_is_kept(): void
    {
        $this->actAs('administrator');
        $this->request('PATCH', '/languages/de', ['fallbackCode' => 'fr']);
        wp_cache_flush();

        self::assertSame('fr', $this->request('GET', '/languages/de')->get_data()['data']['fallbackCode']);
    }

    public function test_errors_have_the_language_of_the_user(): void
    {
        $this->actAs('administrator');
        $message = fn (): string => $this->request('POST', '/languages', ['code' => 'de', 'locale' => 'de_DE', 'nativeName' => 'Deutsch'])
            ->get_data()['message'];

        $this->assertSame('Language "de" already exists.', $message());

        remove_filter('gettext_versolect', [IntegrationTestCase::class, 'original']);
        load_textdomain('versolect', dirname(__DIR__, 3) . '/languages/versolect-de_DE.mo', determine_locale());
        $german = $message();
        unload_textdomain('versolect', true);
        load_plugin_textdomain('versolect', false, 'versolect/languages');
        $this->assertSame('Die Sprache „de“ gibt es bereits.', $german);
    }
}
