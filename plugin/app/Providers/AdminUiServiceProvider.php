<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Core\Container\Container;
use Versolect\Core\Plugin;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Infrastructure\WordPress\Request;
use Versolect\Infrastructure\WordPress\Updater;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;

/**
 * The admin page, the panel in the block editor, and the language column in
 * lists of posts.
 */
final class AdminUiServiceProvider implements ServiceProviderInterface
{
    public const PAGE = 'versolect';
    /** Set when the plugin is activated. */
    public const REDIRECT = 'versolect_activation_redirect';

    /** The logo in one color, which WordPress replaces by that of the menu. */
    private const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="2 2 60 60"><path fill="#a7aaad" d="'
        . 'M6 40V23A17 17 0 1 1 23 40ZM43.48 24H58V41A17 17 0 0 1 24.18 43.47A20.5 20.5 0 0 0 43.48 24Z"/></svg>';

    private LanguageManager $languages;
    private SettingsManager $settings;
    private StringManager $strings;

    public function register(Container $container): void
    {
    }

    public function boot(Container $container): void
    {
        /** @var WordPressContextInterface $wp */
        $wp = $container->get(WordPressContextInterface::class);
        $this->languages = $container->get(LanguageManager::class);
        $this->settings = $container->get(SettingsManager::class);
        $this->strings = $container->get(StringManager::class);

        $wp->addAction('admin_init', [$this, 'maybeRedirect'], 1);
        $wp->addAction('admin_menu', [$this, 'registerMenu']);
        $wp->addAction('admin_enqueue_scripts', [$this, 'enqueue']);
        $wp->addAction('enqueue_block_editor_assets', [$this, 'enqueueEditor']);
        $wp->addAction('init', [$this, 'registerBinding']);
        Updater::register();

        foreach ($this->settings->get()->enabledPostTypes as $type) {
            $wp->addFilter("manage_{$type}_posts_columns", [$this, 'addLanguageColumn']);
            $wp->addAction("manage_{$type}_posts_custom_column", [$this, 'renderLanguageColumn'], 10, 2);
        }
    }

    /**
     * Everybody who can write may translate. Languages and settings are only
     * for administrators; the REST API enforces that.
     */
    public function registerMenu(): void
    {
        add_menu_page(
            __('Languages', 'versolect'),
            __('Languages', 'versolect'),
            'edit_posts',
            self::PAGE,
            [$this, 'render'],
            'data:image/svg+xml;base64,' . base64_encode(self::ICON),
            20
        );
    }

    /**
     * Once after the first activation, lead to the setup.
     */
    public function maybeRedirect(): void
    {
        if (get_transient(self::REDIRECT) === false || wp_doing_ajax() || !current_user_can('manage_options')) {
            return;
        }

        delete_transient(self::REDIRECT);

        if ($this->languages->all() === [] && Request::query('activate-multi') === null) {
            wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE));
            exit;
        }
    }

    public function render(): void
    {
        if ($this->built('src/main.tsx') === null) {
            echo '<div class="wrap"><p>'
                . esc_html__('The interface of Versolect has not been built. Run "npm run build" in resources/react.', 'versolect')
                . '</p></div>';

            return;
        }

        echo '<div id="versolect-root" class="versolect-app"></div><div id="versolect-portal" class="versolect-app"></div>';
    }

    public function enqueue(string $hook): void
    {
        if ($hook !== 'toplevel_page_' . self::PAGE) {
            return;
        }

        $files = $this->built('src/main.tsx');

        if ($files === null) {
            return;
        }

        // The names contain a hash. Its other parts load it by exactly this
        // address, so there must be no version in it.
        // phpcs:disable WordPress.WP.EnqueuedResourceParameters.MissingVersion
        wp_enqueue_script('versolect-admin', $files['script'], ['wp-i18n'], null, true);
        wp_enqueue_style('versolect-admin', $files['style'], [], null);
        // phpcs:enable
        // The app fills the page. Its dialogs lie above the admin bar.
        wp_add_inline_style('versolect-admin', 'body.wp-admin #wpcontent{padding-inline-start:0}'
            . 'body.wp-admin #wpbody-content{padding-bottom:0}body.wp-admin #wpfooter{display:none}'
            . '#versolect-portal{position:relative;z-index:100000}');
        $more = [
            // Without texts there is nothing to show in the menu.
            'hasStrings' => $this->strings->all() !== [],
            'version' => Plugin::version(),
            'update' => Updater::config(),
        ];

        if (current_user_can('manage_options')) {
            $more['system'] = ['wordpress' => get_bloginfo('version'), 'php' => PHP_VERSION];
        }

        wp_add_inline_script('versolect-admin', $this->config($more), 'before');
        wp_set_script_translations('versolect-admin', 'versolect', Plugin::path() . '/languages');
        // It loads its parts when they are needed, which only modules can.
        add_filter('wp_script_attributes', static fn (array $attributes): array
            => ($attributes['id'] ?? '') === 'versolect-admin-js' ? ['type' => 'module'] + $attributes : $attributes);
    }

    /**
     * Editors for posts and for the site: translation panel, block bindings
     * and lists of terms in the language of the post.
     */
    public function enqueueEditor(): void
    {
        $base = Plugin::url() . '/resources/assets/dist/assets';
        $version = (string) @filemtime(Plugin::path() . '/resources/assets/dist/assets/editor.js');

        wp_enqueue_script(
            'versolect-editor',
            "{$base}/editor.js",
            [
                'wp-element',
                'wp-plugins',
                'wp-edit-post',
                'wp-editor',
                'wp-data',
                'wp-components',
                'wp-blocks',
                'wp-block-editor',
                'wp-hooks',
                'wp-server-side-render',
                'wp-api-fetch',
                'wp-i18n',
            ],
            $version,
            true
        );

        wp_enqueue_style('versolect-editor', "{$base}/editor.css", [], $version);
        wp_add_inline_script('versolect-editor', $this->config(), 'before');
        wp_set_script_translations('versolect-editor', 'versolect', Plugin::path() . '/languages');
    }

    /**
     * @return array{script: string, style: string}|null
     */
    private function built(string $entry): ?array
    {
        $directory = '/resources/assets/dist/';
        $manifest = Plugin::path() . $directory . 'manifest.json';
        $files = is_readable($manifest) ? json_decode((string) file_get_contents($manifest), true)[$entry] ?? null : null;

        return $files === null ? null : [
            'script' => Plugin::url() . $directory . $files['file'],
            'style' => Plugin::url() . $directory . $files['css'][0],
        ];
    }

    /**
     * What the scripts need to know, as JavaScript.
     *
     * @param array<string, mixed> $more
     */
    private function config(array $more = []): string
    {
        $settings = $this->settings->get();
        $routes = array_map(
            static fn (string $name): string => rest_get_route_for_taxonomy_items($name),
            array_values(array_filter($settings->enabledTaxonomies, 'taxonomy_exists'))
        );

        return 'window.versolectConfig = ' . wp_json_encode($more + [
            'apiUrl' => esc_url_raw(rest_url(Controller::NAMESPACE)),
            'nonce' => wp_create_nonce('wp_rest'),
            'adminUrl' => admin_url(),
            'canManage' => current_user_can('manage_options'),
            'hasAi' => $settings->aiTranslation,
            'defaultLanguage' => $this->languages->default()->code ?? '',
            'postTypes' => $settings->enabledPostTypes,
            'termRoutes' => array_values(array_filter($routes)),
        ], JSON_HEX_TAG) . ';';
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public function addLanguageColumn(array $columns): array
    {
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'title') {
                $new['versolect_language'] = __('Language', 'versolect');
            }
        }
        return $new;
    }

    public function renderLanguageColumn(string $column, int $postId): void
    {
        if ($column !== 'versolect_language') {
            return;
        }

        $code = get_post_meta($postId, '_versolect_language', true);
        $language = is_string($code) && $code !== ''
            ? $this->languages->findByCode($code)
            : $this->languages->default();

        echo $language === null ? '—' : esc_html(trim($language->flag . ' ' . $language->nativeName));
    }

    /**
     * Block bindings source with the language of the current post.
     */
    public function registerBinding(): void
    {
        // Available since WordPress 6.5.
        if (!function_exists('register_block_bindings_source')) {
            return;
        }

        register_block_bindings_source('versolect/language', [
            'label' => __('Language', 'versolect'),
            'uses_context' => ['postId'],
            'get_value_callback' => static function (array $args, \WP_Block $block): ?string {
                $container = Plugin::app()->container();
                $code = $container->get(ContentTranslationService::class)
                    ->getLanguage('post', (int) ($block->context['postId'] ?? 0));

                return $code === null ? null : $container->get(LanguageManager::class)->findByCode($code)?->nativeName;
            },
        ]);
    }
}
