<?php

/**
 * Entry point for the integration tests. Executed by WP-CLI, so WordPress and
 * the plugin are already loaded. See bin/test-integration.sh.
 */

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/vendor/autoload.php';

// Without the plugin every test would fail, in the middle of its transaction.
if (!in_array(realpath($root . '/plugin.php'), array_map('realpath', get_included_files()), true)) {
    fwrite(STDERR, "Versolect is not active on this site. No test was run.\n");
    exit(1);
}

// A transaction of WooCommerce would end the one around the test.
defined('WC_USE_TRANSACTIONS') || define('WC_USE_TRANSACTIONS', false);

// Whatever happens: what is not finished is not saved.
register_shutdown_function(static function (): void {
    $GLOBALS['wpdb']->query('ROLLBACK');
});

exit((new PHPUnit\TextUI\Application())->run(array_merge(
    ['phpunit', '--configuration', $root . '/phpunit.integration.xml.dist'],
    json_decode((string) getenv('VERSOLECT_PHPUNIT_ARGS') ?: '[]', true)
)));
