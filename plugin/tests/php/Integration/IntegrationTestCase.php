<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Frontend\LanguageLinks;
use Versolect\Frontend\Redirects;
use Versolect\Tests\Support\FakeAiProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs each test in a transaction on the real site and rolls it back. Tests
 * must not run DDL (CREATE, ALTER, TRUNCATE): MySQL would commit implicitly.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected ContentTranslationService $content;
    protected LanguageManager $languages;
    private int $knownErrors = 0;
    /** @var array<string, mixed> */
    private array $server = [];

    protected function setUp(): void
    {
        global $wpdb;

        $this->server = $_SERVER;
        FakeAiProvider::isolate();
        $this->knownErrors = count($GLOBALS['EZSQL_ERROR'] ?? []);
        $container = Plugin::app()->container();
        $this->content = $container->get(ContentTranslationService::class);
        $this->languages = $container->get(LanguageManager::class);

        // If anything fails before tearDown(), PHPUnit does not call it. Another
        // START TRANSACTION would then commit the DELETEs below.
        $wpdb->query('ROLLBACK');
        $wpdb->query('SET autocommit = 0');
        $wpdb->query('START TRANSACTION');
        $wpdb->query("DELETE FROM {$wpdb->prefix}versolect_languages");
        $wpdb->query("DELETE FROM {$wpdb->prefix}versolect_translation_relations");
        $wpdb->query("DELETE FROM {$wpdb->prefix}versolect_translation_groups");
        $wpdb->query("DELETE FROM {$wpdb->prefix}versolect_strings");
        $wpdb->query("DELETE FROM {$wpdb->prefix}versolect_jobs");
        wp_cache_flush();
        delete_option('versolect_settings');
        update_option('versolect_string_languages', []);

        $this->languages->create(['code' => 'en', 'locale' => 'en_US', 'nativeName' => 'English']);
        $this->languages->create(['code' => 'de', 'locale' => 'de_DE', 'nativeName' => 'Deutsch']);
        $this->languages->create(['code' => 'fr', 'locale' => 'fr_FR', 'nativeName' => 'Français']);
        // Hashing the passwords of test users took most of the time.
        add_filter('wp_hash_password_options', static fn (): array => ['cost' => 4]);
        // Messages are compared in English, whatever the language of the site is.
        add_filter('gettext_versolect', [self::class, 'original'], 10, 2);
        wp_set_current_user(0);
        // As WP-CLI starts. Switching users turns the filters on.
        kses_remove_filters();
    }

    public static function original(string $translated, string $original): string
    {
        return $original;
    }

    protected function assertPostConditions(): void
    {
        // WordPress hides failed queries, and an empty list looks like a result.
        self::assertSame([], array_column(array_slice($GLOBALS['EZSQL_ERROR'] ?? [], $this->knownErrors), 'error_str'));
    }

    protected function tearDown(): void
    {
        global $wpdb;

        wp_set_current_user(0);
        remove_filter('versolect_is_frontend', '__return_true');
        remove_filter('gettext_versolect', [self::class, 'original']);
        unset($GLOBALS['wp_actions']['template_redirect']);
        $_SERVER = $this->server;
        $_GET = [];
        Plugin::app()->container()->get(Router::class)->reset();
        $wpdb->query('ROLLBACK');
        $wpdb->query('SET autocommit = 1');
        wp_cache_flush();
    }

    /** @param array<string, mixed> $data */
    protected function post(array $data = []): int
    {
        $id = wp_insert_post(wp_slash($data + [
            'post_title' => 'Hello',
            'post_content' => 'World',
            'post_status' => 'publish',
        ]), true);
        self::assertIsInt($id);

        return $id;
    }

    /**
     * Create one published translation per language.
     *
     * @param array<string, string> $slugs Language code => slug.
     * @param array<string, mixed>  $data
     * @return array<string, int>
     */
    protected function translated(array $slugs, array $data = []): array
    {
        $ids = [];

        foreach ($slugs as $code => $slug) {
            $ids[$code] = $this->post(['post_name' => $slug, 'post_title' => $slug] + $data);
            $this->content->setLanguage('post', $ids[$code], $code);

            if (count($ids) > 1) {
                $this->content->link('post', (int) reset($ids), $ids[$code], $code);
            }
        }

        return $ids;
    }

    /** @param array<string, mixed> $changes */
    protected function settings(array $changes): void
    {
        Plugin::app()->container()->get(SettingsManager::class)->update($changes);
    }

    /**
     * Let WordPress resolve a front-end request up to template_redirect.
     *
     * @return array{url: string, status: int}|null The redirect Versolect wants.
     */
    protected function visit(string $path, ?string $host = null): ?array
    {
        global $wp, $wp_query, $wp_the_query;

        $_GET = [];
        parse_str((string) parse_url('http://x' . $path, PHP_URL_QUERY), $_GET);
        $_SERVER['REQUEST_URI'] = $path;
        $_SERVER['PHP_SELF'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_HOST'] = $host ?? (string) parse_url($this->home(), PHP_URL_HOST);
        $_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'];
        unset($GLOBALS['wp_actions']['template_redirect']);
        add_filter('versolect_is_frontend', '__return_true');

        $container = Plugin::app()->container();
        $container->get(Router::class)->reset();
        $container->get(LanguageLinks::class)->reset();

        $wp_the_query = new \WP_Query();
        $wp_query = $wp_the_query;
        $vars = $wp->public_query_vars;
        $wp = new \WP();
        $wp->public_query_vars = $vars;
        $wp->main();
        $GLOBALS['wp_actions']['template_redirect'] = 1;

        return $container->get(Redirects::class)->target();
    }

    protected function home(): string
    {
        return rtrim((string) get_option('home'), '/');
    }

    protected function actAs(string $role): int
    {
        $id = wp_insert_user([
            'user_login' => 'vl_' . $role . '_' . wp_generate_password(8, false),
            'user_pass' => wp_generate_password(),
            'role' => $role,
        ]);
        self::assertIsInt($id);
        wp_set_current_user($id);

        return $id;
    }

    /** @param array<string, mixed> $params */
    protected function request(string $method, string $route, array $params = []): \WP_REST_Response
    {
        $request = new \WP_REST_Request($method, '/versolect/v1' . $route);
        foreach ($params as $key => $value) {
            $request->set_param($key, $value);
        }

        return rest_do_request($request);
    }

    protected function relationLanguage(string $type, int $id): ?string
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare(
            "SELECT language_code FROM {$wpdb->prefix}versolect_translation_relations WHERE object_type = %s AND object_id = %d",
            $type,
            $id
        ));
    }
}
