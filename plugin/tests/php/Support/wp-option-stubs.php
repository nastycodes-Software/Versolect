<?php

declare(strict_types=1);

// Global-scope WordPress option stubs for unit tests. Loaded via the test
// autoloader (PSR-4 Tests namespace maps to tests/php/), so these are declared
// in the global namespace and picked up by code that calls update_option() /
// get_option() without a leading backslash.

namespace {
    $GLOBALS['vl_options'] = $GLOBALS['vl_options'] ?? [];

    if (!function_exists('update_option')) {
        function update_option($key, $value)
        {
            $GLOBALS['vl_options'][$key] = $value;

            return true;
        }
    }

    if (!function_exists('get_option')) {
        function get_option($key, $default = false)
        {
            return $GLOBALS['vl_options'][$key] ?? $default;
        }
    }

    if (!function_exists('error_log')) {
        function error_log($message)
        {
            return true;
        }
    }
}
