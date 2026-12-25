<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\WordPress;

use Versolect\Core\Plugin;

/**
 * New versions from the releases on GitHub, for the header "Update URI". WordPress installs them, as it does
 * with other plugins: from the dialog with the version, and under Plugins.
 */
final class Updater
{
    private const REPOSITORY = 'nastycodes-Software/Versolect';

    public static function register(): void
    {
        add_filter('update_plugins_github.com', [self::class, 'latest'], 10, 3);
        add_filter('plugins_api', [self::class, 'details'], 10, 3);
        add_action('wp_ajax_versolect_update', [self::class, 'check']);
    }

    /**
     * What the dialog needs, or null for those who must not update plugins.
     *
     * @return ?array{url: string, plugin: string, nonce: string}
     */
    public static function config(): ?array
    {
        return current_user_can('update_plugins') ? [
            'url' => admin_url('admin-ajax.php'),
            'plugin' => plugin_basename(Plugin::file()),
            // The nonce of WordPress for its own action "update-plugin".
            'nonce' => wp_create_nonce('updates'),
        ] : null;
    }

    /**
     * Looks for a new version now. Without this, WordPress does it twice a day.
     */
    public static function check(): void
    {
        check_ajax_referer('updates');
        if (!current_user_can('update_plugins')) {
            wp_send_json_error(null, 403);
        }
        delete_site_transient('update_plugins');
        wp_update_plugins();
        $updates = get_site_transient('update_plugins');
        $file = plugin_basename(Plugin::file());
        $update = $updates->response[$file] ?? null;
        // It is in neither list if GitHub or WordPress.org has not answered.
        if ($update === null && !isset($updates->no_update[$file])) {
            wp_send_json_error();
        }
        wp_send_json_success($update === null ? null : ['version' => $update->new_version, 'url' => $update->url]);
    }

    /**
     * The newest release, also a preview. WordPress compares the versions.
     *
     * @param array<string, mixed> $plugin
     */
    public static function latest(mixed $update, array $plugin, string $file): mixed
    {
        if ($file !== plugin_basename(Plugin::file())) {
            return $update;
        }
        $releases = 'https://github.com/' . self::REPOSITORY . '/releases';
        // The feed, newest first. The API answers only 60 times an hour, for all websites of a server together.
        if (preg_match('~/releases/tag/(v(\d[\w.-]*))"~', self::read("{$releases}.atom"), $found) !== 1) {
            return $update;
        }
        [, $tag, $version] = $found;
        // WordPress refuses a version that this server cannot run, if it knows what the version needs.
        // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Only read, never part of a page.
        $header = self::read('https://raw.githubusercontent.com/' . self::REPOSITORY . "/{$tag}/plugin/plugin.php");
        if (preg_match('/Requires at least: *([\d.]+).*Requires PHP: *([\d.]+)/s', $header, $requires) !== 1) {
            return $update;
        }

        return [
            'slug' => 'versolect',
            'version' => $version,
            'url' => "{$releases}/tag/{$tag}",
            // An update replaces the folder. Behind a link, that would be the source code of a developer.
            'package' => is_link(WP_PLUGIN_DIR . '/' . dirname($file)) ? '' : "{$releases}/download/{$tag}/versolect-{$version}.zip",
            'requires' => $requires[1],
            'requires_php' => $requires[2],
        ];
    }

    /**
     * "View details" under Plugins, which would ask WordPress.org for a plugin with this name.
     */
    public static function details(mixed $result, string $action, object $args): mixed
    {
        if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'versolect') {
            return $result;
        }
        $update = get_site_transient('update_plugins')->response[plugin_basename(Plugin::file())] ?? null;
        $url = $update->url ?? 'https://github.com/' . self::REPOSITORY . '/releases';

        return (object) [
            'name' => 'Versolect',
            'slug' => 'versolect',
            'version' => $update->new_version ?? Plugin::version(),
            'external' => true,
            'sections' => ['changelog' => '<p><a href="' . esc_url($url) . '" target="_blank">' . esc_html($url) . '</a></p>'],
        ];
    }

    /**
     * The answer, or an empty text.
     */
    private static function read(string $url): string
    {
        // Without a name of its own, the request would contain the address of the website.
        $response = wp_remote_get($url, ['user-agent' => 'Versolect']);

        return wp_remote_retrieve_response_code($response) === 200 ? wp_remote_retrieve_body($response) : '';
    }
}
