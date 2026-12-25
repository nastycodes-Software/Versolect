<?php

/**
 * Plugin Name:       Versolect
 * Plugin URI:        https://versolect.nasty.codes
 * Description:       Next generation multilingual platform for WordPress.
 * Version:           0.1.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            nasty.codes Software
 * Author URI:        https://nasty.codes
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       versolect
 * Domain Path:       /languages
 * Update URI:        https://github.com/nastycodes-Software/Versolect
 *
 * @package Versolect
 */

declare(strict_types=1);

namespace Versolect;

use Versolect\Core\Plugin as Bootstrap;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Providers\AdminUiServiceProvider;

defined('ABSPATH') || exit;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/app/functions.php';

/**
 * Boot the platform once WordPress is fully loaded so that the $wpdb global
 * and pluggable functions are guaranteed to exist.
 */
add_action('plugins_loaded', static function (): void {
    Bootstrap::boot();
}, 5);

/**
 * Create the database schema on activation.
 */
register_activation_hook(__FILE__, static function (): void {
    Bootstrap::migrate();
    Bootstrap::app()->container()->get(Scheduler::class)->resume();

    set_transient(AdminUiServiceProvider::REDIRECT, true, 30);
});

/**
 * Pending jobs stay stored and continue after the next activation.
 */
register_deactivation_hook(__FILE__, static function (): void {
    wp_clear_scheduled_hook(Scheduler::HOOK);
});
