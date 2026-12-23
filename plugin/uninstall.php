<?php

/**
 * Fired when the plugin is deleted via the WordPress admin.
 *
 * Drops all custom tables and removes all options/transients created
 * by the plugin. This file runs OUTSIDE the plugin bootstrap so no
 * autoloader or WordPress plugin hooks are available — only raw
 * $wpdb and direct SQL.
 *
 * @package Versolect
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// A function, so that its variables are not global.
(static function (): void {
    global $wpdb;

    // ── Drop custom tables ────────────────────────────────────────────────
    $tables = [
        $wpdb->prefix . 'versolect_languages',
        $wpdb->prefix . 'versolect_translation_groups',
        $wpdb->prefix . 'versolect_translation_relations',
        $wpdb->prefix . 'versolect_strings',
        $wpdb->prefix . 'versolect_jobs',
    ];

    foreach ($tables as $table) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The tables of this plugin.
        $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
    }

    // ── Remove options ─────────────────────────────────────────────────────
    $options = [
        'versolect_schema_version',
        'versolect_settings',
        'versolect_string_languages',
        'versolect_stored_strings',
        'versolect_wpml_config',
        'versolect_ai_guidance',
    ];

    foreach ($options as $option) {
        delete_option($option);
    }

    // ── Remove metadata ────────────────────────────────────────────────────
    delete_metadata('post', 0, '_versolect_language', '', true);
    delete_metadata('term', 0, '_versolect_language', '', true);

    // Translated texts of media files, e.g. "versolect_media_de_alt".
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->esc_like('versolect_media_') . '%'
    ));

    // ── Remove transients ──────────────────────────────────────────────────
    delete_transient('versolect_activation_redirect');

    // ── Remove the cron event ──────────────────────────────────────────────
    wp_clear_scheduled_hook('versolect_run_jobs');
})();
